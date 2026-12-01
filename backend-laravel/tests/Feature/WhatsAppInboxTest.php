<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppInboxService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppInboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_outbound.token' => 'qa-outbound', 'laundryaku.whatsapp_inbox.enabled' => true,
            'laundryaku.whatsapp_inbox.realtime_enabled' => false]);
    }

    private function event(array $overrides = []): array
    {
        return array_merge(['type' => 'message', 'phone' => '6281234567890', 'provider_id' => 'WA-1',
            'direction' => 'inbound', 'source' => 'customer', 'body' => 'Apakah cucian saya sudah selesai?', 'name' => 'Alya'], $overrides);
    }

    private function order(string $number, string $name, string $phone = '081234567890'): Order
    {
        $service = Service::query()->firstOrCreate(['name' => 'Reguler'], ['price_per_kg' => 8000, 'category' => 'kiloan', 'is_active' => true]);

        return Order::query()->create(['order_number' => $number, 'customer_name' => $name,
            'customer_phone' => $phone, 'service_id' => $service->id, 'weight_kg' => 1,
            'subtotal' => 8000, 'total_amount' => 8000, 'status' => 'ready']);
    }

    public function test_shared_number_keeps_phone_identity_despite_order_and_profile_name_changes(): void
    {
        $this->order('ORD-CHILD', 'Anak');
        $this->order('ORD-MOTHER', 'Ibu', '+6281234567890');
        $inbox = app(WhatsAppInboxService::class);
        $inbox->ingest($this->event(['name' => 'Anak']));
        $inbox->ingest($this->event(['name' => 'Ibu', 'provider_id' => 'WA-MOTHER']));
        $conversation = WhatsAppConversation::first();
        $this->assertDatabaseCount('whatsapp_conversations', 1);
        $this->assertNull($conversation->custom_name);
        $this->assertSame('+6281234567890', $conversation->display_name);
        $this->assertCount(2, $inbox->orders($conversation->phone));
        Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)
            ->call('selectConversation', $conversation->id)->assertSee('Anak')->assertSee('Ibu');
    }

    public function test_legacy_automatic_name_is_preserved_but_not_used_as_contact_identity(): void
    {
        $conversation = WhatsAppConversation::query()->create(['phone' => '6281234567890', 'name' => 'Nama lama']);
        $this->assertSame('+6281234567890', $conversation->display_name);
        $this->assertSame('Nama lama', $conversation->name);
    }

    public function test_duplicate_contact_selection_preserves_draft_and_does_not_close_panels(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        $component = Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)
            ->call('selectConversation', $conversation->id)
            ->set('body', "Draf pelanggan\nBaris kedua 😊")
            ->set('messageLimit', 120);
        $clientId = $component->get('clientId');

        $component->call('selectConversation', $conversation->id)
            ->assertSet('body', "Draf pelanggan\nBaris kedua 😊")
            ->assertSet('messageLimit', 120)
            ->assertSet('clientId', $clientId)
            ->assertNotDispatched('wa-conversation-opened');
    }

    public function test_custom_label_survives_webhooks_and_reopening_without_a_label(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $conversation = $inbox->open('081234567890', '  Keluarga Bu Sari  ');
        $inbox->ingest($this->event());
        $reopened = $inbox->open('+62 812-3456-7890');
        $this->assertSame($conversation->id, $reopened->id);
        $this->assertSame('Keluarga Bu Sari', $reopened->display_name);
        $inbox->open('081234567890', 'Rumah Sari');
        $this->assertSame('Rumah Sari', $conversation->fresh()->custom_name);
        $this->assertDatabaseCount('whatsapp_conversations', 1);
    }

    public function test_owner_and_staff_can_edit_clear_and_cancel_internal_labels(): void
    {
        $order = $this->order('ORD-UNCHANGED', 'Nama pada order');
        foreach ([User::factory()->owner()->create(), User::factory()->staff()->create()] as $index => $user) {
            $conversation = app(WhatsAppInboxService::class)->open('08123456789'.$index);
            $component = Livewire::actingAs($user)->test(WhatsAppInbox::class)
                ->call('selectConversation', $conversation->id)->call('editContactLabel')
                ->set('contactLabel', 'Keluarga Sari')->call('saveContactLabel')->assertHasNoErrors()
                ->assertSee('Keluarga Sari');
            $this->assertSame('Keluarga Sari', $conversation->fresh()->custom_name);
            $component->call('editContactLabel')->set('contactLabel', 'Belum disimpan');
            $this->assertSame('Keluarga Sari', $conversation->fresh()->custom_name);
            $component->set('contactLabel', '   ')->call('saveContactLabel')->assertHasNoErrors();
            $this->assertNull($conversation->fresh()->custom_name);
            $this->assertSame('Nama pada order', $order->fresh()->customer_name);
        }
        Http::assertNothingSent();
    }

    public function test_label_validation_and_escaping_and_feature_permissions(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        $component = Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)
            ->call('selectConversation', $conversation->id)->call('editContactLabel')
            ->set('contactLabel', str_repeat('x', 101))->call('saveContactLabel')->assertHasErrors('contactLabel');
        $component->set('contactLabel', '<script>alert(1)</script>')->call('saveContactLabel')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        config(['laundryaku.whatsapp_inbox.enabled' => false]);
        $component->call('editContactLabel')->assertForbidden();
    }

    public function test_search_matches_custom_label_and_formatted_local_number_without_legacy_names(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $conversation = $inbox->open('081234567890', 'Keluarga Sari');
        $conversation->update(['name' => 'Nama profil lama']);
        $user = User::factory()->staff()->create();
        foreach (['Sari', '0812 3456 7890', '+62 (812) 3456-7890'] as $search) {
            $this->assertSame($conversation->id, $inbox->conversations($search, 'all', $user)->sole()->id);
        }
        $this->assertCount(0, $inbox->conversations('Nama profil lama', 'all', $user));
    }

    public function test_internal_label_never_appears_in_quick_replies_and_specific_order_is_respected(): void
    {
        $first = $this->order('ORD-CHILD', 'Anak');
        $this->order('ORD-MOTHER', 'Ibu');
        $foreign = $this->order('ORD-OTHER', 'Pelanggan lain', '081234567899');
        $conversation = app(WhatsAppInboxService::class)->open('081234567890', 'Penanda internal rahasia');
        $component = Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)
            ->call('selectConversation', $conversation->id);
        foreach (['greeting', 'status', 'ready', 'thanks'] as $type) {
            $component->set('body', '')->call('insertReply', $type);
            $this->assertStringNotContainsString('Penanda internal rahasia', $component->get('body'));
            $this->assertStringNotContainsString('Anak', $component->get('body'));
            $this->assertStringNotContainsString('Ibu', $component->get('body'));
        }
        $component->set('body', '')->call('insertReply', 'status', $first->order_number)->assertSee('ORD-CHILD');
        $this->assertStringContainsString('ORD-CHILD', $component->get('body'));
        $component->set('body', '')->call('insertReply', 'status', $foreign->order_number)->assertSet('body', '');
    }

    public function test_owner_and_staff_see_whatsapp_below_dashboard_and_can_open_inbox(): void
    {
        foreach ([User::factory()->owner()->create(), User::factory()->staff()->create()] as $user) {
            $this->actingAs($user)->get('/admin')->assertOk()->assertSeeInOrder(['Dasbor', 'WhatsApp'], false);
            $this->get('/admin/whatsapp')->assertOk()->assertSee('Percakapan')->assertSee('Mulai percakapan');
        }
        $guest = User::factory()->owner()->create();
        $guest->role = 'guest';
        $this->actingAs($guest)->get('/admin/whatsapp')->assertForbidden();
    }

    public function test_feature_switch_hides_and_disables_the_page_without_disabling_bot(): void
    {
        config(['laundryaku.whatsapp_inbox.enabled' => false]);
        $this->actingAs(User::factory()->owner()->create())->get('/admin/whatsapp')->assertForbidden();
        $this->withToken('test-bridge')->postJson('/api/whatsapp/inbox/events', $this->event())
            ->assertOk()->assertJson(['enabled' => false, 'should_reply' => true]);
        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_webhook_requires_bridge_token_and_deduplicates_provider_message(): void
    {
        $this->postJson('/api/whatsapp/inbox/events', $this->event())->assertUnauthorized();
        $this->withToken('test-bridge')->postJson('/api/whatsapp/inbox/events', $this->event())
            ->assertOk()->assertJson(['should_reply' => true]);
        $this->withToken('test-bridge')->postJson('/api/whatsapp/inbox/events', $this->event())
            ->assertOk()->assertJson(['should_reply' => false, 'duplicate' => true]);
        $this->assertDatabaseCount('whatsapp_messages', 1);
    }

    public function test_claim_prevents_other_staff_from_taking_over_and_pauses_bot(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $conversation = $inbox->open('081234567890');
        $staff = User::factory()->staff()->create();
        $inbox->claim($conversation, $staff);
        $this->assertFalse($inbox->shouldReply($conversation->phone));
        $this->withToken('test-bridge')->getJson('/api/whatsapp/inbox/automation?phone='.$conversation->phone)
            ->assertOk()->assertJson(['should_reply' => false]);
        $this->expectException(ValidationException::class);
        $inbox->claim($conversation, User::factory()->staff()->create());
    }

    public function test_closing_releases_bot_and_new_incoming_message_reopens_conversation(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $conversation = $inbox->open('081234567890');
        $staff = User::factory()->staff()->create();
        $inbox->claim($conversation, $staff);
        $inbox->release($conversation, $staff, true);
        $this->assertTrue($conversation->fresh()->is_closed);
        $this->assertTrue($inbox->shouldReply($conversation->phone));
        $inbox->ingest($this->event());
        $this->assertFalse($conversation->fresh()->is_closed);
    }

    public function test_shared_unread_count_preserves_messages_arriving_after_read_marker(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $staff = User::factory()->staff()->create();
        $inbox->ingest($this->event());
        $conversation = WhatsAppConversation::first();
        $readId = $conversation->messages()->max('id');
        $inbox->ingest($this->event(['provider_id' => 'WA-2']));
        $inbox->markRead($conversation, $readId);
        $this->assertSame(1, $inbox->conversations('', 'unread', $staff)->first()->unread_count);
    }

    public function test_manual_send_is_audited_and_repeated_submit_sends_only_once(): void
    {
        Http::fake(['*/send-message' => Http::response(['status' => 'sent', 'message_id' => 'SENT-1'])]);
        $inbox = app(WhatsAppInboxService::class);
        $staff = User::factory()->staff()->create();
        $conversation = $inbox->open('081234567890');
        $inbox->claim($conversation, $staff);
        $clientId = (string) Str::uuid();
        $message = $inbox->send($conversation, $staff, 'Halo Alya', $clientId);
        $repeat = $inbox->send($conversation, $staff, 'Halo Alya', $clientId);
        $this->assertSame($message->id, $repeat->id);
        $this->assertSame('sent', $message->status);
        $this->assertSame($staff->id, $message->author_id);
        Http::assertSentCount(1);
    }

    public function test_manual_send_requires_assignment_and_rejects_blank_messages(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $staff = User::factory()->staff()->create();
        $conversation = $inbox->open('081234567890');
        $this->expectException(ValidationException::class);
        $inbox->send($conversation, $staff, 'Halo', (string) Str::uuid());
    }

    public function test_failed_send_can_be_retried_without_creating_another_message(): void
    {
        Http::fake(['*/send-message' => Http::sequence()->push(['status' => 'whatsapp_not_connected'], 503)
            ->push(['status' => 'sent', 'message_id' => 'RETRY-1'])]);
        $inbox = app(WhatsAppInboxService::class);
        $staff = User::factory()->staff()->create();
        $conversation = $inbox->open('081234567890');
        $inbox->claim($conversation, $staff);
        $message = $inbox->send($conversation, $staff, 'Halo', (string) Str::uuid());
        $this->assertSame('failed', $message->status);
        $this->assertSame('sent', $inbox->retry($message, $staff)->status);
        $this->assertDatabaseCount('whatsapp_messages', 1);
    }

    public function test_uncertain_send_does_not_offer_an_automatic_duplicate_retry(): void
    {
        Http::fake(['*/send-message' => Http::response(['status' => 'send_failed'], 500)]);
        $inbox = app(WhatsAppInboxService::class);
        $staff = User::factory()->staff()->create();
        $conversation = $inbox->open('081234567890');
        $inbox->claim($conversation, $staff);
        $message = $inbox->send($conversation, $staff, 'Halo', (string) Str::uuid());
        $this->assertSame('unknown', $message->status);
        $this->assertSame('unknown', $inbox->retry($message, $staff)->status);
        Http::assertSentCount(1);
    }

    public function test_receipt_status_cannot_regress_from_read_to_sent(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $inbox->ingest($this->event(['direction' => 'outbound', 'source' => 'bot']));
        $inbox->ingest(['type' => 'receipt', 'phone' => '6281234567890', 'provider_id' => 'WA-1', 'status' => 'read']);
        $inbox->ingest(['type' => 'receipt', 'phone' => '6281234567890', 'provider_id' => 'WA-1', 'status' => 'sent']);
        $this->assertSame('read', WhatsAppMessage::first()->status);
    }

    public function test_early_receipt_is_applied_to_the_message_and_timestamp_uses_outlet_timezone(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $inbox->open('081234567890');
        $inbox->ingest(['type' => 'receipt', 'phone' => '6281234567890', 'provider_id' => 'WA-1', 'status' => 'read']);
        $inbox->ingest($this->event(['direction' => 'outbound', 'source' => 'bot', 'timestamp' => 1791331200]));
        $message = WhatsAppMessage::first();
        $this->assertSame('read', $message->status);
        $this->assertSame(Carbon::createFromTimestamp(1791331200, config('app.timezone'))->format('H:i'), $message->sent_at->format('H:i'));
    }

    public function test_livewire_selection_preserves_drafts_and_renders_escaped_customer_text(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $inbox->ingest($this->event(['body' => '<script>alert(1)</script>']));
        $first = WhatsAppConversation::first();
        $second = $inbox->open('081234567891', 'Bima');
        Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)
            ->call('selectConversation', $first->id)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->set('body', 'Draf untuk Alya')->call('selectConversation', $second->id)
            ->assertSet('body', '')->call('selectConversation', $first->id)->assertSet('body', 'Draf untuk Alya');
    }

    public function test_staff_can_view_pairing_qr_to_manage_outlet_device(): void
    {
        Http::fake(['*/inbox/status' => Http::response(['state' => 'pairing', 'qr' => 'SECRET-PAIRING-QR'])]);
        Livewire::actingAs(User::factory()->staff()->create(['staff_permissions' => ['whatsapp.device' => true]]))->test(WhatsAppInbox::class)
            ->call('showConnection')->assertSet('connection.qr', 'SECRET-PAIRING-QR')->assertSee('SECRET-PAIRING-QR', false);
    }

    public function test_owner_receives_fresh_qr_from_the_same_gateway_while_modal_is_open(): void
    {
        Http::fake(['*/inbox/status' => Http::sequence()
            ->push(['state' => 'pairing', 'qr' => 'INITIAL'])
            ->push(['state' => 'pairing', 'qr' => 'QR-FIRST'])
            ->push(['state' => 'pairing', 'qr' => 'QR-UPDATED'])]);
        $component = Livewire::actingAs(User::factory()->owner()->create())->test(WhatsAppInbox::class)
            ->call('showConnection')->assertSet('connection.qr', 'QR-FIRST');
        Cache::forget('whatsapp-inbox.connection.1');
        $component->call('refreshConnection')->assertSet('connection.qr', 'QR-UPDATED');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/inbox/status') && $request->hasHeader('Authorization', 'Bearer qa-outbound'));
    }

    public function test_connection_errors_distinguish_old_gateway_and_mismatched_configuration(): void
    {
        Http::fake(['*/inbox/status' => Http::sequence()->push([], 404)->push([], 401)]);
        $inbox = app(WhatsAppInboxService::class);
        $this->assertSame('needs_restart', $inbox->connection()['state']);
        $this->assertSame('configuration_error', $inbox->connection()['state']);
        config(['laundryaku.whatsapp_outbound.token' => '']);
        $this->assertSame('configuration_error', $inbox->connection()['state']);
    }
}
