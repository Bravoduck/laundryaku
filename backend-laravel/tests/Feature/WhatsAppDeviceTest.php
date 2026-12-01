<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Models\User;
use App\Services\WhatsAppDeviceService;
use App\Services\WhatsAppInboxService;
use App\Services\WhatsAppRuntimeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WhatsAppDeviceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_outbound.token' => 'qa-device-secret', 'laundryaku.whatsapp_inbox.enabled' => true]);
    }

    public function test_owner_and_staff_can_connect_and_reconnect_from_panel(): void
    {
        foreach ([User::factory()->owner()->create(), User::factory()->staff()->create(['staff_permissions' => ['whatsapp.device' => true]])] as $user) {
            Cache::flush();
            Http::fake(['*/inbox/status' => Http::response(['state' => 'idle']),
                '*/inbox/device/*' => Http::response(['state' => 'connecting'])]);
            Livewire::actingAs($user)->test(WhatsAppInbox::class)->call('showConnection')
                ->assertSee('Hubungkan WhatsApp')->call('connectDevice')->assertHasNoErrors()
                ->call('reconnectDevice')->assertHasNoErrors()->assertDontSee('qa-device-secret');
            Http::assertSent(fn ($r) => str_ends_with($r->url(), '/inbox/device/connect') && $r->method() === 'POST' && $r->hasHeader('Authorization', 'Bearer qa-device-secret'));
            Http::assertSent(fn ($r) => str_ends_with($r->url(), '/inbox/device/reconnect'));
        }
    }

    public function test_logout_requires_confirmation_and_preserves_inbox_records_and_draft(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected', 'phone' => '6281234500000']),
            '*/inbox/device/logout' => Http::response(['state' => 'logged_out'])]);
        Log::spy();
        $component = Livewire::actingAs(User::factory()->staff()->create(['staff_permissions' => ['whatsapp.device' => true]]))->test(WhatsAppInbox::class)
            ->call('selectConversation', $conversation->id)->set('body', 'Draf tetap tersimpan')
            ->call('showConnection')->call('requestLogout')->assertSet('logoutConfirm', true)
            ->assertSee('Ya, logout')->call('logoutDevice')->assertHasNoErrors()
            ->assertSet('logoutConfirm', false)->assertSet('body', 'Draf tetap tersimpan');
        $this->assertDatabaseHas('whatsapp_conversations', ['id' => $conversation->id]);
        Log::shouldHaveReceived('info')->with('whatsapp.device.action', \Mockery::on(fn ($data) => $data['action'] === 'logout' && isset($data['user_id']) && ! isset($data['qr'])));
        $component->call('logoutDevice')->assertStatus(409);
    }

    public function test_canceling_logout_sends_no_device_command(): void
    {
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected', 'phone' => '6281234500000'])]);
        Livewire::actingAs(User::factory()->owner()->create())->test(WhatsAppInbox::class)
            ->call('showConnection')->call('requestLogout')->call('cancelLogout')->assertSet('logoutConfirm', false);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/inbox/device/'));
    }

    public function test_changed_device_rejects_stale_logout_confirmation(): void
    {
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected', 'phone' => '6281234500000'])]);
        $component = Livewire::actingAs(User::factory()->owner()->create())->test(WhatsAppInbox::class)
            ->call('showConnection')->call('requestLogout');
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected', 'phone' => '6281234599999'])]);
        $component->call('logoutDevice')->assertHasErrors('device');
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/inbox/device/logout'));
    }

    public function test_gateway_errors_are_actionable_and_never_show_a_false_logout_success(): void
    {
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected', 'phone' => '6281234500000']),
            '*/inbox/device/logout' => Http::response(['error' => 'logout_failed'], 503)]);
        Livewire::actingAs(User::factory()->staff()->create(['staff_permissions' => ['whatsapp.device' => true]]))->test(WhatsAppInbox::class)
            ->call('showConnection')->call('requestLogout')->call('logoutDevice')
            ->assertHasErrors('device')->assertSet('logoutConfirm', true)->assertSee('Logout belum dapat dikonfirmasi');
    }

    public function test_concurrent_petugas_cannot_run_overlapping_device_actions(): void
    {
        Http::fake();
        $lock = Cache::lock('whatsapp-device-control', 30);
        $lock->get();
        try {
            Livewire::actingAs(User::factory()->staff()->create(['staff_permissions' => ['whatsapp.device' => true]]))->test(WhatsAppInbox::class)
                ->call('connectDevice')->assertHasErrors('device');
            Http::assertNotSent(fn ($r) => str_contains($r->url(), '/inbox/device/'));
        } finally {
            $lock->release();
        }
    }

    public function test_role_revocation_and_disabled_feature_block_controls(): void
    {
        Http::fake();
        $user = User::factory()->staff()->create(['staff_permissions' => ['whatsapp.device' => true]]);
        $component = Livewire::actingAs($user)->test(WhatsAppInbox::class);
        config(['laundryaku.whatsapp_inbox.enabled' => false]);
        $component->call('connectDevice')->assertForbidden();
        config(['laundryaku.whatsapp_inbox.enabled' => true]);
        $user->role = 'guest';
        $this->expectException(HttpException::class);
        app(WhatsAppDeviceService::class)->control('connect', $user);
    }

    public function test_unavailable_local_gateway_triggers_runtime_recovery_and_close_clears_qr(): void
    {
        $runtime = $this->mock(WhatsAppRuntimeService::class);
        $runtime->shouldReceive('ensureRunning')->once()->andReturn(true);
        Http::fake(['*/inbox/status' => Http::sequence()->pushFailedConnection()
            ->push(['state' => 'pairing', 'qr' => 'LOCAL-QR'])
            ->push(['state' => 'pairing', 'qr' => 'LOCAL-QR'])]);
        $this->assertSame('starting', app(WhatsAppInboxService::class)->connection()['state']);
        Livewire::actingAs(User::factory()->staff()->create(['staff_permissions' => ['whatsapp.device' => true]]))->test(WhatsAppInbox::class)
            ->call('showConnection')->assertSet('connection.qr', 'LOCAL-QR')->call('closeConnection')
            ->assertSet('connection.qr', null)->assertSet('connectionOpen', false);
    }

    public function test_connected_old_gateway_is_detected_and_local_runtime_can_reload_it(): void
    {
        $runtime = $this->mock(WhatsAppRuntimeService::class);
        $runtime->shouldReceive('ensureRunning')->once()->andReturn(true);
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected', 'phone' => '6281234500000'])]);
        $state = app(WhatsAppInboxService::class)->connection();
        $this->assertSame('starting', $state['state']);
        $this->assertFalse($state['media_supported']);
    }

    public function test_current_gateway_reports_media_ready_and_external_old_gateway_keeps_text_available(): void
    {
        $runtime = $this->mock(WhatsAppRuntimeService::class);
        $runtime->shouldReceive('ensureRunning')->once()->andReturn(false);
        Http::fake(['*/inbox/status' => Http::sequence()
            ->push(['state' => 'connected', 'media_protocol' => 1, 'interaction_protocol' => 1])
            ->push(['state' => 'connected'])]);
        $inbox = app(WhatsAppInboxService::class);
        $this->assertTrue($inbox->connection()['media_supported']);
        $state = $inbox->connection();
        $this->assertSame('connected', $state['state']);
        $this->assertFalse($state['media_supported']);
    }
}
