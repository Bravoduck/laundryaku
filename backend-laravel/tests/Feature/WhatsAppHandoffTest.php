<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Models\User;
use App\Models\Order;
use App\Models\Service;
use App\Models\WhatsAppConversation;
use App\Services\LaundryChatbotService;
use App\Services\CosineSimilarityService;
use App\Services\OrderQueueService;
use App\Services\WhatsAppHandoffService;
use App\Services\WhatsAppInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppHandoffTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppInboxService $inbox;
    private WhatsAppHandoffService $handoff;
    private User $staff;
    private WhatsAppConversation $conversation;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_inbox.enabled' => true, 'laundryaku.whatsapp_inbox.realtime_enabled' => false,
            'laundryaku.whatsapp_outbound.token' => 'qa', 'laundryaku.whatsapp_outbound.url' => 'http://qa/send-message']);
        $this->travelTo(now()->startOfSecond());
        $this->inbox = app(WhatsAppInboxService::class);
        $this->handoff = app(WhatsAppHandoffService::class);
        $this->staff = User::factory()->staff()->create();
        $this->conversation = $this->inbox->open('081234567890');
        $this->inbox->claim($this->conversation, $this->staff);
    }

    private function incoming(string $body = 'Berapa tarif cuci?', array $extra = []): array
    {
        return $this->inbox->ingest(array_merge(['type' => 'message', 'phone' => $this->conversation->phone,
            'provider_id' => 'IN-'.++$this->sequence, 'direction' => 'inbound', 'source' => 'customer',
            'kind' => 'text', 'body' => $body], $extra));
    }

    public function test_manual_return_clears_followup_and_allows_any_text_without_marking_closed(): void
    {
        $this->incoming('Saya sudah bayar');
        $this->assertTrue($this->conversation->fresh()->needs_admin);
        $this->inbox->release($this->conversation, $this->staff);
        $this->assertFalse($this->conversation->fresh()->needs_admin);
        $this->assertNull($this->conversation->fresh()->followup_user_id);
        $this->assertFalse($this->conversation->fresh()->is_closed);
        foreach (['Cek order', '081234567890', 'ORD-QA123', 'Jadi gimana', 'Halo'] as $text) {
            $result = $this->incoming($text);
            $this->assertTrue($result['should_reply']);
            $this->assertNull($result['reply_override']);
        }
        Livewire::actingAs($this->staff)->test(WhatsAppInbox::class)
            ->call('selectConversation', $this->conversation->id)
            ->assertSee('Balasan otomatis aktif')->assertDontSee('Masih perlu tindak lanjut admin');
    }

    public function test_expired_admin_case_answers_pending_phone_with_real_queue_context(): void
    {
        $service = Service::query()->create(['name' => 'Reguler', 'category' => 'Cuci Kering',
            'price_per_kg' => 8000, 'is_active' => true]);
        Order::query()->create(app(OrderQueueService::class)->prepareOrderData([
            'order_number' => 'ORD-QA123', 'customer_name' => 'Pelanggan',
            'customer_phone' => '081234567890', 'service_id' => $service->id,
            'weight_kg' => 1, 'subtotal' => 8000, 'total_amount' => 8000,
            'status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'Cash',
        ]));
        $this->mock(CosineSimilarityService::class)->shouldNotReceive('getBestAnswer');
        $chatbot = app(LaundryChatbotService::class);
        $meta = ['sender' => $this->conversation->phone.'@s.whatsapp.net', 'channel' => 'whatsapp'];
        $this->assertSame('queue_prompt', $chatbot->getReply('Antrian berapa?', $meta)['response_type']);
        $this->incoming('Saya sudah transfer');
        $this->incoming('081234567890');
        Http::fake(['qa/send-message' => Http::response(['message_id' => 'QUEUE-RESUMED'])]);
        $this->travel(8)->minutes();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $answer = $this->conversation->messages()->latest('id')->first()->body;
        $this->assertStringContainsString('ORD-QA123', $answer);
        $this->assertStringContainsString('Nomor antrean', $answer);
        $this->assertStringNotContainsString('menunggu penanganan admin', $answer);
        $this->assertFalse($this->conversation->fresh()->needs_admin);
        $this->assertNull($this->conversation->fresh()->followup_user_id);
        Http::assertSentCount(1);
    }

    public function test_new_admin_request_does_not_block_phone_followup_or_display_old_banner(): void
    {
        $this->inbox->release($this->conversation, $this->staff);
        $this->assertNull($this->incoming('Minta admin')['reply_override']);
        $this->assertTrue($this->conversation->fresh()->needs_admin);
        $result = $this->incoming('081234567890');
        $this->assertTrue($result['should_reply']);
        $this->assertNull($result['reply_override']);
        Livewire::actingAs($this->staff)->test(WhatsAppInbox::class)
            ->call('selectConversation', $this->conversation->id)
            ->assertDontSee('Masih perlu tindak lanjut admin');
    }

    public function test_cleanup_migration_only_clears_unassigned_conversations_and_keeps_messages(): void
    {
        $this->incoming('Baju saya rusak');
        $legacy = $this->inbox->open('081290493785');
        $legacy->update(['needs_admin' => true, 'followup_user_id' => $this->staff->id]);
        $message = $legacy->messages()->create(['direction' => 'inbound', 'source' => 'customer',
            'body' => 'Cek order', 'status' => 'received', 'sent_at' => now()]);
        $migration = require database_path('migrations/2026_10_08_120000_clear_stale_whatsapp_admin_followup.php');
        $migration->up();
        $migration->up();
        $this->assertFalse($legacy->fresh()->needs_admin);
        $this->assertNull($legacy->fresh()->followup_user_id);
        $this->assertTrue($this->conversation->fresh()->needs_admin);
        $this->assertSame($this->staff->id, $this->conversation->fresh()->assigned_user_id);
        $this->assertDatabaseHas('whatsapp_messages', ['id' => $message->id, 'body' => 'Cek order']);
    }

    public function test_idle_warning_at_six_minutes_and_expiry_at_eight_without_closing_or_sending(): void
    {
        $this->travel(359)->seconds();
        $this->assertFalse($this->handoff->state($this->conversation->fresh())['warning']);
        $this->travel(1)->seconds();
        $this->handoff->maintain();
        $this->assertTrue($this->handoff->state($this->conversation->fresh())['warning']);
        $this->assertNotNull($this->conversation->fresh()->human_warned_at);
        $this->travel(119)->seconds();
        $this->assertFalse($this->inbox->shouldReply($this->conversation->phone));
        $this->travel(1)->seconds();
        $this->assertTrue($this->inbox->shouldReply($this->conversation->phone));
        $this->assertFalse($this->conversation->fresh()->is_closed);
        $this->assertNull($this->conversation->fresh()->assigned_user_id);
        $this->assertSame(0, $this->inbox->deliverPendingAutomation());
        Http::assertNothingSent();
    }

    public function test_customer_activity_resets_idle_but_waiting_timer_cannot_be_postponed_by_more_messages(): void
    {
        $this->travel(3)->minutes();
        $first = $this->incoming();
        $waitingSince = $this->conversation->fresh()->waiting_since;
        $this->travel(239)->seconds();
        $this->assertFalse($this->handoff->state($this->conversation->fresh())['waiting']);
        $this->travel(1)->seconds();
        $this->handoff->maintain();
        $this->assertTrue($this->handoff->state($this->conversation->fresh())['waiting']);
        $this->assertNotNull($this->conversation->fresh()->waiting_reminded_at);
        $this->travel(3)->minutes();
        $latest = $this->incoming('Harga setrika berapa?');
        $this->assertTrue($waitingSince->eq($this->conversation->fresh()->waiting_since));
        $this->assertGreaterThan($first['message_id'], $latest['message_id']);
        $this->assertFalse($this->inbox->shouldReply($this->conversation->phone));
        $this->travel(1)->minutes();
        $this->assertTrue($this->inbox->shouldReply($this->conversation->phone));
        $this->assertSame($latest['message_id'], (int) $this->conversation->fresh()->automation_pending_message_id);
        Http::assertNothingSent();
    }

    public function test_successful_admin_reply_resets_timer_and_clears_wait_but_failed_reply_does_not(): void
    {
        $this->incoming();
        $this->travel(4)->minutes();
        $expires = $this->conversation->fresh()->human_expires_at;
        Http::fake(['qa/send-message' => Http::sequence()->push([], 503)->push(['message_id' => 'STAFF-SENT'])]);
        $failed = $this->inbox->send($this->conversation, $this->staff, 'Saya cek dulu', (string) Str::uuid());
        $this->assertSame('failed', $failed->status);
        $this->assertNotNull($this->conversation->fresh()->waiting_since);
        $this->assertTrue($expires->eq($this->conversation->fresh()->human_expires_at));
        $this->inbox->retry($failed, $this->staff);
        $this->assertNull($this->conversation->fresh()->waiting_since);
        $this->assertTrue(now()->addMinutes(8)->eq($this->conversation->fresh()->human_expires_at));
        $this->travel(7)->minutes();
        $this->assertFalse($this->inbox->shouldReply($this->conversation->phone));
    }

    public function test_customer_message_arriving_during_admin_send_still_needs_an_answer(): void
    {
        $this->incoming();
        Http::fake(function () {
            $this->incoming('Lalu berapa tarif setrika?');
            return Http::response(['message_id' => 'STAFF-SENT']);
        });
        $sent = $this->inbox->send($this->conversation, $this->staff, 'Tarif cuci Rp8.000/kg', (string) Str::uuid());
        $this->assertGreaterThan($sent->id, $this->conversation->fresh()->waiting_message_id);
        $this->assertNotNull($this->conversation->fresh()->waiting_since);
    }

    public function test_receipts_read_markers_bot_system_events_and_duplicate_messages_do_not_extend_timer(): void
    {
        $event = $this->incoming();
        $deadline = $this->conversation->fresh()->human_expires_at;
        $this->travel(3)->minutes();
        $this->inbox->markRead($this->conversation, $event['message_id']);
        $this->incoming('Duplicate', ['provider_id' => 'IN-1']);
        $this->inbox->ingest(['type' => 'message', 'phone' => $this->conversation->phone, 'provider_id' => 'SYS',
            'direction' => 'outbound', 'source' => 'system', 'body' => 'Order ready']);
        $this->inbox->ingest(['type' => 'receipt', 'phone' => $this->conversation->phone, 'provider_id' => 'SYS', 'status' => 'read']);
        $this->assertTrue($deadline->eq($this->conversation->fresh()->human_expires_at));
        $this->assertNotNull($this->conversation->fresh()->waiting_since);
    }

    public function test_message_at_exact_expiry_is_given_to_bot_without_reviving_old_assignment(): void
    {
        $this->travel(8)->minutes();
        $result = $this->incoming();
        $this->assertTrue($result['should_reply']);
        $this->assertNotNull($result['resume_notice']);
        $this->assertNull($this->conversation->fresh()->assigned_user_id);
        $this->assertNull($this->conversation->fresh()->automation_pending_message_id);
    }

    public function test_special_hold_expiry_returns_to_normal_automation_and_clears_admin_markers(): void
    {
        $this->incoming('Baju saya rusak, mohon diperiksa');
        $this->travel(6)->minutes();
        $deadline = $this->handoff->deadline($this->conversation->fresh())->copy();
        $this->inbox->extend($this->conversation, $this->staff, 8);
        $this->assertTrue($deadline->addMinutes(8)->eq($this->handoff->deadline($this->conversation->fresh())));
        $this->inbox->extend($this->conversation, $this->staff, 30);
        $this->assertTrue($this->conversation->fresh()->needs_admin);
        $this->travel(29)->minutes();
        $this->assertFalse($this->inbox->shouldReply($this->conversation->phone));
        $this->travel(1)->minutes();
        $this->assertTrue($this->inbox->shouldReply($this->conversation->phone));
        $this->assertFalse($this->conversation->fresh()->needs_admin);
        $this->assertFalse($this->conversation->fresh()->is_closed);
        $this->assertNull($this->conversation->fresh()->followup_user_id);
        $this->assertCount(0, $this->inbox->conversations('', 'mine', $this->staff));
        $this->assertCount(0, $this->inbox->conversations('', 'needs_admin', $this->staff));
    }

    public function test_other_staff_cannot_extend_and_expired_extensions_are_rejected(): void
    {
        foreach ([User::factory()->staff()->create(), $this->staff] as $index => $user) {
            if ($index) $this->travel(8)->minutes();
            try {
                $this->inbox->extend($this->conversation, $user, 8);
                $this->fail('Unauthorized or expired extension must be rejected');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('conversation', $exception->errors());
            }
        }
        $this->assertNull($this->conversation->fresh()->assigned_user_id);
        Http::assertNothingSent();
    }

    public function test_owner_can_extend_another_staff_case_without_changing_assignee(): void
    {
        $this->inbox->extend($this->conversation, User::factory()->owner()->create(), 30);
        $this->assertSame($this->staff->id, $this->conversation->fresh()->assigned_user_id);
        $this->assertSame($this->staff->id, $this->conversation->fresh()->followup_user_id);
    }

    public function test_expired_send_preserves_livewire_draft_and_retake_allows_continuing(): void
    {
        $component = Livewire::actingAs($this->staff)->test(WhatsAppInbox::class)
            ->call('selectConversation', $this->conversation->id)->set('body', 'Draf belum dikirim');
        $this->travel(8)->minutes();
        $component->call('send')->assertHasErrors('body')->assertSet('body', 'Draf belum dikirim');
        $component->call('syncInbox')->assertSet('body', 'Draf belum dikirim')->assertSee('Balasan otomatis aktif');
        $component->call('claim')->assertSet('body', 'Draf belum dikirim')->assertSee('Ditangani oleh Anda');
        Http::assertNothingSent();
    }

    public function test_background_maintenance_answers_latest_pending_faq_only_once(): void
    {
        $this->incoming();
        $this->travel(2)->minutes();
        $this->incoming('Berapa tarif setrika?');
        $this->mock(LaundryChatbotService::class)->shouldReceive('getReply')->once()->withArgs(
            fn ($text, $meta) => $text === 'Berapa tarif setrika?' && $meta['sender'] === $this->conversation->phone.'@s.whatsapp.net'
        )->andReturn(['answer' => 'Tarif setrika Rp5.000/kg']);
        Http::fake(['qa/send-message' => Http::response(['message_id' => 'AUTO-SENT'])]);
        $this->travel(6)->minutes();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertDatabaseHas('whatsapp_messages', ['source' => 'bot', 'provider_id' => 'AUTO-SENT']);
        $this->assertNull($this->conversation->fresh()->automation_pending_message_id);
        $this->assertNull($this->conversation->fresh()->waiting_since);
        $this->assertFalse($this->conversation->fresh()->needs_admin);
    }

    public function test_pending_special_message_uses_normal_chatbot_and_does_not_gate_later_messages(): void
    {
        $this->incoming('Saya sudah transfer, tolong cek pembayaran');
        $this->mock(LaundryChatbotService::class)->shouldReceive('getReply')->once()
            ->with('Saya sudah transfer, tolong cek pembayaran', \Mockery::type('array'))
            ->andReturn(['answer' => 'Silakan konfirmasi pembayaran kepada admin.', 'is_confident' => false]);
        Http::fake(['qa/send-message' => Http::response(['message_id' => 'AUTO-SPECIAL'])]);
        $this->travel(8)->minutes();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $this->assertTrue($this->conversation->fresh()->needs_admin);
        $this->assertFalse($this->conversation->fresh()->is_closed);
        $this->assertStringContainsString('konfirmasi pembayaran', $this->conversation->messages()->latest('id')->first()->body);
        $result = $this->incoming('Bagaimana pembayaran saya?');
        $this->assertNull($result['reply_override']);
        $general = $this->incoming('Jam buka berapa?');
        $this->assertNull($general['reply_override']);
        $this->assertTrue($this->conversation->fresh()->needs_admin);
    }

    public function test_new_message_or_retake_during_nlp_suppresses_obsolete_automatic_reply(): void
    {
        $this->incoming();
        $this->travel(8)->minutes();
        $this->handoff->maintain();
        $this->mock(LaundryChatbotService::class)->shouldReceive('getReply')->once()->andReturnUsing(function () {
            $this->inbox->claim($this->conversation, $this->staff);
            return ['answer' => 'Obsolete answer'];
        });
        $this->assertSame(0, $this->inbox->deliverPendingAutomation());
        Http::assertNothingSent();
        $this->assertSame($this->staff->id, $this->conversation->fresh()->assigned_user_id);
    }

    public function test_uncertain_automatic_send_is_not_retried_and_is_flagged_for_admin(): void
    {
        $this->incoming('Tolong admin');
        $this->mock(LaundryChatbotService::class)->shouldReceive('getReply')->once()
            ->andReturn(['answer' => 'Silakan hubungi admin.']);
        Http::fake(['qa/send-message' => Http::response([], 500)]);
        $this->travel(8)->minutes();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertTrue($this->conversation->fresh()->needs_admin);
        $this->assertSame('unknown', $this->conversation->messages()->latest('id')->first()->status);
    }

    public function test_automation_guard_rejects_old_message_and_old_assignment_epoch_and_requires_token(): void
    {
        $this->inbox->release($this->conversation, $this->staff);
        $first = $this->incoming();
        $this->assertTrue($this->inbox->shouldReply($this->conversation->phone, $first['message_id'], $first['automation_version']));
        $this->incoming();
        $this->assertFalse($this->inbox->shouldReply($this->conversation->phone, $first['message_id'], $first['automation_version']));
        $latestId = (int) $this->conversation->messages()->where('direction', 'inbound')->max('id');
        $this->inbox->claim($this->conversation, $this->staff);
        $this->inbox->release($this->conversation, $this->staff);
        $this->assertFalse($this->inbox->shouldReply($this->conversation->phone, $latestId, $first['automation_version']));
        $url = '/api/whatsapp/inbox/automation?phone='.$this->conversation->phone.'&message_id='.$first['message_id'].'&automation_version='.$first['automation_version'];
        $this->getJson($url)->assertUnauthorized();
        $this->withToken('test-bridge')->getJson($url)->assertOk()->assertJson(['should_reply' => false]);
    }

    public function test_pending_admin_send_protects_expiry_until_it_has_settled(): void
    {
        $this->travel(7)->minutes();
        $message = $this->conversation->messages()->create(['direction' => 'outbound', 'source' => 'staff',
            'body' => 'Sending...', 'status' => 'pending', 'author_id' => $this->staff->id, 'sent_at' => now()]);
        $this->conversation->update(['human_expires_at' => now()]);
        $this->assertFalse($this->inbox->shouldReply($this->conversation->phone));
        $this->travel(31)->seconds();
        $this->assertTrue($this->inbox->shouldReply($this->conversation->phone));
        $this->assertSame('pending', $message->fresh()->status);
    }

    public function test_disabled_feature_stops_background_maintenance_and_automatic_sending(): void
    {
        $this->incoming();
        config(['laundryaku.whatsapp_inbox.enabled' => false]);
        $this->travel(8)->minutes();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $this->assertSame($this->staff->id, $this->conversation->fresh()->assigned_user_id);
        Http::assertNothingSent();
    }

    public function test_nlp_failure_flags_inbox_without_restoring_old_assignment(): void
    {
        $this->incoming();
        $this->mock(LaundryChatbotService::class)->shouldReceive('getReply')->once()->andThrow(new \RuntimeException('NLP offline'));
        Http::fake(['qa/send-message' => Http::response(['message_id' => 'AUTO-NLP-OFFLINE'])]);
        $this->travel(8)->minutes();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $this->assertTrue($this->conversation->fresh()->needs_admin);
        $this->assertNull($this->conversation->fresh()->followup_user_id);
        $this->assertCount(1, $this->inbox->conversations('', 'needs_admin', $this->staff));
        $this->assertNull($this->incoming('081234567890')['reply_override']);
    }

    public function test_new_incoming_during_nlp_cancels_pending_reply_to_older_message(): void
    {
        $this->incoming();
        $this->travel(8)->minutes();
        $this->handoff->maintain();
        $this->mock(LaundryChatbotService::class)->shouldReceive('getReply')->once()->andReturnUsing(function () {
            $this->incoming('Jam buka berapa?');
            return ['answer' => 'Old tariff reply'];
        });
        $this->assertSame(0, $this->inbox->deliverPendingAutomation());
        Http::assertNothingSent();
    }

    public function test_unsupported_attachment_is_retained_for_admin_without_attempting_to_read_its_contents(): void
    {
        $this->incoming('Foto diterima', ['kind' => 'image']);
        $this->mock(LaundryChatbotService::class)->shouldNotReceive('getReply');
        Http::fake(['qa/send-message' => Http::response(['message_id' => 'AUTO-MEDIA'])]);
        $this->travel(8)->minutes();
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $this->assertTrue($this->conversation->fresh()->needs_admin);
        $this->assertNull($this->conversation->fresh()->followup_user_id);
    }

    public function test_unconfident_faq_answer_keeps_case_for_admin_and_no_send_mode_only_releases_timer(): void
    {
        $this->incoming();
        $this->mock(LaundryChatbotService::class)->shouldReceive('getReply')->once()
            ->andReturn(['answer' => 'Silakan hubungi admin untuk informasi ini.', 'is_confident' => false]);
        Http::fake(['qa/send-message' => Http::response(['message_id' => 'AUTO-LOW-CONFIDENCE'])]);
        $this->travel(8)->minutes();
        $this->artisan('whatsapp:maintain-inbox', ['--no-send' => true])->assertSuccessful();
        Http::assertNothingSent();
        $this->assertNull($this->conversation->fresh()->assigned_user_id);
        $this->assertNotNull($this->conversation->fresh()->automation_pending_message_id);
        $this->artisan('whatsapp:maintain-inbox')->assertSuccessful();
        $this->assertTrue($this->conversation->fresh()->needs_admin);
    }

    public function test_bot_text_delivery_is_authenticated_guarded_recorded_and_deduplicated(): void
    {
        $this->inbox->release($this->conversation, $this->staff);
        $event = $this->incoming();
        $payload = ['phone' => $this->conversation->phone, 'message_id' => $event['message_id'],
            'automation_version' => $event['automation_version'], 'body' => 'Tarif reguler Rp8.000/kg'];
        $this->postJson('/api/whatsapp/inbox/automation/send', $payload)->assertUnauthorized();
        Http::fake(['qa/send-message' => Http::response(['message_id' => 'GUARDED-BOT'])]);
        $this->withToken('test-bridge')->postJson('/api/whatsapp/inbox/automation/send', $payload)
            ->assertOk()->assertJson(['handled' => true, 'sent' => true]);
        $this->withToken('test-bridge')->postJson('/api/whatsapp/inbox/automation/send', $payload)
            ->assertOk()->assertJson(['handled' => true, 'sent' => true]);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('whatsapp_messages', ['provider_id' => 'GUARDED-BOT', 'source' => 'bot', 'status' => 'sent']);
        $this->inbox->claim($this->conversation, $this->staff);
        $this->withToken('test-bridge')->postJson('/api/whatsapp/inbox/automation/send', $payload)
            ->assertOk()->assertJson(['handled' => true, 'sent' => false, 'suppressed' => true]);
        Http::assertSentCount(1);
    }

    public function test_takeover_cannot_pass_bot_text_while_send_is_pending_and_can_follow_afterwards(): void
    {
        $this->inbox->release($this->conversation, $this->staff);
        $event = $this->incoming();
        Http::fake(function () {
            try {
                $this->inbox->claim($this->conversation, $this->staff);
                $this->fail('A takeover must not pass a pending bot delivery');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('conversation', $exception->errors());
            }
            return Http::response(['message_id' => 'BOT-BEFORE-CLAIM']);
        });
        $result = $this->inbox->sendBotReply($this->conversation->phone, $event['message_id'], $event['automation_version'], 'Halo');
        $this->assertTrue($result['sent']);
        $this->inbox->claim($this->conversation, $this->staff);
        $this->assertSame($this->staff->id, $this->conversation->fresh()->assigned_user_id);
    }

    public function test_ambiguous_guarded_bot_delivery_does_not_create_another_send_on_repeat_request(): void
    {
        $this->inbox->release($this->conversation, $this->staff);
        $event = $this->incoming();
        Http::fake(['qa/send-message' => Http::response([], 500)]);
        foreach ([1, 2] as $attempt) {
            $result = $this->inbox->sendBotReply($this->conversation->phone, $event['message_id'], $event['automation_version'], 'Halo');
            $this->assertTrue($result['handled']);
            $this->assertFalse($result['sent']);
        }
        Http::assertSentCount(1);
        $this->assertTrue($this->conversation->fresh()->needs_admin);
    }
}
