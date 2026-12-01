<?php

namespace Tests\Unit;

use App\Filament\Resources\OrderResource;
use App\Models\AdditionalFee;
use App\Models\Order;
use App\Models\Promo;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OrderResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_calculates_order_totals_from_item_quantity(): void
    {
        Carbon::setTestNow('2026-04-20 17:45:00');

        $service = Service::query()->create([
            'name' => 'Cuci Sepatu',
            'category' => 'Lainnya',
            'price_per_kg' => 0,
            'price_per_item' => 15000,
            'is_active' => true,
        ]);

        $promo = Promo::query()->create([
            'name' => 'Diskon Sepatu',
            'discount_percent' => 10,
            'is_active' => true,
        ]);

        $data = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Budi',
            'customer_phone' => '081290493785',
            'service_id' => $service->id,
            'promo_id' => $promo->id,
            'weight_kg' => 0,
            'item_quantity' => 3,
            'additional_fee_total' => 2000,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(3, $data['item_quantity']);
        $this->assertSame(45000.0, (float) $data['subtotal']);
        $this->assertSame(4500.0, (float) $data['discount_amount']);
        $this->assertSame(42500.0, (float) $data['total_amount']);
        $this->assertSame('2026-04-20 17:45:00', $data['queued_at']);

        Carbon::setTestNow();
    }

    public function test_it_only_applies_promo_when_minimum_weight_is_met(): void
    {
        Carbon::setTestNow('2026-04-22 08:00:00');

        $service = Service::query()->create([
            'name' => 'Cuci Reguler',
            'category' => 'Reguler',
            'price_per_kg' => 8000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $promo = Promo::query()->create([
            'name' => 'Diskon Minimal Lima Kilo',
            'discount_percent' => 10,
            'min_order_weight' => 5,
            'is_active' => true,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
        ]);

        $belowMinimum = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Raka',
            'customer_phone' => '081234567800',
            'service_id' => $service->id,
            'promo_id' => $promo->id,
            'weight_kg' => 3,
            'item_quantity' => 0,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(24000.0, (float) $belowMinimum['subtotal']);
        $this->assertSame(0.0, (float) $belowMinimum['discount_amount']);
        $this->assertSame(24000.0, (float) $belowMinimum['total_amount']);

        $meetsMinimum = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Raka',
            'customer_phone' => '081234567800',
            'service_id' => $service->id,
            'promo_id' => $promo->id,
            'weight_kg' => 5,
            'item_quantity' => 0,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(40000.0, (float) $meetsMinimum['subtotal']);
        $this->assertSame(4000.0, (float) $meetsMinimum['discount_amount']);
        $this->assertSame(36000.0, (float) $meetsMinimum['total_amount']);

        Carbon::setTestNow();
    }

    public function test_it_only_applies_promo_when_minimum_item_is_met(): void
    {
        Carbon::setTestNow('2026-04-22 08:10:00');

        $service = Service::query()->create([
            'name' => 'Cuci Sepatu',
            'category' => 'Satuan',
            'price_per_kg' => 0,
            'price_per_item' => 25000,
            'is_active' => true,
        ]);

        $promo = Promo::query()->create([
            'name' => 'Diskon Tiga Item',
            'discount_percent' => 20,
            'min_order_weight' => 0,
            'min_order_items' => 3,
            'is_active' => true,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
        ]);

        $belowMinimum = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Alya',
            'customer_phone' => '081234560001',
            'service_id' => $service->id,
            'promo_id' => $promo->id,
            'weight_kg' => 0,
            'item_quantity' => 2,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(50000.0, (float) $belowMinimum['subtotal']);
        $this->assertSame(0.0, (float) $belowMinimum['discount_amount']);
        $this->assertSame(50000.0, (float) $belowMinimum['total_amount']);

        $meetsMinimum = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Alya',
            'customer_phone' => '081234560001',
            'service_id' => $service->id,
            'promo_id' => $promo->id,
            'weight_kg' => 0,
            'item_quantity' => 3,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(75000.0, (float) $meetsMinimum['subtotal']);
        $this->assertSame(15000.0, (float) $meetsMinimum['discount_amount']);
        $this->assertSame(60000.0, (float) $meetsMinimum['total_amount']);

        Carbon::setTestNow();
    }

    public function test_it_requires_weight_and_item_when_both_promo_requirements_are_set(): void
    {
        Carbon::setTestNow('2026-04-22 08:20:00');

        $service = Service::query()->create([
            'name' => 'Cuci Campuran',
            'category' => 'Campuran',
            'price_per_kg' => 8000,
            'price_per_item' => 5000,
            'is_active' => true,
        ]);

        $promo = Promo::query()->create([
            'name' => 'Diskon Kombo',
            'discount_percent' => 10,
            'min_order_weight' => 5,
            'min_order_items' => 2,
            'is_active' => true,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
        ]);

        $missingItem = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Nisa',
            'customer_phone' => '081234560002',
            'service_id' => $service->id,
            'promo_id' => $promo->id,
            'weight_kg' => 5,
            'item_quantity' => 1,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(45000.0, (float) $missingItem['subtotal']);
        $this->assertSame(0.0, (float) $missingItem['discount_amount']);

        $meetsAllRequirements = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Nisa',
            'customer_phone' => '081234560002',
            'service_id' => $service->id,
            'promo_id' => $promo->id,
            'weight_kg' => 5,
            'item_quantity' => 2,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(50000.0, (float) $meetsAllRequirements['subtotal']);
        $this->assertSame(5000.0, (float) $meetsAllRequirements['discount_amount']);
        $this->assertSame(45000.0, (float) $meetsAllRequirements['total_amount']);

        Carbon::setTestNow();
    }

    public function test_it_prioritizes_weight_for_kiloan_services_even_if_item_price_exists(): void
    {
        Carbon::setTestNow('2026-04-20 18:15:00');

        $service = Service::query()->create([
            'name' => 'Cuci Express Kiloan',
            'category' => 'Paket Express',
            'description' => 'Layanan kiloan express.',
            'price_per_kg' => 12000,
            'price_per_item' => 3000,
            'is_active' => true,
        ]);

        $data = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Nadia',
            'customer_phone' => '081234567890',
            'service_id' => $service->id,
            'weight_kg' => 2.5,
            'item_quantity' => 4,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(4, $data['item_quantity']);
        $this->assertSame(2.5, (float) $data['weight_kg']);
        $this->assertSame(42000.0, (float) $data['subtotal']);
        $this->assertSame(42000.0, (float) $data['total_amount']);
        $this->assertSame('2026-04-20 18:15:00', $data['queued_at']);

        Carbon::setTestNow();
    }

    public function test_it_accumulates_weight_and_item_calculation_when_both_prices_exist(): void
    {
        Carbon::setTestNow('2026-04-20 18:30:00');

        $service = Service::query()->create([
            'name' => 'Cuci Express Kiloan',
            'category' => 'Paket Express',
            'description' => 'Layanan express dengan opsi per kilo dan per item.',
            'price_per_kg' => 12000,
            'price_per_item' => 3000,
            'is_active' => true,
        ]);

        $data = OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Rina',
            'customer_phone' => '081234500001',
            'service_id' => $service->id,
            'weight_kg' => 1,
            'item_quantity' => 2,
            'additional_fee_total' => 0,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertSame(2, $data['item_quantity']);
        $this->assertSame(1.0, (float) $data['weight_kg']);
        $this->assertSame(18000.0, (float) $data['subtotal']);
        $this->assertSame(18000.0, (float) $data['total_amount']);
        $this->assertSame('2026-04-20 18:30:00', $data['queued_at']);

        Carbon::setTestNow();
    }

    public function test_it_calculates_additional_fee_lines_automatically_from_master_fees(): void
    {
        Carbon::setTestNow('2026-04-22 03:30:00');

        $service = Service::query()->create([
            'name' => 'Cuci Kiloan',
            'category' => 'Reguler',
            'price_per_kg' => 8000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $fixedFee = AdditionalFee::query()->create([
            'name' => 'Biaya Jemput',
            'amount' => 5000,
            'fee_type' => AdditionalFee::TYPE_FIXED,
            'is_active' => true,
        ]);

        $perKgFee = AdditionalFee::query()->create([
            'name' => 'Biaya Express',
            'amount' => 4000,
            'fee_type' => AdditionalFee::TYPE_PER_KG,
            'is_active' => true,
        ]);

        $perItemFee = AdditionalFee::query()->create([
            'name' => 'Setrika Khusus',
            'amount' => 3000,
            'fee_type' => AdditionalFee::TYPE_PER_ITEM,
            'is_active' => true,
        ]);

        $prepared = OrderResource::prepareFormDataForPersistence([
            'order_number' => '',
            'customer_name' => 'Angga',
            'customer_phone' => '0817763785',
            'service_id' => $service->id,
            'weight_kg' => 4,
            'item_quantity' => 3,
            'additional_fee_lines' => [
                ['additional_fee_id' => $fixedFee->id],
                ['additional_fee_id' => $perKgFee->id],
                ['additional_fee_id' => $perItemFee->id],
            ],
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertCount(3, $prepared['additional_fee_lines']);
        $this->assertSame(5000.0, (float) $prepared['additional_fee_lines'][0]['calculated_total']);
        $this->assertSame(16000.0, (float) $prepared['additional_fee_lines'][1]['calculated_total']);
        $this->assertSame(9000.0, (float) $prepared['additional_fee_lines'][2]['calculated_total']);
        $this->assertSame(30000.0, (float) $prepared['data']['additional_fee_total']);
        $this->assertSame(32000.0, (float) $prepared['data']['subtotal']);
        $this->assertSame(62000.0, (float) $prepared['data']['total_amount']);
        $this->assertSame('2026-04-22 03:30:00', $prepared['data']['queued_at']);

        Carbon::setTestNow();
    }

    public function test_it_calculates_combined_additional_fee_lines_from_weight_and_item(): void
    {
        Carbon::setTestNow('2026-04-22 03:32:00');

        $service = Service::query()->create([
            'name' => 'Cuci Campuran',
            'category' => 'Reguler',
            'price_per_kg' => 7000,
            'price_per_item' => 2000,
            'is_active' => true,
        ]);

        $combinedFee = AdditionalFee::query()->create([
            'name' => 'Biaya Perawatan Campuran',
            'amount' => 0,
            'amount_per_kg' => 2000,
            'amount_per_item' => 1500,
            'fee_type' => AdditionalFee::TYPE_PER_KG_AND_ITEM,
            'is_active' => true,
        ]);

        $prepared = OrderResource::prepareFormDataForPersistence([
            'order_number' => '',
            'customer_name' => 'Salsa',
            'customer_phone' => '081200001111',
            'service_id' => $service->id,
            'weight_kg' => 3,
            'item_quantity' => 2,
            'additional_fee_lines' => [
                ['additional_fee_id' => $combinedFee->id],
            ],
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->assertCount(1, $prepared['additional_fee_lines']);
        $this->assertSame(0.0, (float) $prepared['additional_fee_lines'][0]['fee_amount']);
        $this->assertSame(2000.0, (float) $prepared['additional_fee_lines'][0]['fee_amount_per_kg']);
        $this->assertSame(1500.0, (float) $prepared['additional_fee_lines'][0]['fee_amount_per_item']);
        $this->assertSame(3.0, (float) $prepared['additional_fee_lines'][0]['calculation_basis_kg']);
        $this->assertSame(2.0, (float) $prepared['additional_fee_lines'][0]['calculation_basis_item']);
        $this->assertSame(9000.0, (float) $prepared['additional_fee_lines'][0]['calculated_total']);
        $this->assertSame(25000.0, (float) $prepared['data']['subtotal']);
        $this->assertSame(9000.0, (float) $prepared['data']['additional_fee_total']);
        $this->assertSame(34000.0, (float) $prepared['data']['total_amount']);

        Carbon::setTestNow();
    }

    public function test_it_builds_legacy_additional_fee_line_for_existing_orders_without_snapshots(): void
    {
        Carbon::setTestNow('2026-04-22 03:35:00');

        $order = Order::query()->create(OrderResource::normalizeFormData([
            'order_number' => '',
            'customer_name' => 'Neng Opi',
            'customer_phone' => '081290493785',
            'weight_kg' => 0,
            'item_quantity' => 0,
            'additional_fee_total' => 15000,
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]));

        $lines = OrderResource::getAdditionalFeeLinesForForm($order->fresh());

        $this->assertCount(1, $lines);
        $this->assertNull($lines[0]['additional_fee_id']);
        $this->assertSame('Biaya tambahan lama', $lines[0]['fee_name']);
        $this->assertSame(AdditionalFee::TYPE_FIXED, $lines[0]['fee_type']);
        $this->assertSame(15000.0, (float) $lines[0]['fee_amount']);
        $this->assertTrue($lines[0]['is_legacy_snapshot']);

        Carbon::setTestNow();
    }

    public function test_it_syncs_additional_fee_snapshots_per_order(): void
    {
        Carbon::setTestNow('2026-04-22 03:40:00');

        $service = Service::query()->create([
            'name' => 'Cuci Reguler',
            'category' => 'Reguler',
            'price_per_kg' => 7000,
            'price_per_item' => 0,
            'is_active' => true,
        ]);

        $additionalFee = AdditionalFee::query()->create([
            'name' => 'Biaya Jemput',
            'amount' => 5000,
            'fee_type' => AdditionalFee::TYPE_FIXED,
            'is_active' => true,
        ]);

        $prepared = OrderResource::prepareFormDataForPersistence([
            'order_number' => '',
            'customer_name' => 'Ezhar',
            'customer_phone' => '081234567890',
            'service_id' => $service->id,
            'weight_kg' => 2,
            'item_quantity' => 0,
            'additional_fee_lines' => [
                ['additional_fee_id' => $additionalFee->id],
            ],
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $order = Order::query()->create($prepared['data']);

        OrderResource::syncAdditionalFeeSnapshots($order, $prepared['additional_fee_lines']);

        $order->refresh();

        $this->assertCount(1, $order->additionalFees);
        $this->assertSame('Biaya Jemput', $order->additionalFees[0]->fee_name);
        $this->assertSame(5000.0, (float) $order->additionalFees[0]->unit_amount);
        $this->assertSame(5000.0, (float) $order->additionalFees[0]->calculated_total);
        $this->assertSame(5000.0, (float) $order->additional_fee_total);

        Carbon::setTestNow();
    }

    public function test_it_syncs_combined_additional_fee_snapshots_per_order(): void
    {
        Carbon::setTestNow('2026-04-22 03:45:00');

        $service = Service::query()->create([
            'name' => 'Cuci Reguler Campuran',
            'category' => 'Reguler',
            'price_per_kg' => 6000,
            'price_per_item' => 2500,
            'is_active' => true,
        ]);

        $combinedFee = AdditionalFee::query()->create([
            'name' => 'Biaya Perawatan Campuran',
            'amount' => 0,
            'amount_per_kg' => 2500,
            'amount_per_item' => 1000,
            'fee_type' => AdditionalFee::TYPE_PER_KG_AND_ITEM,
            'is_active' => true,
        ]);

        $prepared = OrderResource::prepareFormDataForPersistence([
            'order_number' => '',
            'customer_name' => 'Dita',
            'customer_phone' => '081200009999',
            'service_id' => $service->id,
            'weight_kg' => 2,
            'item_quantity' => 4,
            'additional_fee_lines' => [
                ['additional_fee_id' => $combinedFee->id],
            ],
            'priority_level' => 0,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $order = Order::query()->create($prepared['data']);

        OrderResource::syncAdditionalFeeSnapshots($order, $prepared['additional_fee_lines']);

        $order->refresh();

        $this->assertCount(1, $order->additionalFees);
        $this->assertSame('Biaya Perawatan Campuran', $order->additionalFees[0]->fee_name);
        $this->assertSame(0.0, (float) $order->additionalFees[0]->unit_amount);
        $this->assertSame(2500.0, (float) $order->additionalFees[0]->unit_amount_per_kg);
        $this->assertSame(1000.0, (float) $order->additionalFees[0]->unit_amount_per_item);
        $this->assertSame(2.0, (float) $order->additionalFees[0]->calculation_basis_kg);
        $this->assertSame(4.0, (float) $order->additionalFees[0]->calculation_basis_item);
        $this->assertSame(9000.0, (float) $order->additionalFees[0]->calculated_total);

        $lines = OrderResource::getAdditionalFeeLinesForForm($order->fresh('additionalFees'));

        $this->assertCount(1, $lines);
        $this->assertSame(2500.0, (float) $lines[0]['fee_amount_per_kg']);
        $this->assertSame(1000.0, (float) $lines[0]['fee_amount_per_item']);
        $this->assertSame(2.0, (float) $lines[0]['calculation_basis_kg']);
        $this->assertSame(4.0, (float) $lines[0]['calculation_basis_item']);

        Carbon::setTestNow();
    }
}
