<?php

namespace Tests\Feature;

use App\Filament\Pages\StaffAccess;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\AdditionalFee;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\Promo;
use App\Models\Service;
use App\Models\User;
use App\Services\LaundryMachineWorkflowService;
use App\Services\OrderQueueService;
use App\Services\OrderStaffService;
use App\Services\PaymentStatusService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffOrderPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(bool $cashier = false): User
    {
        $user = User::factory()->staff()->create();
        $user->forceFill(['can_record_payments' => $cashier])->save();
        $this->actingAs($user);

        return $user;
    }

    private function order(array $extra = []): Order
    {
        $service = Service::create(['name' => 'Cuci Kering', 'category' => 'kiloan', 'price_per_kg' => 8000, 'price_per_item' => 0, 'is_active' => true]);

        return Order::create(array_merge(['customer_name' => 'Alya', 'customer_phone' => '6281234567890',
            'service_id' => $service->id, 'weight_kg' => 2, 'item_quantity' => 0, 'subtotal' => 16000, 'total_amount' => 16000,
            'service_price_per_kg' => 8000, 'service_price_per_item' => 0, 'status' => 'pending',
            'queue_date' => now()->toDateString(), 'queued_at' => now(), 'queue_number' => 1, 'notes' => 'Pisahkan putih'], $extra));
    }

    private function inputs(Order $order, array $extra = []): array
    {
        return array_merge($order->only(OrderStaffService::INTAKE_FIELDS), ['expected_revision' => $order->intake_revision, 'reason' => 'Koreksi hasil timbang'], $extra);
    }

    private function machine(string $type = 'cuci'): Machine
    {
        return Machine::create(['name' => 'Mesin '.$type, 'type' => $type, 'capacity_kg' => 10, 'is_active' => true, 'status' => 'available']);
    }

    public function test_staff_creates_order_with_system_fields_and_price_snapshots(): void
    {
        $staff = $this->staff();
        $service = Service::create(['name' => 'Cuci Express', 'category' => 'kiloan', 'price_per_kg' => 12000, 'price_per_item' => 0, 'is_active' => true]);
        Livewire::test(CreateOrder::class)->fillForm(['customer_name' => 'Benny', 'customer_phone' => '081234567890',
            'service_id' => $service->id, 'weight_kg' => 2, 'priority_level' => 0, 'subtotal' => 1, 'total_amount' => 1])
            ->call('create')->assertHasNoFormErrors();
        $order = Order::query()->sole();
        $this->assertSame(24000.0, (float) $order->total_amount);
        $this->assertSame(12000.0, (float) $order->service_price_per_kg);
        $this->assertSame(1, $order->priority_level);
        $this->assertSame($staff->id, $order->created_by);
        $this->assertNull($order->completed_at);
        $this->assertSame('created', $order->activities()->sole()->action);
    }

    public function test_correction_preserves_tariff_after_master_changes_and_audits_receipt_revision(): void
    {
        $staff = $this->staff();
        $order = $this->order();
        $order->service->update(['price_per_kg' => 15000]);
        $queue = [$order->queue_number, $order->queued_at->toISOString(), $order->order_number];
        $updated = app(OrderStaffService::class)->correctIntake($order, $staff, $this->inputs($order, ['weight_kg' => 3, 'total_amount' => 1]));
        $this->assertSame(24000.0, (float) $updated->total_amount);
        $this->assertSame(2, $updated->intake_revision);
        $this->assertSame($queue, [$updated->queue_number, $updated->queued_at->toISOString(), $updated->order_number]);
        $audit = $updated->activities()->first();
        $this->assertSame('intake_corrected', $audit->action);
        $this->assertSame(16000.0, (float) $audit->before_data['total_amount']);
        $this->assertSame(24000.0, (float) $audit->after_data['total_amount']);
        $this->assertSame($staff->id, $audit->changed_by);
    }

    public function test_correction_modal_on_detail_and_table_can_save_and_refresh(): void
    {
        $this->staff();
        $order = $this->order();
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionVisible('correct_intake')
            ->callAction('correct_intake', $this->inputs($order, ['weight_kg' => 3]))->assertHasNoActionErrors()
            ->assertNotified('Data penerimaan berhasil dikoreksi')->assertSee('24.000');
        Livewire::test(ListOrders::class)->callTableAction('correct_intake', $order->fresh(), $this->inputs($order->fresh(), ['customer_name' => 'Nama benar']))
            ->assertHasNoTableActionErrors()->assertNotified('Data penerimaan berhasil dikoreksi');
        $this->assertSame('Nama benar', $order->fresh()->customer_name);
    }

    public function test_phone_change_requires_customer_confirmation(): void
    {
        $staff = $this->staff();
        $order = $this->order();
        try {
            app(OrderStaffService::class)->correctIntake($order, $staff, $this->inputs($order, ['customer_phone' => '081234500000']));
            $this->fail('Phone changes require confirmation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('data.phone_confirmed', $exception->errors());
        }
        $this->assertSame('6281234567890', $order->fresh()->customer_phone);
        app(OrderStaffService::class)->correctIntake($order, $staff, $this->inputs($order, ['customer_phone' => '081234500000', 'phone_confirmed' => true]));
        $this->assertSame('6281234500000', $order->fresh()->customer_phone);
    }

    public static function protectedFields(): array
    {
        return array_map(fn ($field) => [$field], ['status', 'payment_status', 'order_number', 'queue_number', 'priority_level', 'completed_at', 'notes', 'service_price_per_kg']);
    }

    #[DataProvider('protectedFields')]
    public function test_correction_rejects_forged_protected_fields(string $field): void
    {
        $staff = $this->staff();
        $order = $this->order();
        $this->expectException(ValidationException::class);
        app(OrderStaffService::class)->correctIntake($order, $staff, $this->inputs($order, [$field => 'forged']));
    }

    public function test_two_open_correction_forms_cannot_overwrite_each_other(): void
    {
        $staff = $this->staff();
        $order = $this->order();
        $data = $this->inputs($order, ['weight_kg' => 3]);
        app(OrderStaffService::class)->correctIntake($order, $staff, $data);
        try {
            app(OrderStaffService::class)->correctIntake($order, $staff, array_merge($data, ['weight_kg' => 4]));
            $this->fail('Stale correction must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('data.reason', $exception->errors());
        }
        $this->assertSame(3.0, (float) $order->fresh()->weight_kg);
    }

    public function test_open_correction_form_is_locked_after_payment_or_processing(): void
    {
        $staff = $this->staff(true);
        foreach (['payment', 'processing'] as $trigger) {
            $order = $this->order();
            $data = $this->inputs($order, ['weight_kg' => 3]);
            if ($trigger === 'payment') {
                app(PaymentStatusService::class)->markPaid($order, $staff, 'Cash');
            } else {
                app(LaundryMachineWorkflowService::class)->startWashing($order, $this->machine(), 30);
            }
            try {
                app(OrderStaffService::class)->correctIntake($order, $staff, $data);
                $this->fail('Correction must be locked.');
            } catch (AuthorizationException) {
                $this->assertSame(2.0, (float) $order->fresh()->weight_kg);
            }
            Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('correct_intake');
        }
    }

    public function test_forged_fee_snapshot_uses_authoritative_master_amount(): void
    {
        $staff = $this->staff();
        $order = $this->order();
        $fee = AdditionalFee::create(['name' => 'Pewangi', 'fee_type' => 'fixed', 'amount' => 5000, 'is_active' => true]);
        $updated = app(OrderStaffService::class)->correctIntake($order, $staff, $this->inputs($order, ['additional_fee_lines' => [[
            'additional_fee_id' => $fee->id, 'fee_name' => 'Palsu', 'fee_type' => 'fixed', 'fee_amount' => 1,
        ]]]));
        $this->assertSame(21000.0, (float) $updated->total_amount);
        $this->assertSame(5000.0, (float) $updated->additionalFees()->sole()->unit_amount);
    }

    public function test_inactive_master_and_expired_promo_are_rejected(): void
    {
        $staff = $this->staff();
        $order = $this->order();
        $promo = Promo::create(['name' => 'Kedaluwarsa', 'discount_percent' => 50, 'is_active' => true, 'end_date' => now()->subDay()]);
        $this->expectException(ValidationException::class);
        app(OrderStaffService::class)->correctIntake($order, $staff, $this->inputs($order, ['promo_id' => $promo->id]));
    }

    public function test_cashier_grant_and_revocation_apply_to_stale_user_and_order(): void
    {
        $staff = $this->staff(true);
        $order = $this->order();
        User::whereKey($staff->id)->update(['can_record_payments' => false]);
        $this->assertFalse($staff->can('markPaid', $order));
        $this->expectException(AuthorizationException::class);
        app(PaymentStatusService::class)->markPaid($order, $staff, 'Cash');
    }

    public function test_cashier_can_record_once_and_cannot_reverse_payment(): void
    {
        $staff = $this->staff(true);
        $order = $this->order();
        app(PaymentStatusService::class)->markPaid($order, $staff, 'QRIS', 'QRIS-TEST-1');
        app(PaymentStatusService::class)->markPaid($order, $staff, 'Cash');
        $this->assertSame(1, $order->paymentStatusAudits()->count());
        $this->assertSame($staff->id, $order->fresh()->paid_by);
        $this->assertFalse($staff->can('correctPayment', $order));
        $this->expectException(AuthorizationException::class);
        app(PaymentStatusService::class)->correct($order, $staff, 'unpaid', 'Koreksi');
    }

    public function test_cashier_payment_modal_requires_confirmation_and_records_full_bill(): void
    {
        $staff = $this->staff(true);
        $order = $this->order();
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('mark_paid', ['payment_method' => 'Cash', 'funds_confirmed' => false])->assertHasActionErrors(['funds_confirmed']);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        Livewire::test(ListOrders::class)->callTableAction('mark_paid', $order, ['payment_method' => 'Cash', 'funds_confirmed' => true])
            ->assertHasNoTableActionErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame($staff->id, $order->fresh()->paid_by);
        $this->assertSame(16000.0, (float) $order->fresh()->total_amount);
    }

    public function test_cashier_cannot_record_non_cash_payment_without_reference(): void
    {
        $staff = $this->staff(true);
        $order = $this->order();
        $this->expectException(\InvalidArgumentException::class);
        app(PaymentStatusService::class)->markPaid($order, $staff, 'Transfer Bank');
    }

    public function test_staff_cannot_cancel_reopen_or_correct_final_order_using_services(): void
    {
        $staff = $this->staff(true);
        $order = $this->order(['status' => 'completed']);
        $service = app(OrderStaffService::class);
        foreach ([fn () => $service->cancel($order, $staff, 'Salah'), fn () => $service->reopen($order, $staff, 'Salah'),
            fn () => $service->correctIntake($order, $staff, $this->inputs($order))] as $operation) {
            try {
                $operation();
                $this->fail('Final order is locked for staff.');
            } catch (AuthorizationException) {
                $this->assertSame('completed', $order->fresh()->status);
            }
        }
    }

    public function test_staff_can_update_estimate_with_reason_and_final_order_is_locked(): void
    {
        $staff = $this->staff();
        $order = $this->order();
        $estimate = now()->addDays(3)->format('Y-m-d H:i:s');
        app(OrderStaffService::class)->changeEstimate($order, $staff, $estimate, 'Mesin sedang perawatan');
        $this->assertSame($estimate, $order->fresh()->estimated_ready_at->format('Y-m-d H:i:s'));
        $this->assertSame('estimate_changed', $order->activities()->first()->action);
        $order->update(['status' => 'completed']);
        $this->expectException(AuthorizationException::class);
        app(OrderStaffService::class)->changeEstimate($order, $staff, $estimate, 'Tidak boleh');
    }

    public function test_staff_operates_full_workflow_and_handover_requires_payment(): void
    {
        Http::fake();
        $staff = $this->staff(true);
        $order = $this->order();
        $workflow = app(LaundryMachineWorkflowService::class);
        $workflow->startWashing($order, $wash = $this->machine(), 30);
        $workflow->finishActiveProcessForMachine($wash);
        $workflow->startDrying($order, $dry = $this->machine('pengering'), 30);
        $workflow->finishActiveProcessForMachine($dry);
        $workflow->markReady($order);
        $this->assertFalse($workflow->canComplete($order->fresh()));
        try {
            $workflow->completeOrder($order, 'Staff cannot approve debt');
            $this->fail('Unpaid handover must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('belum lunas', $exception->getMessage());
        }
        app(PaymentStatusService::class)->markPaid($order, $staff, 'Cash');
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('complete_order', ['handed_over' => true])->assertHasNoActionErrors();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertNull($wash->fresh()->current_order_id);
        $this->assertNull($dry->fresh()->current_order_id);
        $this->assertGreaterThan(5, $order->activities()->count());
    }

    public function test_staff_notes_are_appended_and_final_order_is_locked(): void
    {
        $staff = $this->staff();
        $order = $this->order();
        app(OrderStaffService::class)->addNote($order, $staff, 'Noda pada kerah');
        app(OrderStaffService::class)->addNote($order, $staff, 'Gunakan pewangi lembut');
        $this->assertSame('Pisahkan putih', $order->fresh()->notes);
        $this->assertSame(2, $order->activities()->where('action', 'note_added')->count());
        $order->update(['status' => 'completed']);
        $this->expectException(AuthorizationException::class);
        app(OrderStaffService::class)->addNote($order, $staff, 'Tidak boleh');
    }

    public function test_owner_cancels_active_order_without_losing_payment_or_other_machine(): void
    {
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);
        $order = $this->order();
        $other = $this->order();
        $machine = $this->machine();
        $otherMachine = $this->machine();
        $workflow = app(LaundryMachineWorkflowService::class);
        $workflow->startWashing($order, $machine, 30);
        $workflow->startWashing($other, $otherMachine, 30);
        app(PaymentStatusService::class)->markPaid($order, $owner, 'Cash');
        app(OrderStaffService::class)->cancel($order, $owner, 'Pelanggan membatalkan');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNull($machine->fresh()->current_order_id);
        $this->assertSame($other->id, $otherMachine->fresh()->current_order_id);
        $this->assertSame('cancelled', $order->machineAssignments()->sole()->status);
        $this->assertSame('cancelled', $order->activities()->first()->action);
    }

    public function test_owner_credit_exception_requires_reason_and_reopen_is_audited(): void
    {
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);
        $order = $this->order(['status' => 'ready']);
        app(LaundryMachineWorkflowService::class)->completeOrder($order, 'Pelanggan perusahaan, jatuh tempo disepakati');
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame('credit_handover', $order->activities()->first()->action);
        app(OrderStaffService::class)->reopen($order, $owner, 'Penyerahan perlu dikoreksi');
        $this->assertSame('ready', $order->fresh()->status);
        $this->assertNull($order->fresh()->completed_at);
        $this->assertSame('reopened', $order->activities()->first()->action);
    }

    public function test_owner_manages_cashier_access_and_staff_cannot_open_page(): void
    {
        $staff = $this->staff();
        $this->get('/admin/staff-access')->assertForbidden();
        Livewire::test(StaffAccess::class)->assertForbidden();
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);
        $this->get('/admin/staff-access')->assertOk();
        Livewire::test(StaffAccess::class)->callTableAction('configure_cashier', $staff, ['can_record_payments' => true, 'reason' => 'Bertugas di kasir'])
            ->assertHasNoTableActionErrors()->assertNotified('Akses staff diperbarui');
        $this->assertTrue($staff->hasCashierAccess());
        $this->assertDatabaseHas('staff_permission_audits', ['user_id' => $staff->id, 'changed_by' => $owner->id, 'can_record_payments' => true]);
    }

    public function test_order_activity_cannot_be_edited_or_deleted(): void
    {
        $this->staff();
        $order = $this->order();
        $activity = $order->activities()->sole();
        foreach (['update', 'delete'] as $operation) {
            try {
                $operation === 'update' ? $activity->update(['reason' => 'Forged']) : $activity->delete();
                $this->fail('Activity must be immutable.');
            } catch (\LogicException) {
                $this->assertSame(1, OrderActivity::whereKey($activity->id)->count());
            }
        }
    }

    public function test_saved_promo_terms_survive_later_master_changes(): void
    {
        $staff = $this->staff();
        $order = $this->order();
        $promo = Promo::create(['name' => 'Promo Awal', 'discount_percent' => 10, 'min_order_weight' => 2, 'min_order_items' => 0, 'is_active' => true]);
        $data = OrderResource::prepareFormDataForPersistence($this->inputs($order, ['promo_id' => $promo->id]), $order)['data'];
        $order->fill($data)->save();
        $promo->update(['discount_percent' => 50, 'min_order_weight' => 10, 'is_active' => false]);
        $order->service->update(['price_per_kg' => 15000]);
        $updated = app(OrderStaffService::class)->correctIntake($order->fresh(), $staff, $this->inputs($order->fresh(), ['weight_kg' => 3]));
        $this->assertSame(2400.0, (float) $updated->discount_amount);
        $this->assertSame(21600.0, (float) $updated->total_amount);
        $this->assertSame(10, $updated->promo_snapshot['percent']);
    }

    public function test_modal_shows_errors_on_confirmation_and_stale_revision_fields(): void
    {
        $this->staff();
        $order = $this->order();
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('correct_intake', $this->inputs($order, ['customer_phone' => '081234500000']))
            ->assertHasActionErrors(['phone_confirmed']);
        Livewire::test(ListOrders::class)
            ->callTableAction('correct_intake', $order, $this->inputs($order, ['expected_revision' => 0]))
            ->assertHasTableActionErrors(['reason']);
        $this->assertSame(1, $order->fresh()->intake_revision);
    }

    public function test_queue_allocation_preserves_existing_numbers_and_never_reuses_issued_number(): void
    {
        $this->staff();
        $order = $this->order(['queue_number' => 8]);
        $queue = app(OrderQueueService::class);
        $this->assertSame(9, $queue->allocateQueueNumber(now()->toDateString()));
        $order->delete();
        $this->assertSame(10, $queue->allocateQueueNumber(now()->toDateString()));
        $this->assertSame(11, $queue->previewQueueNumber());
    }

    public function test_two_open_create_forms_get_distinct_queue_numbers_and_system_ids(): void
    {
        $this->staff();
        $order = $this->order();
        $input = ['customer_name' => 'Order baru', 'customer_phone' => '081234567890', 'service_id' => $order->service_id, 'weight_kg' => 2, 'order_number' => 'ORD-FORGE1'];
        $first = Livewire::test(CreateOrder::class);
        $second = Livewire::test(CreateOrder::class);
        $first->fillForm($input)->call('create')->assertHasNoFormErrors();
        $second->fillForm($input)->call('create')->assertHasNoFormErrors();
        $orders = Order::orderBy('id')->get();
        $this->assertSame([1, 2, 3], $orders->pluck('queue_number')->all());
        $this->assertSame(3, $orders->pluck('order_number')->unique()->count());
        $this->assertFalse($orders->contains('order_number', 'ORD-FORGE1'));
    }

    public function test_legacy_mixed_tariff_requires_owner_for_fee_correction(): void
    {
        $staff = $this->staff();
        $order = $this->order(['weight_kg' => 2, 'item_quantity' => 3, 'service_price_per_kg' => null, 'service_price_per_item' => null]);
        $fee = AdditionalFee::create(['name' => 'Pewangi', 'fee_type' => 'fixed', 'amount' => 5000, 'is_active' => true]);
        $this->expectException(ValidationException::class);
        app(OrderStaffService::class)->correctIntake($order, $staff, $this->inputs($order, ['additional_fee_lines' => [['additional_fee_id' => $fee->id]]]));
    }
}
