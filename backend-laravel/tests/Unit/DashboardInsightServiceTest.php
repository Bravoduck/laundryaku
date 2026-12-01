<?php

namespace Tests\Unit;

use App\Models\KnowledgeBase;
use App\Models\Machine;
use App\Models\Order;
use App\Models\Promo;
use App\Models\Service;
use App\Models\User;
use App\Services\DashboardInsightService;
use App\Services\OrderQueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardInsightServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_dashboard_snapshots_and_chatbot_readiness(): void
    {
        config(['laundryaku.fastapi_sync_url' => '']);

        $this->actingAs(User::factory()->owner()->create());

        Carbon::setTestNow('2026-04-22 12:00:00');

        $service = Service::query()->create([
            'name' => 'Cuci Reguler',
            'category' => 'Reguler',
            'price_per_kg' => 8000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $promo = Promo::query()->create([
            'name' => 'Promo Cepat',
            'discount_percent' => 10,
            'min_order_weight' => 5,
            'min_order_items' => 2,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'is_active' => true,
        ]);

        $queueService = app(OrderQueueService::class);

        Order::query()->create($queueService->prepareOrderData([
            'order_number' => 'ORD-AAAAAA',
            'customer_name' => 'Raka',
            'customer_phone' => '081234567890',
            'service_id' => $service->id,
            'promo_id' => $promo->id,
            'weight_kg' => 5,
            'item_quantity' => 2,
            'subtotal' => 50000,
            'additional_fee_total' => 0,
            'discount_amount' => 5000,
            'total_amount' => 45000,
            'status' => 'ready',
            'payment_status' => 'partial',
            'payment_method' => 'Cash',
        ]));

        Order::query()->create($queueService->prepareOrderData([
            'order_number' => 'ORD-BBBBBB',
            'customer_name' => 'Dina',
            'customer_phone' => '081234567891',
            'service_id' => $service->id,
            'weight_kg' => 2,
            'item_quantity' => 0,
            'subtotal' => 16000,
            'additional_fee_total' => 0,
            'discount_amount' => 0,
            'total_amount' => 16000,
            'status' => 'pending_verification',
            'payment_status' => 'unpaid',
            'payment_method' => 'Cash',
        ]));

        Order::query()->create(array_merge(
            $queueService->prepareOrderData([
                'order_number' => 'ORD-CCCCCC',
                'customer_name' => 'Sari',
                'customer_phone' => '081234567892',
                'service_id' => $service->id,
                'weight_kg' => 3,
                'item_quantity' => 0,
                'subtotal' => 24000,
                'additional_fee_total' => 0,
                'discount_amount' => 0,
                'total_amount' => 24000,
                'status' => 'completed',
                'payment_status' => 'paid',
                'payment_method' => 'Cash',
            ]),
            ['completed_at' => now()]
        ));

        Machine::query()->create([
            'name' => 'Mesin Cuci 1',
            'type' => 'cuci',
            'capacity_kg' => 10,
            'status' => 'washing',
            'estimated_finish_time' => now()->subMinutes(4),
            'is_active' => true,
        ]);

        KnowledgeBase::query()->create([
            'question' => 'Berapa harga laundry per kilo?',
            'answer' => 'Mulai dari Rp 8.000 per kg.',
            'category' => 'harga',
            'keywords' => ['harga'],
            'is_active' => true,
        ]);

        KnowledgeBase::query()->create([
            'question' => 'Ada promo laundry sekarang?',
            'answer' => 'Ada promo aktif sesuai syarat.',
            'category' => 'promo',
            'keywords' => ['promo'],
            'is_active' => true,
        ]);

        $serviceInstance = app(DashboardInsightService::class);

        $business = $serviceInstance->getBusinessSnapshot();
        $operations = $serviceInstance->getOperationsSnapshot();
        $readiness = $serviceInstance->getChatbotReadiness();

        $this->assertSame(1, $business['active_orders']);
        $this->assertSame(3, $business['orders_today']);
        $this->assertSame(85000.0, (float) $business['orders_today_value']);
        $this->assertSame(1, $business['completed_today']);
        $this->assertSame(1, $business['overdue_machines']);

        $this->assertSame(1, $operations['ready']);
        $this->assertSame(1, $operations['pending_verification']);
        $this->assertSame(1, $operations['unpaid_active']);

        $this->assertSame(2, $readiness['active_entries']);
        $this->assertContains('layanan', $readiness['missing_categories']);
        $this->assertContains('harga', $readiness['thin_categories']);
        $this->assertContains('promo', $readiness['thin_categories']);

        Carbon::setTestNow();
    }
}
