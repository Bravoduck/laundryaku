<?php

namespace App\Observers;

use App\Models\Order;
use App\Models\OrderActivity;
use Illuminate\Support\Facades\Auth;

class OrderActivityObserver
{
    public function creating(Order $order): void
    {
        $order->created_by = Auth::id();
        $order->updated_by = Auth::id();
    }

    public function updating(Order $order): void
    {
        if (Auth::check()) {
            $order->updated_by = Auth::id();
        }
    }

    public function created(Order $order): void
    {
        $this->record($order, 'created', [], $order->getAttributes());
    }

    public function updated(Order $order): void
    {
        if ($order->skipActivityLog) {
            return;
        }
        $after = array_diff_key($order->getChanges(), array_flip(['updated_at', 'updated_by', 'ready_notification_sent_at']));
        if ($after === []) {
            return;
        }
        $before = array_intersect_key($order->getRawOriginal(), $after);
        $this->record($order, $order->auditAction ?? (isset($after['status']) ? 'status_changed' : 'updated'), $before, $after);
    }

    protected function record(Order $order, string $action, array $before, array $after): void
    {
        OrderActivity::create([
            'order_id' => $order->id, 'changed_by' => Auth::id(), 'action' => $action,
            'reason' => $order->auditReason, 'before_data' => $before, 'after_data' => $after,
        ]);
    }
}
