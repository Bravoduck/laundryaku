<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderMachineAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OrderDeletionService
{
    public function delete(Order $order, User $actor): bool
    {
        Gate::forUser($actor)->authorize('delete', $order);

        $deleted = DB::transaction(function () use ($order): bool {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->getKey());
            $activeMachineIds = $lockedOrder->machineAssignments()
                ->where('status', OrderMachineAssignment::STATUS_ACTIVE)
                ->lockForUpdate()->pluck('machine_id');

            $machines = Machine::withTrashed()
                ->where(fn ($query) => $query->where('current_order_id', $lockedOrder->id)->orWhereIn('id', $activeMachineIds))
                ->orderBy('id')->lockForUpdate()->get();

            foreach ($machines as $machine) {
                // Never release a machine that has already been assigned to another order.
                if ($machine->current_order_id !== null && (int) $machine->current_order_id !== $lockedOrder->id) {
                    continue;
                }

                if ($machine->assignments()->active()->where('order_id', '!=', $lockedOrder->id)->exists()) {
                    continue;
                }

                $machine->update([
                    'current_order_id' => null,
                    'estimated_finish_time' => null,
                    'status' => $machine->isProcessing() ? 'available' : $machine->status,
                ]);
            }

            return (bool) $lockedOrder->delete();
        }, attempts: 3);

        if ($deleted) {
            $order->exists = false;
        }

        return $deleted;
    }
}
