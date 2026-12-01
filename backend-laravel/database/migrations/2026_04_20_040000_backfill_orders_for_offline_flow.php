<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        $orders = DB::table('orders')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        $nextQueueNumbers = DB::table('orders')
            ->selectRaw('DATE(queue_date) as queue_date, MAX(queue_number) as max_queue_number')
            ->whereNotNull('queue_date')
            ->groupBy(DB::raw('DATE(queue_date)'))
            ->pluck('max_queue_number', 'queue_date')
            ->map(fn ($maxQueueNumber) => ((int) $maxQueueNumber) + 1)
            ->all();

        foreach ($orders as $order) {
            $createdAt = $order->created_at ? Carbon::parse($order->created_at) : now();
            $status = $order->status === 'pending_verification' ? 'pending' : $order->status;
            $queuedAt = $order->queued_at ? Carbon::parse($order->queued_at) : $createdAt->copy();
            $queueDate = $order->queue_date ? Carbon::parse($order->queue_date)->toDateString() : $queuedAt->toDateString();
            $update = [];

            if ($order->status !== $status) {
                $update['status'] = $status;
            }

            if (($order->source_channel ?? null) !== 'admin_panel') {
                $update['source_channel'] = 'admin_panel';
            }

            if (($order->verification_status ?? null) !== 'verified') {
                $update['verification_status'] = 'verified';
            }

            if ($order->verification_code !== null) {
                $update['verification_code'] = null;
            }

            if ($order->verified_at === null) {
                $update['verified_at'] = $createdAt;
            }

            if ($order->raw_order_message !== null) {
                $update['raw_order_message'] = null;
            }

            if (($order->pickup_type ?? null) === null) {
                $update['pickup_type'] = 'dropoff';
            }

            if ($order->queue_date === null) {
                $update['queue_date'] = $queueDate;
            }

            if ($order->queued_at === null) {
                $update['queued_at'] = $queuedAt;
            }

            if ($order->queue_number === null) {
                $nextQueueNumber = $nextQueueNumbers[$queueDate] ?? 1;
                $update['queue_number'] = $nextQueueNumber;
                $nextQueueNumbers[$queueDate] = $nextQueueNumber + 1;
            }

            if ($order->estimated_ready_at === null) {
                $update['estimated_ready_at'] = $queuedAt->copy()->addHours(24);
            }

            if ($update !== []) {
                DB::table('orders')
                    ->where('id', $order->id)
                    ->update($update);
            }
        }
    }

    public function down(): void {}
};
