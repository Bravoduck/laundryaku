<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\OrderMachineAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LaundryMachineWorkflowService
{
    public function __construct(
        protected OrderQueueService $orderQueueService,
        protected WhatsAppOutboundService $whatsAppOutboundService,
    ) {}

    public function startWashing(Order $order, Machine $machine, int $minutes): OrderMachineAssignment
    {
        return $this->startProcess($order, $machine, OrderMachineAssignment::PROCESS_WASHING, 'cuci', 'washing', $minutes);
    }

    public function startDrying(Order $order, Machine $machine, int $minutes): OrderMachineAssignment
    {
        return $this->startProcess($order, $machine, OrderMachineAssignment::PROCESS_DRYING, 'pengering', 'drying', $minutes);
    }

    public function finishActiveProcessForOrder(Order $order, string $processType): OrderMachineAssignment
    {
        $assignment = OrderMachineAssignment::query()
            ->where('order_id', $order->id)
            ->where('process_type', $processType)
            ->where('status', OrderMachineAssignment::STATUS_ACTIVE)
            ->latest('started_at')
            ->latest('id')
            ->first();

        if ($assignment === null) {
            throw new \RuntimeException('Tidak ada proses aktif untuk order ini.');
        }

        return $this->finishAssignment($assignment);
    }

    public function finishActiveProcessForMachine(Machine $machine): OrderMachineAssignment
    {
        $assignment = OrderMachineAssignment::query()
            ->where('machine_id', $machine->id)
            ->where('status', OrderMachineAssignment::STATUS_ACTIVE)
            ->latest('started_at')
            ->latest('id')
            ->first();

        if ($assignment === null) {
            throw new \RuntimeException('Mesin ini tidak punya proses aktif.');
        }

        return $this->finishAssignment($assignment);
    }

    public function finishAssignment(OrderMachineAssignment $assignment): OrderMachineAssignment
    {
        return DB::transaction(function () use ($assignment): OrderMachineAssignment {
            $lockedAssignment = OrderMachineAssignment::query()
                ->lockForUpdate()
                ->findOrFail($assignment->id);

            if ($lockedAssignment->status !== OrderMachineAssignment::STATUS_ACTIVE) {
                throw new \RuntimeException('Proses ini sudah selesai atau tidak aktif.');
            }

            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($lockedAssignment->order_id);
            $this->authorizeOrder($lockedOrder);

            $lockedMachine = Machine::query()
                ->lockForUpdate()
                ->findOrFail($lockedAssignment->machine_id);

            $lockedAssignment->update([
                'status' => OrderMachineAssignment::STATUS_FINISHED,
                'finished_at' => now(),
            ]);

            $lockedMachine->update([
                'status' => 'available',
                'current_order_id' => null,
                'estimated_finish_time' => null,
            ]);

            if ($lockedAssignment->process_type === OrderMachineAssignment::PROCESS_DRYING) {
                $this->updateOrderStatus($lockedOrder, 'ironing');
            }
            OrderActivity::create(['order_id' => $lockedOrder->id, 'changed_by' => auth()->id(),
                'action' => 'machine_finished', 'before_data' => ['process' => $lockedAssignment->process_type, 'machine' => $lockedMachine->name, 'state' => 'active'],
                'after_data' => ['process' => $lockedAssignment->process_type, 'machine' => $lockedMachine->name, 'state' => 'finished'],
            ]);

            return $lockedAssignment->fresh(['order', 'machine']);
        });
    }

    public function finishUnassignedProcess(Machine $machine): Machine
    {
        return DB::transaction(function () use ($machine): Machine {
            $lockedMachine = Machine::query()->lockForUpdate()->findOrFail($machine->id);
            if (auth()->check()) {
                Gate::authorize('update', $lockedMachine);
            } elseif (! app()->runningInConsole()) {
                abort(403);
            }
            if (! $lockedMachine->isProcessing() || $lockedMachine->current_order_id !== null || $lockedMachine->activeAssignment()->exists()) {
                throw new \RuntimeException('Keadaan mesin telah berubah. Selesaikan proses melalui order yang terkait.');
            }
            $lockedMachine->update(['status' => 'available', 'estimated_finish_time' => null]);

            return $lockedMachine->fresh();
        });
    }

    public function moveToIroning(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $this->assertNoActiveAssignment($lockedOrder);
            $this->assertOrderIsNotFinal($lockedOrder);
            if (! $this->canMoveToIroning($lockedOrder)) {
                throw new \RuntimeException('Order hanya bisa masuk setrika setelah pengeringan selesai atau memakai layanan setrika saja.');
            }
            $this->updateOrderStatus($lockedOrder, 'ironing');

            return $lockedOrder->fresh(['activeMachineAssignment.machine', 'latestMachineAssignment.machine']);
        });
    }

    public function markReady(Order $order): Order
    {
        $updatedOrder = DB::transaction(function () use ($order): Order {
            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $this->assertNoActiveAssignment($lockedOrder);
            $this->assertOrderIsNotFinal($lockedOrder);
            if (! $this->canMarkReady($lockedOrder)) {
                throw new \RuntimeException('Order hanya bisa ditandai siap diambil setelah proses setrika.');
            }
            $this->updateOrderStatus($lockedOrder, 'ready', [
                'estimated_ready_at' => $lockedOrder->estimated_ready_at ?? now(),
            ]);

            return $lockedOrder->fresh(['service', 'activeMachineAssignment.machine', 'latestMachineAssignment.machine']);
        });

        $this->sendReadyNotificationIfNeeded($updatedOrder);

        return $updatedOrder->fresh(['service', 'activeMachineAssignment.machine', 'latestMachineAssignment.machine']);
    }

    public function completeOrder(Order $order, ?string $creditReason = null): Order
    {
        return DB::transaction(function () use ($order, $creditReason): Order {
            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $this->assertNoActiveAssignment($lockedOrder);

            if ($lockedOrder->status !== 'ready') {
                throw new \RuntimeException('Order hanya bisa diselesaikan setelah status Siap Diambil.');
            }
            if ($lockedOrder->payment_status !== Order::PAYMENT_PAID) {
                if (! auth()->user()?->isOwner() || blank($creditReason) || mb_strlen($creditReason) > 2000) {
                    throw new \RuntimeException('Pembayaran belum lunas. Catat pembayaran terlebih dahulu atau minta persetujuan piutang dari owner.');
                }
                $lockedOrder->auditAction = 'credit_handover';
                $lockedOrder->auditReason = trim($creditReason);
            }

            $this->updateOrderStatus($lockedOrder, 'completed', [
                'completed_at' => now(),
            ]);

            return $lockedOrder->fresh();
        });
    }

    public function sendReadyNotificationIfNeeded(Order $order): void
    {
        $order = $order->fresh();

        if ($order === null || $order->status !== 'ready' || $order->ready_notification_sent_at !== null) {
            return;
        }

        if (! $this->whatsAppOutboundService->sendReadyNotification($order)) {
            return;
        }

        $order->update([
            'ready_notification_sent_at' => now(),
        ]);
    }

    public function canStartWashing(Order $order): bool
    {
        return in_array($order->status, ['pending', 'picked_up'], true)
            && ! $this->isIroningOnly($order)
            && ! $this->hasActiveAssignment($order)
            && ! $this->isFinalStatus($order);
    }

    public function canFinishWashing(Order $order): bool
    {
        return $this->activeAssignment($order)?->process_type === OrderMachineAssignment::PROCESS_WASHING;
    }

    public function canStartDrying(Order $order): bool
    {
        return $order->status === 'washing'
            && ! $this->hasActiveAssignment($order)
            && ! $this->isFinalStatus($order);
    }

    public function canFinishDrying(Order $order): bool
    {
        return $this->activeAssignment($order)?->process_type === OrderMachineAssignment::PROCESS_DRYING;
    }

    public function canMoveToIroning(Order $order): bool
    {
        return ($order->status === 'drying'
                || (in_array($order->status, ['pending', 'picked_up'], true) && $this->isIroningOnly($order)))
            && ! $this->hasActiveAssignment($order)
            && ! $this->isFinalStatus($order);
    }

    public function canMarkReady(Order $order): bool
    {
        return $order->status === 'ironing'
            && ! $this->hasActiveAssignment($order)
            && ! $this->isFinalStatus($order);
    }

    public function canComplete(Order $order): bool
    {
        return $order->status === 'ready'
            && ($order->payment_status === Order::PAYMENT_PAID || auth()->user()?->isOwner())
            && ! $this->hasActiveAssignment($order);
    }

    public function canFinishMachineProcess(Machine $machine): bool
    {
        $assigned = $machine->relationLoaded('activeAssignment')
            ? $machine->activeAssignment !== null
            : $machine->activeAssignment()->exists();

        return $assigned || ($machine->isProcessing() && $machine->current_order_id === null);
    }

    public function getOperationalStageLabel(Order $order): string
    {
        $activeAssignment = $this->activeAssignment($order);

        if ($activeAssignment !== null) {
            $machineName = $activeAssignment->machine?->name ?? 'mesin';

            return match ($activeAssignment->process_type) {
                OrderMachineAssignment::PROCESS_WASHING => 'Sedang dicuci di '.$machineName,
                OrderMachineAssignment::PROCESS_DRYING => 'Sedang dikeringkan di '.$machineName,
                default => 'Sedang diproses di '.$machineName,
            };
        }

        return match ($order->status) {
            'pending' => $this->isIroningOnly($order) ? 'Menunggu setrika' : 'Menunggu mulai cuci',
            'picked_up' => $this->isIroningOnly($order) ? 'Siap masuk setrika' : 'Siap masuk mesin cuci',
            'washing' => 'Cuci selesai, menunggu pengering',
            'drying' => 'Pengeringan selesai, menunggu setrika',
            'ironing' => 'Sedang / menunggu setrika',
            'ready' => 'Siap diambil pelanggan',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => 'Menunggu proses',
        };
    }

    public function getOperationalStageColor(Order $order): string
    {
        if ($this->hasActiveAssignment($order)) {
            return 'warning';
        }

        return match ($order->status) {
            'ready', 'completed' => 'success',
            'cancelled' => 'danger',
            'pending', 'picked_up', 'washing', 'drying', 'ironing' => 'info',
            default => 'gray',
        };
    }

    public function defaultMinutes(string $processType): int
    {
        return match ($processType) {
            OrderMachineAssignment::PROCESS_DRYING => (int) config('laundryaku.workflow.default_drying_minutes', 35),
            default => (int) config('laundryaku.workflow.default_washing_minutes', 45),
        };
    }

    protected function startProcess(
        Order $order,
        Machine $machine,
        string $processType,
        string $machineType,
        string $orderStatus,
        int $minutes,
    ): OrderMachineAssignment {
        return DB::transaction(function () use ($order, $machine, $processType, $machineType, $orderStatus, $minutes): OrderMachineAssignment {
            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $lockedMachine = Machine::query()
                ->lockForUpdate()
                ->findOrFail($machine->id);

            $this->assertOrderIsNotFinal($lockedOrder);
            $this->assertNoActiveAssignment($lockedOrder);
            $this->assertMachineAvailable($lockedMachine, $machineType);
            if ($minutes < 1 || $minutes > 10080) {
                throw new \RuntimeException('Estimasi proses harus antara 1 dan 10080 menit.');
            }
            if ((float) $lockedOrder->weight_kg > (float) $lockedMachine->capacity_kg && (float) $lockedMachine->capacity_kg > 0) {
                throw new \RuntimeException('Berat cucian melebihi kapasitas mesin. Pilih mesin dengan kapasitas yang cukup.');
            }

            if ($processType === OrderMachineAssignment::PROCESS_WASHING && ! $this->canStartWashing($lockedOrder)) {
                throw new \RuntimeException('Order belum bisa masuk proses cuci.');
            }

            if ($processType === OrderMachineAssignment::PROCESS_DRYING && ! $this->canStartDrying($lockedOrder)) {
                throw new \RuntimeException('Order belum bisa masuk proses pengeringan.');
            }

            $minutes = max($minutes, 1);
            $startedAt = now();
            $estimatedFinishAt = $startedAt->copy()->addMinutes($minutes);

            $assignment = OrderMachineAssignment::create([
                'order_id' => $lockedOrder->id,
                'machine_id' => $lockedMachine->id,
                'process_type' => $processType,
                'status' => OrderMachineAssignment::STATUS_ACTIVE,
                'started_at' => $startedAt,
                'estimated_finish_at' => $estimatedFinishAt,
            ]);

            $this->updateOrderStatus($lockedOrder, $orderStatus, [
                'pickup_at' => $lockedOrder->pickup_at ?? $startedAt,
            ]);

            $lockedMachine->update([
                'status' => $processType,
                'current_order_id' => $lockedOrder->id,
                'estimated_finish_time' => $estimatedFinishAt,
            ]);

            return $assignment->fresh(['order', 'machine']);
        });
    }

    protected function updateOrderStatus(Order $order, string $status, array $extra = []): void
    {
        $payload = array_merge(['status' => $status], $extra);

        if (in_array($status, ['picked_up', 'washing', 'drying', 'ironing', 'ready', 'completed'], true) && $order->pickup_at === null) {
            $payload['pickup_at'] = now();
        }

        if ($status === 'completed' && $order->completed_at === null) {
            $payload['completed_at'] = now();
        }

        $order->update($this->orderQueueService->prepareOrderData($payload, $order));
    }

    protected function assertMachineAvailable(Machine $machine, string $machineType): void
    {
        if (! $machine->is_active) {
            throw new \RuntimeException('Mesin tidak aktif.');
        }

        if ($machine->type !== $machineType) {
            throw new \RuntimeException('Tipe mesin tidak sesuai dengan proses.');
        }

        if ($machine->status !== 'available' || $machine->current_order_id !== null) {
            throw new \RuntimeException('Mesin sedang tidak tersedia.');
        }

        if ($machine->activeAssignment()->exists()) {
            throw new \RuntimeException('Mesin masih punya proses aktif.');
        }
    }

    protected function assertOrderIsNotFinal(Order $order): void
    {
        $this->authorizeOrder($order);
        if ($this->isFinalStatus($order)) {
            throw new \RuntimeException('Order yang sudah selesai, dibatalkan, atau belum valid tidak bisa diproses mesin.');
        }
    }

    protected function assertNoActiveAssignment(Order $order): void
    {
        $this->authorizeOrder($order);
        if ($this->hasActiveAssignment($order)) {
            throw new \RuntimeException('Order masih punya proses mesin aktif.');
        }
    }

    protected function hasActiveAssignment(Order $order): bool
    {
        return $order->relationLoaded('activeMachineAssignment')
            ? $order->activeMachineAssignment !== null
            : $order->activeMachineAssignment()->exists();
    }

    protected function activeAssignment(Order $order): ?OrderMachineAssignment
    {
        return $order->relationLoaded('activeMachineAssignment')
            ? $order->activeMachineAssignment
            : $order->activeMachineAssignment()->with('machine')->first();
    }

    protected function isFinalStatus(Order $order): bool
    {
        return in_array($order->status, ['pending_verification', 'completed', 'cancelled'], true);
    }

    protected function authorizeOrder(Order $order): void
    {
        if (auth()->check()) {
            Gate::authorize('processOrder', $order);
        } elseif (! app()->runningInConsole()) {
            abort(403);
        }
    }

    protected function isIroningOnly(Order $order): bool
    {
        $service = $order->service;

        return $service !== null && (mb_strtolower(trim($service->category)) === 'setrika'
            || preg_match('/^setrika(?:\\s|$)/iu', trim($service->name)) === 1);
    }
}
