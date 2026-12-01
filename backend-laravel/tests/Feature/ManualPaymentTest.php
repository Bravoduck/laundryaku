<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\Order;
use App\Models\PaymentStatusAudit;
use App\Models\User;
use App\Services\LaundryMachineWorkflowService;
use App\Services\PaymentStatusService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class ManualPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_mark_order_paid_and_audit_is_recorded(): void
    {
        $owner = User::factory()->owner()->create();
        $order = $this->createOrder();

        $updated = app(PaymentStatusService::class)->markPaid(
            $order,
            $owner,
            'Cash',
            'NOTA-001',
            'Diterima di kasir.',
        );

        $this->assertSame(Order::PAYMENT_PAID, $updated->payment_status);
        $this->assertSame('Cash', $updated->payment_method);
        $this->assertSame($owner->id, $updated->paid_by);
        $this->assertNotNull($updated->paid_at);
        $this->assertSame('NOTA-001', $updated->payment_reference);

        $audit = PaymentStatusAudit::query()->sole();
        $this->assertSame(Order::PAYMENT_UNPAID, $audit->from_status);
        $this->assertSame(Order::PAYMENT_PAID, $audit->to_status);
        $this->assertSame($owner->id, $audit->changed_by);
    }

    public function test_mark_paid_is_idempotent_for_stale_order_instances(): void
    {
        $owner = User::factory()->owner()->create();
        $order = $this->createOrder();
        $firstRequestOrder = Order::query()->findOrFail($order->id);
        $staleRetryOrder = Order::query()->findOrFail($order->id);
        $service = app(PaymentStatusService::class);

        $first = $service->markPaid($firstRequestOrder, $owner, 'Cash');
        $retry = $service->markPaid($staleRetryOrder, $owner, 'QRIS', 'RETRY');

        $this->assertSame(Order::PAYMENT_PAID, $retry->payment_status);
        $this->assertSame($first->paid_at?->toISOString(), $retry->paid_at?->toISOString());
        $this->assertSame('Cash', $retry->payment_method);
        $this->assertSame(1, PaymentStatusAudit::query()->count());
    }

    public function test_only_owner_can_correct_payment_and_reason_is_audited(): void
    {
        $staff = User::factory()->staff()->create();
        $owner = User::factory()->owner()->create();
        $order = $this->createOrder();
        $service = app(PaymentStatusService::class);
        $service->markPaid($order, $owner, 'Transfer Bank', 'TRX-1');

        try {
            $service->correct($order, $staff, Order::PAYMENT_CANCELLED, 'Salah transaksi.');
            $this->fail('Staff seharusnya tidak dapat mengoreksi pembayaran.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $corrected = $service->correct($order, $owner, Order::PAYMENT_CANCELLED, 'Transfer dibatalkan pelanggan.');

        $this->assertSame(Order::PAYMENT_CANCELLED, $corrected->payment_status);
        $this->assertNull($corrected->payment_method);
        $this->assertNull($corrected->paid_at);
        $this->assertNull($corrected->paid_by);
        $this->assertSame(2, PaymentStatusAudit::query()->count());
        $this->assertDatabaseHas('payment_status_audits', [
            'order_id' => $order->id,
            'from_status' => Order::PAYMENT_PAID,
            'to_status' => Order::PAYMENT_CANCELLED,
            'changed_by' => $owner->id,
            'reason' => 'Transfer dibatalkan pelanggan.',
        ]);
    }

    public function test_payment_fields_are_not_mass_assignable(): void
    {
        $order = $this->createOrder();

        $order->fill([
            'customer_name' => 'Nama Baru',
            'payment_status' => Order::PAYMENT_PAID,
            'payment_method' => 'Cash',
        ])->save();

        $order->refresh();
        $this->assertSame('Nama Baru', $order->customer_name);
        $this->assertSame(Order::PAYMENT_UNPAID, $order->payment_status);
        $this->assertNull($order->payment_method);
    }

    public function test_direct_payment_attribute_update_is_rejected(): void
    {
        $order = $this->createOrder();
        $order->payment_status = Order::PAYMENT_PAID;

        $this->expectException(LogicException::class);
        $order->save();
    }

    public function test_invalid_payment_method_is_rejected_before_order_update(): void
    {
        $owner = User::factory()->owner()->create();
        $order = $this->createOrder();

        $this->expectException(InvalidArgumentException::class);

        app(PaymentStatusService::class)->markPaid($order, $owner, 'Gateway Online');
    }

    public function test_payment_text_fields_are_length_limited(): void
    {
        $owner = User::factory()->owner()->create();
        $order = $this->createOrder();

        $this->expectException(InvalidArgumentException::class);

        app(PaymentStatusService::class)->markPaid($order, $owner, 'Cash', str_repeat('x', 256));
    }

    public function test_payment_audit_cannot_be_updated_or_deleted(): void
    {
        $owner = User::factory()->owner()->create();
        $order = $this->createOrder();
        app(PaymentStatusService::class)->markPaid($order, $owner, 'Cash');
        $audit = PaymentStatusAudit::query()->sole();

        $this->expectException(LogicException::class);
        $audit->update(['reason' => 'Tidak boleh']);
    }

    public function test_unpaid_order_can_enter_machine_production_independently(): void
    {
        $order = $this->createOrder();
        $machine = Machine::query()->create([
            'name' => 'Mesin Cuci 1',
            'type' => 'cuci',
            'capacity_kg' => 10,
            'status' => 'available',
            'is_active' => true,
        ]);

        $assignment = app(LaundryMachineWorkflowService::class)->startWashing($order, $machine, 30);

        $this->assertSame('active', $assignment->status);
        $this->assertSame('washing', $order->fresh()->status);
        $this->assertSame(Order::PAYMENT_UNPAID, $order->fresh()->payment_status);
    }

    protected function createOrder(): Order
    {
        return Order::query()->create([
            'order_number' => Order::generateUniqueOrderNumber(),
            'customer_name' => 'Pelanggan',
            'customer_phone' => '628123456789',
            'status' => 'pending',
            'total_amount' => 25000,
            'queued_at' => now(),
            'queue_date' => now()->toDateString(),
            'queue_number' => 1,
        ]);
    }
}
