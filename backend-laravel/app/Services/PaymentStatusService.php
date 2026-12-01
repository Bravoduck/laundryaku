<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderActivity;
use App\Models\OutletSetting;
use App\Models\PaymentStatusAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class PaymentStatusService
{
    public function markPaid(
        Order $order,
        User $actor,
        string $method,
        ?string $reference = null,
        ?string $note = null,
    ): Order {
        Gate::forUser($actor)->authorize('markPaid', $order);

        $method = trim($method);
        $reference = $this->normalizeOptionalText($reference, 255, 'Referensi pembayaran');
        $note = $this->normalizeOptionalText($note, 2000, 'Catatan pembayaran');

        if (! in_array($method, $this->allowedPaymentMethods(), true)) {
            throw new InvalidArgumentException('Metode pembayaran tidak valid.');
        }

        return DB::transaction(function () use ($order, $actor, $method, $reference, $note): Order {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('markPaid', $lockedOrder);
            if ($actor->isStaff() && $method !== 'Cash' && blank($reference)) {
                throw new InvalidArgumentException('Referensi pembayaran wajib diisi untuk pembayaran non-tunai.');
            }

            // Retry/double click aman: pembayaran yang sudah lunas tidak ditulis ulang.
            if ($lockedOrder->payment_status === Order::PAYMENT_PAID) {
                return $lockedOrder;
            }

            $before = $this->snapshot($lockedOrder);
            $paidAt = now();

            DB::table('orders')
                ->where('id', $lockedOrder->id)
                ->update([
                    'payment_status' => Order::PAYMENT_PAID,
                    'payment_method' => $method,
                    'paid_at' => $paidAt,
                    'paid_by' => $actor->id,
                    'updated_by' => $actor->id,
                    'payment_reference' => $reference,
                    'payment_note' => $note,
                    'updated_at' => now(),
                ]);

            $lockedOrder->refresh();
            $this->audit($lockedOrder, $actor, $before, null);

            return $lockedOrder;
        }, 3);
    }

    public function correct(Order $order, User $actor, string $status, string $reason): Order
    {
        Gate::forUser($actor)->authorize('correctPayment', $order);

        if (! in_array($status, [Order::PAYMENT_UNPAID, Order::PAYMENT_CANCELLED], true)) {
            throw new InvalidArgumentException('Status koreksi pembayaran tidak valid.');
        }

        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 2000) {
            throw new InvalidArgumentException('Alasan koreksi wajib diisi dan maksimal 2000 karakter.');
        }

        return DB::transaction(function () use ($order, $actor, $status, $reason): Order {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('correctPayment', $lockedOrder);

            if ($lockedOrder->payment_status === $status) {
                return $lockedOrder;
            }

            $before = $this->snapshot($lockedOrder);

            DB::table('orders')
                ->where('id', $lockedOrder->id)
                ->update([
                    'payment_status' => $status,
                    'payment_method' => null,
                    'paid_at' => null,
                    'paid_by' => null,
                    'updated_by' => $actor->id,
                    'payment_reference' => null,
                    'payment_note' => null,
                    'updated_at' => now(),
                ]);

            $lockedOrder->refresh();
            $this->audit($lockedOrder, $actor, $before, $reason);

            return $lockedOrder;
        }, 3);
    }

    public function allowedPaymentMethods(): array
    {
        $methods = OutletSetting::query()->first()?->payment_methods;
        $methods = is_array($methods) && $methods !== []
            ? $methods
            : config('laundryaku.payment_methods', ['Cash', 'Transfer Bank', 'QRIS']);

        return collect($methods)
            ->filter(fn (mixed $method): bool => is_string($method) && trim($method) !== '')
            ->map(fn (string $method): string => trim($method))
            ->unique()
            ->values()
            ->all();
    }

    protected function audit(Order $order, User $actor, array $before, ?string $reason): void
    {
        PaymentStatusAudit::query()->create([
            'order_id' => $order->id,
            'from_status' => $before['payment_status'],
            'to_status' => $order->payment_status,
            'changed_by' => $actor->id,
            'reason' => $reason,
            'before_data' => $before,
            'after_data' => $this->snapshot($order),
        ]);
        OrderActivity::create([
            'order_id' => $order->id, 'changed_by' => $actor->id,
            'action' => $reason === null ? 'payment_recorded' : 'payment_corrected',
            'reason' => $reason, 'before_data' => $before, 'after_data' => $this->snapshot($order),
        ]);
    }

    protected function snapshot(Order $order): array
    {
        return [
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'paid_at' => $order->paid_at?->toISOString(),
            'paid_by' => $order->paid_by,
            'payment_reference' => $order->payment_reference,
            'payment_note' => $order->payment_note,
            'total_amount' => (float) $order->total_amount,
        ];
    }

    protected function normalizeOptionalText(?string $value, int $maxLength, string $label): ?string
    {
        $value = trim((string) $value);

        if (mb_strlen($value) > $maxLength) {
            throw new InvalidArgumentException("{$label} maksimal {$maxLength} karakter.");
        }

        return $value === '' ? null : $value;
    }
}
