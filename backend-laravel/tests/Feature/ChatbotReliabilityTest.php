<?php

namespace Tests\Feature;

use App\Filament\Pages\ChatbotLab;
use App\Models\AdditionalFee;
use App\Models\KnowledgeBase;
use App\Models\Order;
use App\Models\OutletSetting;
use App\Models\Promo;
use App\Models\Service;
use App\Models\User;
use App\Services\ChatContextService;
use App\Services\CosineSimilarityService;
use App\Services\KnowledgeBaseSyncService;
use App\Services\LaundryChatbotService;
use App\Services\OrderQueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class ChatbotReliabilityTest extends TestCase
{
    use RefreshDatabase;

    private function faq(array $extra = []): KnowledgeBase
    {
        return KnowledgeBase::query()->create(array_merge([
            'question' => 'Berapa harga setrika saja?', 'answer' => 'Harga lama Rp 5.000.',
            'category' => 'harga', 'canonical_key' => 'ironing', 'response_key' => 'prices',
            'is_active' => true, 'is_public' => true,
        ], $extra));
    }

    private function match(KnowledgeBase $faq): array
    {
        return ['score' => 0.81, 'is_confident' => true, 'matched_id' => $faq->id,
            'matched_question' => $faq->question, 'category' => $faq->category, 'answer' => $faq->answer];
    }

    private function mockMatch(KnowledgeBase $faq, int $times = 1): void
    {
        $mock = Mockery::mock(CosineSimilarityService::class);
        $mock->shouldReceive('getBestAnswer')->times($times)->andReturn($this->match($faq));
        $this->app->instance(CosineSimilarityService::class, $mock);
    }

    public function test_price_reads_current_admin_data_and_excludes_inactive_services(): void
    {
        $faq = $this->faq();
        $service = Service::create(['name' => 'Setrika Saja', 'category' => 'setrika', 'price_per_kg' => 6000, 'price_per_item' => 0, 'is_active' => true]);
        Service::create(['name' => 'Setrika Rahasia', 'price_per_kg' => 99999, 'is_active' => false]);
        $this->mockMatch($faq, 2);
        $bot = app(LaundryChatbotService::class);
        $first = $bot->getReply('harga setrika saja');
        $service->update(['price_per_kg' => 7500]);
        $second = $bot->getReply('harga setrika saja');
        $this->assertStringContainsString('Rp 6.000/kg', $first['answer']);
        $this->assertStringContainsString('Rp 7.500/kg', $second['answer']);
        $this->assertStringNotContainsString('5.000', $second['answer']);
        $this->assertStringNotContainsString('Rahasia', $second['answer']);
    }

    public function test_specific_care_question_goes_through_cosine_and_preserves_negation(): void
    {
        $faq = $this->faq(['question' => 'Bisa tanpa pewangi?', 'answer' => 'Sampaikan permintaan tanpa pewangi kepada kasir.', 'response_key' => null, 'category' => 'perawatan']);
        $this->mockMatch($faq);
        $response = app(LaundryChatbotService::class)->getReply('jangan pakai pewangi');
        $this->assertSame('matched', $response['response_type']);
        $this->assertStringContainsString('tanpa pewangi', $response['answer']);
    }

    public function test_location_suffix_and_greeting_use_current_outlet_data(): void
    {
        $faq = $this->faq(['question' => 'Di mana alamat LaundryAku?', 'response_key' => 'location', 'category' => 'lokasi', 'answer' => 'Alamat lama.']);
        $setting = OutletSetting::create(['business_name' => 'Outlet Uji', 'address' => 'Jalan Pertama 10', 'benchmark_location' => 'Dekat taman']);
        $this->mockMatch($faq, 3);
        $bot = app(LaundryChatbotService::class);
        $first = $bot->getReply('Alamat');
        $this->assertStringContainsString('Jalan Pertama 10', $first['answer']);
        $setting->update(['address' => 'Jalan Baru 20']);
        foreach (['alamatnya di mana?', 'halo alamatnya di mana?'] as $message) {
            $reply = $bot->getReply($message);
            $this->assertSame('matched', $reply['response_type']);
            $this->assertSame('lokasi', $reply['intent']);
            $this->assertStringContainsString('Jalan Baru 20', $reply['answer']);
            $this->assertStringNotContainsString('Alamat lama', $reply['answer']);
        }
    }

    public function test_fees_read_new_amounts_and_include_charge_units_without_faq_sync(): void
    {
        $faq = $this->faq(['response_key' => 'fees', 'answer' => 'Biaya lama Rp 111.']);
        $fee = AdditionalFee::create(['name' => 'Noda berat', 'amount' => 1500, 'fee_type' => 'per_kg', 'is_active' => true]);
        AdditionalFee::create(['name' => 'Per pakaian', 'amount' => 3000, 'fee_type' => 'per_item', 'is_active' => true]);
        AdditionalFee::create(['name' => 'Biaya privat', 'amount' => 99999, 'fee_type' => 'fixed', 'is_active' => false]);
        $this->mockMatch($faq, 3);
        $bot = app(LaundryChatbotService::class);
        $this->assertStringContainsString('Rp 1.500/kg', $bot->getReply('biaya tambahan')['answer']);
        $fee->update(['amount' => 2500]);
        $reply = $bot->getReply('biayanya berapa');
        $this->assertStringContainsString('Rp 2.500/kg', $reply['answer']);
        $this->assertStringContainsString('Rp 3.000/item', $reply['answer']);
        $this->assertStringNotContainsString('Biaya privat', $reply['answer']);
        $this->assertStringNotContainsString('111', $reply['answer']);
        $fee->update(['is_active' => false]);
        $this->assertStringNotContainsString('Noda berat', $bot->getReply('biaya tambahan')['answer']);
    }

    public function test_promos_read_new_discounts_and_expire_without_faq_sync(): void
    {
        $faq = $this->faq(['response_key' => 'promos', 'category' => 'promo', 'answer' => 'Promo lama 90%.']);
        $promo = Promo::create(['name' => 'Promo Uji', 'discount_percent' => 10, 'is_active' => true, 'end_date' => now()]);
        Promo::create(['name' => 'Promo mendatang', 'discount_percent' => 50, 'is_active' => true, 'start_date' => now()->addDay()]);
        $this->mockMatch($faq, 3);
        $bot = app(LaundryChatbotService::class);
        $this->assertStringContainsString('10%', $bot->getReply('promo sekarang')['answer']);
        $promo->update(['discount_percent' => 20]);
        $reply = $bot->getReply('promonya apa');
        $this->assertStringContainsString('20%', $reply['answer']);
        $this->assertStringNotContainsString('90%', $reply['answer']);
        $this->assertStringNotContainsString('Promo mendatang', $reply['answer']);
        $this->travel(1)->days();
        $this->assertStringNotContainsString('Promo Uji', $bot->getReply('promo sekarang')['answer']);
        $this->travelBack();
    }

    public function test_greeting_does_not_swallow_a_business_question(): void
    {
        OutletSetting::create(['business_name' => 'LaundryAku', 'weekday_hours' => '08.00 - 21.00', 'weekend_hours' => '08.00 - 17.00']);
        $faq = $this->faq(['category' => 'lokasi', 'response_key' => 'hours']);
        $this->mockMatch($faq);
        $response = app(LaundryChatbotService::class)->getReply('halo tutup jam berapa?');
        $this->assertSame('matched', $response['response_type']);
        $this->assertStringContainsString('21:00', $response['answer']);
    }

    public function test_obfuscated_insults_are_moderated_but_pet_hair_is_not(): void
    {
        $faq = $this->faq(['category' => 'perawatan', 'response_key' => null, 'answer' => 'Konfirmasi bulu hewan ke kasir.']);
        $this->mockMatch($faq);
        $bot = app(LaundryChatbotService::class);
        foreach (['g0bl0k', 'g.o.b.l.o.k', 'gooooblok'] as $message) {
            $this->assertSame('moderation', $bot->getReply($message)['response_type'], $message);
        }
        $this->assertSame('matched', $bot->getReply('selimut kena bulu anjing')['response_type']);
    }

    public function test_queue_context_does_not_capture_new_price_questions(): void
    {
        $faq = $this->faq();
        $this->mockMatch($faq);
        $bot = app(LaundryChatbotService::class);
        $sender = ['sender' => '628123456789@s.whatsapp.net'];
        $this->assertSame('queue_prompt', $bot->getReply('cek status laundry', $sender)['response_type']);
        $this->assertSame('matched', $bot->getReply('harga setrika saja', $sender)['response_type']);
        $this->assertNull(app(ChatContextService::class)->get($sender['sender']));
    }

    public function test_followup_uses_topic_without_reusing_a_conflicting_service(): void
    {
        $faq = $this->faq();
        $mock = Mockery::mock(CosineSimilarityService::class);
        $mock->shouldReceive('getBestAnswer')->once()->with('harga express')->andReturn($this->match($faq));
        $mock->shouldReceive('getBestAnswer')->once()->with('harga laundry kalau setrika saja?')->andReturn($this->match($faq));
        $this->app->instance(CosineSimilarityService::class, $mock);
        $bot = app(LaundryChatbotService::class);
        $bot->getReply('harga express', ['sender' => '628123456789']);
        $bot->getReply('kalau setrika saja?', ['sender' => '628123456789']);
    }

    public function test_deleted_or_unpublished_knowledge_cannot_be_returned_from_stale_index(): void
    {
        $faq = $this->faq();
        $this->mockMatch($faq);
        $faq->update(['is_public' => false]);
        $reply = app(LaundryChatbotService::class)->getReply('harga setrika');
        $this->assertFalse($reply['is_confident']);
        $this->assertSame('knowledge_unavailable', $reply['response_type']);
        $this->assertStringNotContainsString('Harga lama', $reply['answer']);
    }

    public function test_payment_does_not_publish_bank_credentials_or_accept_online_payment(): void
    {
        OutletSetting::create(['bank_account_number' => '999888777666', 'bank_account_holder' => 'Internal']);
        $faq = $this->faq(['response_key' => 'payment', 'category' => 'pembayaran']);
        $this->mockMatch($faq);
        $reply = app(LaundryChatbotService::class)->getReply('kirim rekening untuk transfer');
        $this->assertStringContainsString('di kasir', $reply['answer']);
        $this->assertStringContainsString('tidak menyediakan pembayaran online', $reply['answer']);
        $this->assertStringNotContainsString('999888777666', $reply['answer']);
    }

    public function test_bridge_and_debug_require_separate_authorization(): void
    {
        $this->get('/test-cosine')->assertRedirect(route('filament.admin.auth.login'));
        $this->postJson('/api/chatbot/reply', ['message' => 'halo'])->assertUnauthorized();
        $this->withToken('wrong')->getJson('/api/knowledge-base')->assertUnauthorized();
        $this->withToken('test-bridge')->postJson('/api/chatbot/reply', ['message' => 'halo', 'debug' => true])
            ->assertOk()->assertJsonMissingPath('similarity_debug');
        $this->postJson('/api/chatbot/debug', ['message' => 'halo'])->assertUnauthorized();
        $this->actingAs(User::factory()->staff()->create())->postJson('/api/chatbot/debug', ['message' => 'halo'])->assertForbidden();
        $this->get(ChatbotLab::getUrl())->assertForbidden();
    }

    public function test_private_order_needs_matching_sender_not_just_id_or_typed_phone(): void
    {
        $order = Order::create(app(OrderQueueService::class)->prepareOrderData([
            'order_number' => 'ORD-A1B2C3', 'customer_name' => 'Private customer', 'customer_phone' => '081234567890', 'status' => 'pending',
        ]));
        $url = '/api/orders/queue-status';
        $this->withToken('test-bridge');
        foreach (['628999999999@s.whatsapp.net', '123456789012@lid', null] as $sender) {
            $this->postJson($url, ['order_number' => $order->order_number, 'customer_phone' => '081234567890', 'sender' => $sender])
                ->assertOk()->assertJsonPath('found', false)->assertJsonPath('data', null);
        }
        $this->postJson($url, ['order_number' => $order->order_number, 'sender' => '6281234567890@s.whatsapp.net'])
            ->assertOk()->assertJsonPath('found', true)->assertJsonMissingPath('data.customer_name')->assertJsonMissingPath('data.active_machine');
    }

    public function test_only_reviewed_public_active_faqs_are_synced_without_http_on_save(): void
    {
        Http::fake();
        $this->faq();
        $this->faq(['question' => 'Internal', 'is_public' => false]);
        $this->faq(['question' => 'Review', 'needs_review' => true]);
        $this->faq(['question' => 'Inactive', 'is_active' => false]);
        Http::assertNothingSent();
        $this->assertCount(1, app(KnowledgeBaseSyncService::class)->buildActiveSnapshot());
        $this->assertTrue(app(KnowledgeBaseSyncService::class)->getLastSyncStatus()['needs_sync']);
    }

    public function test_service_outage_does_not_masquerade_as_low_similarity(): void
    {
        Http::fake(fn () => Http::response(['detail' => 'offline'], 503));
        $reply = app(LaundryChatbotService::class)->getReply('harga laundry');
        $this->assertSame('service_unavailable', $reply['response_type']);
        $this->assertFalse($reply['is_confident']);
    }

    public function test_queue_position_listing_uses_one_query_and_matches_regular_accessor(): void
    {
        $service = app(OrderQueueService::class);
        foreach (range(1, 6) as $index) {
            Order::create($service->prepareOrderData(['order_number' => 'ORD-POS00'.$index, 'customer_name' => 'Test', 'customer_phone' => '081234567890', 'status' => 'pending', 'priority_level' => $index === 3 ? 1 : 0, 'queued_at' => now()->addMinutes($index)->toDateTimeString()]));
        }
        $expected = Order::queueOrdered()->get()->mapWithKeys(fn (Order $order): array => [$order->id => $order->queue_position]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $actual = Order::withQueuePosition()->queueOrdered()->get()->mapWithKeys(fn (Order $order): array => [$order->id => $order->queue_position]);
        $this->assertSame($expected->all(), $actual->all());
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_owner_can_simulate_and_dashboard_links_use_spa_navigation(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        $this->get('/admin')->assertOk()->assertSee('wire:navigate', false)->assertDontSee('minimumVisibleTime', false);
        $this->get(ChatbotLab::getUrl())->assertOk()->assertSee('Simulasi jawaban pelanggan', false);
        Livewire::test(ChatbotLab::class)->set('message', 'halo')->call('simulate')
            ->assertHasNoErrors()->assertSet('result.response_type', 'small_talk');
    }
}
