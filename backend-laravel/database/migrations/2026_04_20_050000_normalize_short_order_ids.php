<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders') || ! Schema::hasColumn('orders', 'order_number')) {
            return;
        }

        $usedOrderNumbers = DB::table('orders')
            ->whereNotNull('order_number')
            ->pluck('order_number')
            ->filter()
            ->all();

        DB::table('orders')
            ->orderBy('id')
            ->get()
            ->each(function (object $order) use (&$usedOrderNumbers): void {
                if (is_string($order->order_number) && preg_match('/^ORD-[A-Z0-9]{6}$/', $order->order_number) === 1) {
                    return;
                }

                $newOrderNumber = $this->generateUniqueOrderNumber($usedOrderNumbers);
                $usedOrderNumbers[] = $newOrderNumber;

                DB::table('orders')
                    ->where('id', $order->id)
                    ->update(['order_number' => $newOrderNumber]);
            });

        Schema::table('orders', function (Blueprint $table): void {
            $table->unique('order_number', 'orders_order_number_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_order_number_unique');
        });
    }

    private function generateUniqueOrderNumber(array $usedOrderNumbers): string
    {
        do {
            $orderNumber = 'ORD-'.Str::upper(Str::random(6));
        } while (
            in_array($orderNumber, $usedOrderNumbers, true)
            || DB::table('orders')->where('order_number', $orderNumber)->exists()
        );

        return $orderNumber;
    }
};
