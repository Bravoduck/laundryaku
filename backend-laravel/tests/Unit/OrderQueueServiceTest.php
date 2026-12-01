<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Service;
use App\Services\OrderQueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OrderQueueServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_force_update_status_backwards_for_admin_correction(): void
    {
        Carbon::setTestNow('2026-04-22 04:10:00');

        $service = Service::query()->create([
            'name' => 'Cuci Reguler',
            'category' => 'Reguler',
            'price_per_kg' => 7000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $order = Order::query()->create(app(OrderQueueService::class)->prepareOrderData([
            'order_number' => '',
            'customer_name' => 'Han',
            'customer_phone' => '081290493785',
            'service_id' => $service->id,
            'weight_kg' => 3,
            'item_quantity' => 0,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'completed',
            'payment_status' => 'unpaid',
        ]));

        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertNull($order->pickup_at);

        Carbon::setTestNow('2026-04-22 04:30:00');

        app(OrderQueueService::class)->forceUpdateStatus($order, 'washing');

        $order->refresh();

        $this->assertSame('washing', $order->status);
        $this->assertNull($order->completed_at);
        $this->assertNotNull($order->pickup_at);

        Carbon::setTestNow();
    }

    public function test_standard_status_update_still_respects_workflow_direction(): void
    {
        Carbon::setTestNow('2026-04-22 04:20:00');

        $service = Service::query()->create([
            'name' => 'Cuci Reguler',
            'category' => 'Reguler',
            'price_per_kg' => 7000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $order = Order::query()->create(app(OrderQueueService::class)->prepareOrderData([
            'order_number' => '',
            'customer_name' => 'Neng Opi',
            'customer_phone' => '081290493700',
            'service_id' => $service->id,
            'weight_kg' => 2,
            'item_quantity' => 0,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'completed',
            'payment_status' => 'unpaid',
        ]));

        $completedAt = $order->completed_at;

        app(OrderQueueService::class)->updateStatus($order, 'washing');

        $order->refresh();

        $this->assertSame('completed', $order->status);
        $this->assertTrue($order->completed_at?->equalTo($completedAt));

        Carbon::setTestNow();
    }
}
