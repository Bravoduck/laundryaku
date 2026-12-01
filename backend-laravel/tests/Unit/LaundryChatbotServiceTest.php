<?php

namespace Tests\Unit;

use App\Models\AdditionalFee;
use App\Models\Order;
use App\Models\Promo;
use App\Models\Service;
use App\Services\CosineSimilarityService;
use App\Services\LaundryChatbotService;
use App\Services\OrderQueueService;
use App\Services\WhatsAppOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class LaundryChatbotServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_filters_vulgar_language_before_cosine_lookup(): void
    {
        $cosineService = Mockery::mock(CosineSimilarityService::class);
        $cosineService->shouldNotReceive('getBestAnswer');

        $service = new LaundryChatbotService(
            $cosineService,
            app(OrderQueueService::class),
            app(WhatsAppOrderService::class),
        );
        $response = $service->getReply('anjing bot goblok');

        $this->assertSame('moderation', $response['response_type']);
        $this->assertStringContainsString('bahasa', $response['answer']);
        $this->assertTrue(
            str_contains($response['answer'], 'sopan') || str_contains($response['answer'], 'pantas')
        );
    }

    public function test_it_returns_contextual_price_clarification_for_short_queries(): void
    {
        Service::query()->create([
            'name' => 'Cuci Kering Kiloan',
            'description' => 'Layanan reguler',
            'category' => 'Cuci Kering',
            'price_per_kg' => 8000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $cosineService = Mockery::mock(CosineSimilarityService::class);
        $cosineService->shouldReceive('getBestAnswer')
            ->once()
            ->andReturn([
                'answer' => 'Jawaban dummy',
                'score' => 0.08,
                'matched_question' => null,
                'category' => null,
                'is_confident' => false,
            ]);

        $service = new LaundryChatbotService(
            $cosineService,
            app(OrderQueueService::class),
            app(WhatsAppOrderService::class),
        );
        $response = $service->getReply('harga');

        $this->assertSame('clarification', $response['response_type']);
        $this->assertStringContainsString('kiloan', strtolower($response['answer']));
        $this->assertStringContainsString('Cuci Kering Kiloan', $response['answer']);
        $this->assertStringNotContainsString(
            'Maaf, saya belum menemukan jawaban yang cukup mirip',
            $response['answer']
        );
    }

    public function test_it_can_follow_up_queue_lookup_with_customer_whatsapp_number(): void
    {
        $serviceModel = Service::query()->create([
            'name' => 'Cuci Express Kiloan',
            'description' => 'Layanan express',
            'category' => 'Express',
            'price_per_kg' => 12000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $queueService = app(OrderQueueService::class);
        Order::query()->create($queueService->prepareOrderData([
            'order_number' => 'ORD-A1B2C3',
            'customer_name' => 'Ezhar Hannafhan',
            'customer_phone' => '081290493785',
            'customer_address' => 'Depok',
            'service_id' => $serviceModel->id,
            'weight_kg' => 3,
            'subtotal' => 36000,
            'additional_fee_total' => 0,
            'discount_amount' => 0,
            'total_amount' => 36000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'Cash',
        ]));

        $cosineService = Mockery::mock(CosineSimilarityService::class);
        $cosineService->shouldNotReceive('getBestAnswer');

        $chatbot = new LaundryChatbotService(
            $cosineService,
            $queueService,
            app(WhatsAppOrderService::class),
        );

        $promptResponse = $chatbot->getReply('Antrian berapa?', [
            'sender' => '6281290493785@s.whatsapp.net',
            'channel' => 'whatsapp',
        ]);

        $statusResponse = $chatbot->getReply('6281290493785', [
            'sender' => '6281290493785@s.whatsapp.net',
            'channel' => 'whatsapp',
        ]);

        $this->assertSame('queue_prompt', $promptResponse['response_type']);
        $this->assertSame('queue_status', $statusResponse['response_type']);
        $this->assertStringContainsString('ORD-A1B2C3', $statusResponse['answer']);
        $this->assertStringContainsString('Nomor antrean', $statusResponse['answer']);
    }

    public function test_it_redirects_online_order_requests_to_offline_guidance(): void
    {
        Service::query()->create([
            'name' => 'Cuci Express Kiloan',
            'description' => 'Layanan express',
            'category' => 'Express',
            'price_per_kg' => 12000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $cosineService = Mockery::mock(CosineSimilarityService::class);
        $cosineService->shouldNotReceive('getBestAnswer');

        $chatbot = new LaundryChatbotService(
            $cosineService,
            app(OrderQueueService::class),
            app(WhatsAppOrderService::class),
        );

        $response = $chatbot->getReply(implode("\n", [
            'Nama: Ezhar Hannafhan',
            'No. WhatsApp: 081290493785',
            'Alamat Jemput / Antar: Jl. Raya Bogor, Depok',
            'Layanan: Cuci Express Kiloan',
            'Estimasi Berat / Jumlah Item: 3 kg',
            'Opsi Layanan: Jemput+Antar',
            'Waktu Jemput: besok pagi',
            'Metode Pembayaran: QRIS',
            'Catatan: Tolong pisah warna',
        ]), [
            'sender' => '6281290493785@s.whatsapp.net',
            'channel' => 'whatsapp',
        ]);

        $this->assertSame('offline_order_info', $response['response_type']);
        $this->assertStringContainsString('datang langsung ke outlet', strtolower($response['answer']));
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_it_appends_live_promo_and_additional_fee_summary_for_confident_promo_answers(): void
    {
        Service::query()->create([
            'name' => 'Cuci Kering Kiloan',
            'description' => 'Layanan reguler',
            'category' => 'Reguler',
            'price_per_kg' => 8000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        Promo::query()->create([
            'name' => 'Promo Ramadhan',
            'discount_percent' => 15,
            'min_order_weight' => 5,
            'min_order_items' => 2,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'is_active' => true,
        ]);

        AdditionalFee::query()->create([
            'name' => 'Biaya Perawatan Campuran',
            'amount' => 0,
            'amount_per_kg' => 2000,
            'amount_per_item' => 1500,
            'fee_type' => AdditionalFee::TYPE_PER_KG_AND_ITEM,
            'is_active' => true,
        ]);

        $cosineService = Mockery::mock(CosineSimilarityService::class);
        $cosineService->shouldReceive('getBestAnswer')
            ->once()
            ->andReturn([
                'answer' => 'Ada promo aktif yang bisa dipakai sesuai syarat.',
                'response_key' => 'promos',
                'score' => 0.91,
                'matched_question' => 'Apakah ada promo laundry sekarang?',
                'category' => 'promo',
                'is_confident' => true,
            ]);

        $chatbot = new LaundryChatbotService(
            $cosineService,
            app(OrderQueueService::class),
            app(WhatsAppOrderService::class),
        );

        $response = $chatbot->getReply('Apakah ada promo laundry sekarang?');

        $this->assertSame('matched', $response['response_type']);
        $this->assertStringContainsString('Promo Ramadhan (15%): min. 5 kg dan 2 item', $response['answer']);
        $this->assertStringNotContainsString('Biaya Perawatan Campuran', $response['answer']);
    }
}
