<?php

namespace App\Services;

use App\Filament\Resources\OrderResource;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\OrderMachineAssignment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OrderStaffService
{
    public const INTAKE_FIELDS = ['customer_name', 'customer_phone', 'customer_address', 'service_id', 'promo_id', 'weight_kg', 'item_quantity'];

    public function correctIntake(Order $order, User $actor, array $data): Order
    {
        return DB::transaction(function () use ($order, $actor, $data): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('correctIntake', $locked);
            if (! $locked->canCorrectIntake()) {
                throw ValidationException::withMessages(['data.reason' => 'Data penerimaan terkunci karena order sudah diproses atau dibayar. Hubungi owner untuk koreksi.']);
            }
            $allowed = array_merge(self::INTAKE_FIELDS, ['additional_fee_lines', 'subtotal', 'total_amount', 'discount_amount', 'additional_fee_total', 'reason', 'phone_confirmed', 'expected_revision']);
            if (array_diff(array_keys($data), $allowed) !== []) {
                throw ValidationException::withMessages(['data.reason' => 'Form berisi perubahan di luar data penerimaan yang diizinkan.']);
            }
            Validator::make($data, [
                'customer_name' => ['required', 'string', 'max:255'],
                'customer_phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9\s().-]{7,28}$/'],
                'customer_address' => ['nullable', 'string', 'max:2000'],
                'service_id' => ['required', 'integer', 'exists:services,id'],
                'promo_id' => ['nullable', 'integer', 'exists:promos,id'],
                'weight_kg' => ['required', 'numeric', 'min:0', 'max:999999'],
                'item_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
                'additional_fee_lines' => ['array', 'max:50'],
                'additional_fee_lines.*' => ['array'],
                'reason' => ['required', 'string', 'max:2000'],
                'expected_revision' => ['required', 'integer'],
            ])->validate();
            $reason = $this->reason($data['reason']);
            $billChanged = collect(['service_id', 'promo_id', 'weight_kg', 'item_quantity'])
                ->contains(fn ($field): bool => (string) ($data[$field] ?? '') !== (string) ($locked->$field ?? '')
                    && ! (is_numeric($data[$field] ?? null) && (float) $data[$field] === (float) $locked->$field));
            $feeSignature = static fn (array $lines): array => array_map(static fn (array $line): string => filled($line['additional_fee_id'] ?? null)
                ? 'id:'.(int) $line['additional_fee_id'] : 'legacy:'.($line['fee_name'] ?? ''), array_values($lines));
            $feesChanged = array_key_exists('additional_fee_lines', $data)
                && $feeSignature($data['additional_fee_lines']) !== $feeSignature(OrderResource::getAdditionalFeeLinesForForm($locked));
            if ($actor->isStaff() && ($billChanged || $feesChanged) && ((($locked->service_price_per_kg === null || $locked->service_price_per_item === null)
                && $locked->weight_kg > 0 && $locked->item_quantity > 0) || ($locked->promo_id !== null && $locked->promo_snapshot === null))) {
                throw ValidationException::withMessages(['data.reason' => 'Tarif atau ketentuan promo order lama belum memiliki rincian harga tersimpan. Minta owner memeriksa tagihan sebelum koreksi.']);
            }
            if ((int) $data['expected_revision'] !== $locked->intake_revision) {
                throw ValidationException::withMessages(['data.reason' => 'Order sudah dikoreksi oleh pengguna lain. Muat ulang detail sebelum menyimpan.']);
            }
            $phone = app(OrderQueueService::class)->normalizePhone($data['customer_phone']);
            if ($phone !== app(OrderQueueService::class)->normalizePhone($locked->customer_phone)
                && ! filter_var($data['phone_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw ValidationException::withMessages(['data.phone_confirmed' => 'Konfirmasi nomor WhatsApp baru dengan pelanggan sebelum menyimpan.']);
            }
            $inputs = Arr::only($data, self::INTAKE_FIELDS);
            $inputs['additional_fee_lines'] = $data['additional_fee_lines'] ?? OrderResource::getAdditionalFeeLinesForForm($locked);
            $inputs['customer_phone'] = $phone;
            $before = $this->intakeSnapshot($locked);
            $prepared = OrderResource::prepareFormDataForPersistence($inputs, $locked);
            $locked->skipActivityLog = true;
            $locked->fill(Arr::only($prepared['data'], array_merge(self::INTAKE_FIELDS, [
                'subtotal', 'total_amount', 'additional_fee_total', 'discount_amount',
                'service_price_per_kg', 'service_price_per_item',
                'promo_snapshot',
            ])));
            if ((int) $locked->service_id !== (int) ($before['service_id'] ?? 0)) {
                $locked->priority_level = app(OrderQueueService::class)->inferPriorityLevel($locked->service_id);
            }
            $locked->intake_revision++;
            $locked->updated_by = $actor->id;
            $locked->save();
            OrderResource::syncAdditionalFeeSnapshots($locked, $prepared['additional_fee_lines']);
            $this->record($locked, $actor, 'intake_corrected', $reason, $before, $this->intakeSnapshot($locked->fresh()));

            return $locked->fresh();
        }, 3);
    }

    public function addNote(Order $order, User $actor, string $note): Order
    {
        return DB::transaction(function () use ($order, $actor, $note): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('addNote', $locked);
            $note = $this->reason($note);
            $this->record($locked, $actor, 'note_added', null, [], ['note' => $note]);

            return $locked;
        }, 3);
    }

    public function changeEstimate(Order $order, User $actor, string $estimate, string $reason): Order
    {
        Validator::make(['estimate' => $estimate], ['estimate' => ['required', 'date', 'after_or_equal:now']])->validate();

        return DB::transaction(function () use ($order, $actor, $estimate, $reason): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('changeEstimate', $locked);
            $locked->auditAction = 'estimate_changed';
            $locked->auditReason = $this->reason($reason);
            $locked->update(['estimated_ready_at' => $estimate]);

            return $locked->fresh();
        }, 3);
    }

    public function cancel(Order $order, User $actor, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('cancelOrder', $locked);
            if (! in_array($locked->status, Order::ACTIVE_STATUSES, true)) {
                throw ValidationException::withMessages(['data.reason' => 'Order ini tidak dapat dibatalkan dari tahap sekarang.']);
            }
            $reason = $this->reason($reason);
            $assignments = $locked->machineAssignments()->active()->lockForUpdate()->get();
            $machines = Machine::withTrashed()->where(fn ($query) => $query->where('current_order_id', $locked->id)
                ->orWhereIn('id', $assignments->pluck('machine_id')))->orderBy('id')->lockForUpdate()->get();
            foreach ($machines as $machine) {
                if (($machine->current_order_id === null || (int) $machine->current_order_id === $locked->id)
                    && ! $machine->assignments()->active()->where('order_id', '!=', $locked->id)->exists()) {
                    $machine->update(['current_order_id' => null, 'estimated_finish_time' => null,
                        'status' => $machine->isProcessing() ? 'available' : $machine->status]);
                }
            }
            foreach ($assignments as $assignment) {
                $assignment->update(['status' => OrderMachineAssignment::STATUS_CANCELLED, 'finished_at' => now(), 'notes' => $reason]);
            }
            $locked->auditAction = 'cancelled';
            $locked->auditReason = $reason;
            // Payment history is retained. Refund/correction remains an explicit owner action.
            $locked->update(['status' => 'cancelled']);

            return $locked->fresh();
        }, 3);
    }

    public function reopen(Order $order, User $actor, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('reopenOrder', $locked);
            if (! in_array($locked->status, ['completed', 'cancelled'], true) || $locked->activeMachineAssignment()->exists()) {
                throw ValidationException::withMessages(['data.reason' => 'Hanya order final tanpa mesin aktif yang dapat dibuka kembali.']);
            }
            $locked->auditAction = 'reopened';
            $locked->auditReason = $this->reason($reason);
            $locked->update(['status' => $locked->status === 'completed' ? 'ready' : 'picked_up',
                'completed_at' => null, 'ready_notification_sent_at' => null]);

            return $locked->fresh();
        }, 3);
    }

    protected function reason(string $reason): string
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:2000']])->validate();

        return $reason;
    }

    protected function intakeSnapshot(Order $order): array
    {
        return array_merge(Arr::only($order->getAttributes(), array_merge(self::INTAKE_FIELDS,
            ['subtotal', 'additional_fee_total', 'discount_amount', 'total_amount', 'intake_revision', 'priority_level'])),
            ['additional_fee_lines' => OrderResource::getAdditionalFeeLinesForForm($order)]);
    }

    protected function record(Order $order, User $actor, string $action, ?string $reason, array $before, array $after): void
    {
        OrderActivity::create(['order_id' => $order->id, 'changed_by' => $actor->id, 'action' => $action,
            'reason' => $reason, 'before_data' => $before, 'after_data' => $after]);
    }
}
