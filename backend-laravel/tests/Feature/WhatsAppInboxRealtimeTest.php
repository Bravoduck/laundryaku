<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppInboxRealtime;
use App\Services\WhatsAppInboxService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppInboxRealtimeTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_inbox.enabled' => true, 'laundryaku.whatsapp_inbox.realtime_enabled' => true,
            'laundryaku.whatsapp_outbound.token' => 'test-realtime-secret',
            'laundryaku.whatsapp_outbound.url' => 'http://127.0.0.1:3012/send-message']);
        Http::fake(['*/inbox/notify' => Http::response([], 204), '*/inbox/status' => Http::response(['state' => 'connected'])]);
    }

    public function test_ticket_contains_scoped_expiring_claims_without_exposing_outbound_token(): void
    {
        $subscription = app(WhatsAppInboxRealtime::class)->subscription('http://127.0.0.1:8000', 42);
        parse_str(parse_url($subscription['url'], PHP_URL_QUERY), $query);
        [$payload, $signature] = explode('.', $query['ticket']);
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $this->assertSame('whatsapp-inbox', $claims['aud']);
        $this->assertSame(42, $claims['sub']);
        $this->assertSame('http://127.0.0.1:8000', $claims['origin']);
        $this->assertSame(now()->addMinutes(5)->timestamp, $claims['exp']);
        $this->assertSame(hash_hmac('sha256', $payload, 'test-realtime-secret'), $signature);
        $this->assertStringNotContainsString('test-realtime-secret', $subscription['url']);
        config(['laundryaku.whatsapp_inbox.stream_url' => 'https://laundry.test/inbox/stream']);
        $this->assertStringStartsWith('https://laundry.test/inbox/stream?', app(WhatsAppInboxRealtime::class)->subscription('https://laundry.test', 1)['url']);
    }

    public function test_saved_message_notifies_after_commit_and_duplicate_does_not_notify_again(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $inbox->open('081234567890');
        $observed = [];
        Http::fake(['*/inbox/notify' => function ($request) use (&$observed) {
            $observed[] = WhatsAppMessage::query()->count();
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-realtime-secret'));

            return Http::response([], 204);
        }]);
        $event = ['type' => 'message', 'phone' => '6281234567890', 'provider_id' => 'LIVE-1',
            'direction' => 'inbound', 'body' => 'Pesan langsung'];
        $inbox->ingest($event);
        $inbox->ingest($event);
        $this->assertSame([1], $observed);
        $this->assertDatabaseCount('whatsapp_messages', 1);
    }

    public function test_subscription_is_restricted_to_staff_and_owner_and_can_be_disabled(): void
    {
        foreach ([User::factory()->owner()->create(), User::factory()->staff()->create()] as $user) {
            Livewire::actingAs($user)->test(WhatsAppInbox::class)->call('realtimeSubscription')->assertHasNoErrors();
        }
        config(['laundryaku.whatsapp_inbox.enabled' => false]);
        Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)->assertForbidden();
        config(['laundryaku.whatsapp_inbox.realtime_enabled' => false]);
        $this->assertNull(app(WhatsAppInboxRealtime::class)->subscription('http://localhost', 1));
    }

    public function test_sync_preserves_draft_without_querying_gateway_status(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        $user = User::factory()->staff()->create();
        $component = Livewire::actingAs($user)->test(WhatsAppInbox::class)
            ->call('selectConversation', $conversation->id)->set('body', 'Draf tetap ada');
        Http::fake();
        $component->call('syncInbox')->assertSet('body', 'Draf tetap ada')->assertHasNoErrors();
        Http::assertNothingSent();
    }

    public function test_live_inbox_has_a_periodic_reconciliation_even_while_the_stream_is_connected(): void
    {
        $this->actingAs(User::factory()->owner()->create())->get('/admin/whatsapp')
            ->assertOk()->assertSee('this.realtimeConnected ? 15000 : 5000', false)
            ->assertDontSee('wire:poll.15s.visible', false);
    }
}
