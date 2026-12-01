<?php

namespace Tests\Feature;

use App\Filament\Pages\StaffAccess;
use App\Filament\Pages\WhatsAppInbox;
use App\Models\User;
use App\Services\StaffManagementService;
use App\Services\WhatsAppInboxService;
use App\Services\WhatsAppInteractionService;
use App\Support\StaffPermissions;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WhatsAppStaffImprovementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_inbox.enabled' => true, 'laundryaku.whatsapp_outbound.token' => 'test-token']);
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected', 'phone' => '6281234567890', 'media_protocol' => 1, 'interaction_protocol' => 1, 'pairing_protocol' => 1]),
            '*/send-message' => Http::response(['status' => 'sent', 'message_id' => 'SENT-1'])]);
    }

    public function test_owner_can_create_read_edit_and_delete_staff_without_losing_audit(): void
    {
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);
        $component = Livewire::test(StaffAccess::class)->callAction('create_staff', [
            'name' => 'Sari', 'email' => 'sari@example.test', 'phone' => '081234567890', 'position' => 'Front desk',
            'password' => 'staff-password', 'is_active' => true,
        ])->assertHasNoActionErrors();
        $staff = User::where('email', 'sari@example.test')->firstOrFail();
        $this->assertSame('staff', $staff->role);
        $this->assertTrue(Hash::check('staff-password', $staff->password));
        $component->assertCanSeeTableRecords([$staff])->callTableAction('view_profile', $staff)->assertHasNoTableActionErrors();
        $component->callTableAction('edit_staff', $staff, ['name' => 'Sari Utami', 'email' => $staff->email, 'phone' => '081234567891', 'position' => 'Kasir', 'is_active' => true, 'password' => ''])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Sari Utami', $staff->fresh()->name);
        $this->assertTrue(Hash::check('staff-password', $staff->fresh()->password));
        $component->callTableAction('delete_staff', $staff, ['reason' => 'Kontrak selesai'])->assertHasNoTableActionErrors();
        $this->assertSoftDeleted('users', ['id' => $staff->id]);
        $this->assertDatabaseHas('staff_permission_audits', ['user_id' => $staff->id, 'action' => 'deleted', 'reason' => 'Kontrak selesai']);
        $this->assertStringNotContainsString('staff-password', DB::table('staff_permission_audits')->get()->toJson());
    }

    public function test_staff_cannot_access_management_or_mutate_owner_accounts(): void
    {
        $staff = User::factory()->staff()->create();
        Livewire::actingAs($staff)->test(StaffAccess::class)->assertForbidden();
        $this->expectException(HttpException::class);
        app(StaffManagementService::class)->delete($staff, User::factory()->owner()->create(), 'Bukan wewenang staff');
    }

    public function test_permission_changes_revoke_access_in_existing_sessions_and_release_chat(): void
    {
        $owner = User::factory()->owner()->create();
        $staff = User::factory()->staff()->create();
        $inbox = app(WhatsAppInboxService::class);
        $chat = $inbox->open('081234567890');
        $inbox->claim($chat, $staff);
        $permissions = StaffPermissions::defaults();
        $permissions['whatsapp.view'] = false;
        $permissions['orders.create'] = false;
        app(StaffManagementService::class)->permissions($owner, $staff, $permissions, 'Tugas dipindahkan');
        $this->assertFalse($staff->hasStaffPermission('whatsapp.reply'));
        $this->assertFalse($staff->can('create', \App\Models\Order::class));
        $this->assertNull($chat->fresh()->assigned_user_id);
        Livewire::actingAs($staff)->test(WhatsAppInbox::class)->assertForbidden();
    }

    public function test_inactive_and_deleted_staff_cannot_login_or_use_existing_grants(): void
    {
        $staff = User::factory()->staff()->create();
        $owner = User::factory()->owner()->create();
        app(StaffManagementService::class)->save($owner, ['name' => $staff->name, 'email' => $staff->email, 'is_active' => false], $staff);
        $this->assertFalse($staff->canAccessPanel(Filament::getPanel('admin')));
        $this->assertFalse($staff->hasStaffPermission('orders.view'));
        app(StaffManagementService::class)->delete($owner, $staff, 'Akun ditutup');
        $this->assertFalse($staff->hasStaffPermission('whatsapp.view'));
    }

    public function test_staff_deleted_message_keeps_original_for_owner_and_hides_it_from_staff(): void
    {
        $staff = User::factory()->staff()->create(['name' => 'Sari']);
        $owner = User::factory()->owner()->create();
        $chat = app(WhatsAppInboxService::class)->open('081234567890');
        $message = $chat->messages()->create(['direction' => 'outbound', 'source' => 'staff', 'author_id' => $staff->id,
            'author_role' => 'staff', 'author_name' => $staff->name, 'body' => 'Isi asli untuk pemeriksaan owner', 'status' => 'sent', 'kind' => 'text', 'sent_at' => now()]);
        Livewire::actingAs($staff)->test(WhatsAppInbox::class)->call('selectConversation', $chat->id)
            ->call('requestDeleteMessage', $message->id)->call('deleteMessage')->assertHasNoErrors()
            ->assertSee('Pesan dihapus oleh staff')->assertDontSee('Isi asli untuk pemeriksaan owner');
        $this->assertSame('Isi asli untuk pemeriksaan owner', $message->fresh()->body);
        $this->assertSame('staff', $message->fresh()->deleted_by_role);
        Livewire::actingAs($owner)->test(WhatsAppInbox::class)->call('selectConversation', $chat->id)
            ->assertSee('Isi asli untuk pemeriksaan owner')->assertSee('hanya terlihat oleh owner')->assertSee('Sari');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/inbox/message-action'));
    }

    public function test_staff_cannot_revoke_message_for_everyone_on_whatsapp(): void
    {
        $staff = User::factory()->staff()->create();
        $chat = app(WhatsAppInboxService::class)->open('081234567890');
        $message = $chat->messages()->create(['direction' => 'outbound', 'source' => 'staff', 'body' => 'Pesan', 'status' => 'sent', 'kind' => 'text', 'sent_at' => now()]);
        $this->expectException(HttpException::class);
        app(WhatsAppInteractionService::class)->delete($message, $staff, true);
    }

    public function test_explicit_delete_revocation_is_enforced_on_server(): void
    {
        $staff = User::factory()->staff()->create(['staff_permissions' => ['whatsapp.delete' => false]]);
        $chat = app(WhatsAppInboxService::class)->open('081234567890');
        $message = $chat->messages()->create(['direction' => 'inbound', 'source' => 'customer', 'body' => 'Pesan', 'status' => 'received', 'kind' => 'text', 'sent_at' => now()]);
        Livewire::actingAs($staff)->test(WhatsAppInbox::class)->call('selectConversation', $chat->id)->call('requestDeleteMessage', $message->id)->assertForbidden();
        $this->assertNull($message->fresh()->deleted_at);
    }

    public function test_sender_attribution_survives_profile_rename_and_staff_deletion(): void
    {
        $staff = User::factory()->staff()->create(['name' => 'Sari']);
        $owner = User::factory()->owner()->create();
        $inbox = app(WhatsAppInboxService::class);
        $chat = $inbox->open('081234567890');
        $inbox->claim($chat, $staff);
        $message = $inbox->send($chat->fresh(), $staff, 'Balasan staff', (string) Str::uuid());
        $this->assertSame('Staff', $message->sender_label);
        $staff->update(['name' => 'Nama diubah']);
        app(StaffManagementService::class)->delete($owner, $staff, 'Selesai bekerja');
        $this->assertSame('Sari', $message->fresh()->author_name);
        $this->assertSame('Staff', $message->fresh()->sender_label);
        $inbox->claim($chat->fresh(), $owner);
        $reply = $inbox->send($chat->fresh(), $owner, 'Balasan owner', (string) Str::uuid());
        $this->assertSame('Owner', $reply->sender_label);
    }

    public function test_phone_login_uses_real_gateway_response_and_normalizes_number(): void
    {
        $owner = User::factory()->owner()->create();
        Http::fake(['*/inbox/status' => Http::response(['state' => 'idle', 'pairing_protocol' => 1]),
            '*/inbox/device/pair' => Http::response(['state' => 'pairing_code', 'pairing_code' => 'AB12CD34', 'pairing_expires_at' => now()->addMinutes(3)->valueOf()])]);
        Livewire::actingAs($owner)->test(WhatsAppInbox::class)->call('showConnection')->call('showPhoneLogin')
            ->set('pairingPhone', '0812 3456 7890')->call('requestPairingCode')->assertHasNoErrors()
            ->assertSet('connection.pairing_code', 'AB12CD34')->assertSee('Masukkan kode di ponsel');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/inbox/device/pair') && $request['phone'] === '6281234567890');
    }

    public function test_device_management_requires_explicit_staff_permission(): void
    {
        $staff = User::factory()->staff()->create();
        Livewire::actingAs($staff)->test(WhatsAppInbox::class)->call('showConnection')->assertForbidden();
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/inbox/device/'));
    }

    public function test_reply_permission_can_be_revoked_without_hiding_chat_history(): void
    {
        $staff = User::factory()->staff()->create(['staff_permissions' => ['whatsapp.reply' => false]]);
        $chat = app(WhatsAppInboxService::class)->open('081234567890');
        Livewire::actingAs($staff)->test(WhatsAppInbox::class)->call('selectConversation', $chat->id)
            ->assertSet('composerEnabled', false)->call('claim')->assertForbidden();
    }
}
