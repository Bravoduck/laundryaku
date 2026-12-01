<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Service;
use App\Services\OrderQueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderQueueStatusApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withToken('test-bridge');
    }

    public function test_it_returns_real_time_queue_status_by_order_number(): void
    {
        $service = Service::query()->create([
            'name' => 'Cuci Kering Kiloan',
            'description' => 'Layanan reguler',
            'category' => 'Cuci Kering',
            'price_per_kg' => 8000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $queueService = app(OrderQueueService::class);

        $orderA = Order::query()->create($queueService->prepareOrderData([
            'order_number' => 'ORD-Q1W2E3',
            'customer_name' => 'Budi',
            'customer_phone' => '081234567890',
            'customer_address' => 'Depok',
            'service_id' => $service->id,
            'weight_kg' => 4,
            'subtotal' => 32000,
            'additional_fee_total' => 0,
            'discount_amount' => 0,
            'total_amount' => 32000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'Cash',
        ]));

        $orderB = Order::query()->create($queueService->prepareOrderData([
            'order_number' => 'ORD-R4T5Y6',
            'customer_name' => 'Sinta',
            'customer_phone' => '081111111111',
            'customer_address' => 'Depok',
            'service_id' => $service->id,
            'weight_kg' => 5,
            'subtotal' => 40000,
            'additional_fee_total' => 0,
            'discount_amount' => 0,
            'total_amount' => 40000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'Cash',
            'queue_date' => $orderA->queue_date?->toDateString(),
            'queued_at' => now()->addMinute()->format('Y-m-d H:i:s'),
        ]));

        $response = $this->getJson('/api/orders/queue-status?order_number='.$orderB->order_number.'&sender=6281111111111');

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('found', true)
            ->assertJsonPath('data.order_number', $orderB->order_number)
            ->assertJsonPath('data.queue_position', 2);
    }

    public function test_it_can_find_queue_status_by_customer_phone(): void
    {
        $service = Service::query()->create([
            'name' => 'Cuci Reguler',
            'description' => 'Layanan reguler',
            'category' => 'Cuci Kering',
            'price_per_kg' => 8000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $queueService = app(OrderQueueService::class);

        $order = Order::query()->create($queueService->prepareOrderData([
            'order_number' => 'ORD-U7I8O9',
            'customer_name' => 'Alya',
            'customer_phone' => '081290493785',
            'customer_address' => 'Depok',
            'service_id' => $service->id,
            'weight_kg' => 2,
            'subtotal' => 16000,
            'additional_fee_total' => 0,
            'discount_amount' => 0,
            'total_amount' => 16000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'Cash',
        ]));

        $response = $this->postJson('/api/orders/queue-status', [
            'customer_phone' => '6281290493785',
            'sender' => '6281290493785@s.whatsapp.net',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('found', true)
            ->assertJsonPath('data.order_number', $order->order_number)
            ->assertJsonMissingPath('data.customer_phone')
            ->assertJsonMissingPath('data.active_machine');
    }

    public function test_it_returns_multiple_orders_when_customer_phone_has_more_than_one_order(): void
    {
        $service = Service::query()->create([
            'name' => 'Cuci Reguler',
            'description' => 'Layanan reguler',
            'category' => 'Cuci Kering',
            'price_per_kg' => 8000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $queueService = app(OrderQueueService::class);

        Order::query()->create($queueService->prepareOrderData([
            'order_number' => 'ORD-P0A1S2',
            'customer_name' => 'Alya',
            'customer_phone' => '081290493785',
            'sender' => '6281290493785@s.whatsapp.net',
            'customer_address' => 'Depok',
            'service_id' => $service->id,
            'weight_kg' => 2,
            'subtotal' => 16000,
            'additional_fee_total' => 0,
            'discount_amount' => 0,
            'total_amount' => 16000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'Cash',
        ]));

        Order::query()->create($queueService->prepareOrderData([
            'order_number' => 'ORD-D3F4G5',
            'customer_name' => 'Alya',
            'customer_phone' => '6281290493785',
            'customer_address' => 'Depok',
            'service_id' => $service->id,
            'weight_kg' => 3,
            'subtotal' => 24000,
            'additional_fee_total' => 0,
            'discount_amount' => 0,
            'total_amount' => 24000,
            'status' => 'ready',
            'payment_status' => 'paid',
            'payment_method' => 'Cash',
        ]));

        $response = $this->postJson('/api/orders/queue-status', [
            'customer_phone' => '081290493785',
            'sender' => '6281290493785@s.whatsapp.net',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('found', true)
            ->assertJsonMissingPath('data.customer_phone')
            ->assertJsonCount(2, 'data.orders');
    }
}
