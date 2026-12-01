<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('machines')
            ->whereIn('status', ['washing', 'drying'])
            ->whereNotNull('current_order_id')
            ->orderBy('id')
            ->get()
            ->each(function (object $machine): void {
                DB::table('orders')
                    ->where('id', $machine->current_order_id)
                    ->whereNotIn('status', ['pending_verification', 'completed', 'cancelled'])
                    ->update([
                        'status' => $machine->status,
                        'pickup_at' => DB::raw('COALESCE(pickup_at, CURRENT_TIMESTAMP)'),
                        'updated_at' => now(),
                    ]);

                DB::table('order_machine_assignments')
                    ->where('order_id', $machine->current_order_id)
                    ->where('machine_id', $machine->id)
                    ->where('status', 'active')
                    ->update([
                        'process_type' => $machine->status,
                        'estimated_finish_at' => $machine->estimated_finish_time,
                        'updated_at' => now(),
                    ]);
            });
    }

    public function down(): void {}
};
