<?php

namespace Tests\Unit;

use App\Models\Order;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_generates_short_unique_order_ids(): void
    {
        Order::query()->create([
            'order_number' => 'ORD-ABC123',
        ]);

        $generated = Order::generateUniqueOrderNumber();

        $this->assertMatchesRegularExpression('/^ORD-[A-Z0-9]{6}$/', $generated);
        $this->assertNotSame('ORD-ABC123', $generated);
    }

    public function test_every_new_order_gets_an_id_even_without_form_preparation(): void
    {
        $first = Order::query()->create([]);
        $second = Order::query()->create(['order_number' => '   ']);

        $this->assertMatchesRegularExpression('/^ORD-[A-Z0-9]{6}$/', $first->order_number);
        $this->assertMatchesRegularExpression('/^ORD-[A-Z0-9]{6}$/', $second->order_number);
        $this->assertNotSame($first->order_number, $second->order_number);
        $this->assertSame($first->order_number, $first->getRouteKey());
        $this->assertSame($first->id, $first->getKey());
    }

    public function test_order_id_is_normalized_on_creation(): void
    {
        $order = Order::query()->create(['order_number' => ' ord-abc123 ']);

        $this->assertSame('ORD-ABC123', $order->fresh()->order_number);
    }

    public function test_existing_order_id_cannot_be_changed(): void
    {
        $order = Order::query()->create(['order_number' => 'ORD-ABC123']);
        try {
            $order->update(['order_number' => 'ORD-DEF456']);
            $this->fail('Order ID harus tetap setelah order dibuat.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('Order ID', $exception->getMessage());
        }

        $this->assertSame('ORD-ABC123', $order->fresh()->order_number);
    }

    public function test_database_rejects_duplicate_order_ids(): void
    {
        Order::query()->create(['order_number' => 'ORD-ABC123']);

        $this->expectException(QueryException::class);
        Order::query()->create(['order_number' => 'ORD-ABC123']);
    }
}
