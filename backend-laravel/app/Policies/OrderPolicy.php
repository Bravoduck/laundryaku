<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isOwner() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasStaffPermission('orders.view');
    }

    public function view(User $user, Order $order): bool
    {
        return $user->hasStaffPermission('orders.view');
    }

    public function create(User $user): bool
    {
        return $user->hasStaffPermission('orders.create');
    }

    public function update(User $user, Order $order): bool
    {
        return false;
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Order $order): bool
    {
        return false;
    }

    public function forceDelete(User $user, Order $order): bool
    {
        return false;
    }

    public function markPaid(User $user, Order $order): bool
    {
        return $user->hasCashierAccess() && in_array($order->status, Order::ACTIVE_STATUSES, true)
            && $order->payment_status !== Order::PAYMENT_CANCELLED;
    }

    public function correctIntake(User $user, Order $order): bool
    {
        return $user->hasStaffPermission('orders.correct') && $order->canCorrectIntake();
    }

    public function processOrder(User $user, Order $order): bool
    {
        return $user->hasStaffPermission('orders.process') && in_array($order->status, Order::ACTIVE_STATUSES, true);
    }

    public function addNote(User $user, Order $order): bool
    {
        return $user->hasStaffPermission('orders.notes') && in_array($order->status, Order::ACTIVE_STATUSES, true);
    }

    public function changeEstimate(User $user, Order $order): bool
    {
        return $user->hasStaffPermission('orders.estimate') && in_array($order->status, Order::ACTIVE_STATUSES, true);
    }

    public function cancelOrder(User $user, Order $order): bool
    {
        return false;
    }

    public function reopenOrder(User $user, Order $order): bool
    {
        return false;
    }

    public function correctPayment(User $user, Order $order): bool
    {
        return false;
    }
}
