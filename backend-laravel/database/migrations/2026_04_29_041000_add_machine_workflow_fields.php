<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_machine_assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('order_machine_assignments', 'status')) {
                $table->string('status')->default('active')->after('process_type');
            }

            if (! Schema::hasColumn('order_machine_assignments', 'estimated_finish_at')) {
                $table->timestamp('estimated_finish_at')->nullable()->after('started_at');
            }

            $table->index(['order_id', 'status'], 'oma_order_status_idx');
            $table->index(['machine_id', 'status'], 'oma_machine_status_idx');
            $table->index(['process_type', 'status'], 'oma_process_status_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'ready_notification_sent_at')) {
                $table->timestamp('ready_notification_sent_at')->nullable()->after('completed_at');
            }
        });

        DB::table('order_machine_assignments')
            ->whereNotNull('finished_at')
            ->update(['status' => 'finished']);

        DB::table('order_machine_assignments')
            ->whereNull('finished_at')
            ->update(['status' => 'active']);

        DB::table('machines')
            ->whereIn('status', ['washing', 'drying'])
            ->whereNotNull('current_order_id')
            ->orderBy('id')
            ->get()
            ->each(function (object $machine): void {
                $exists = DB::table('order_machine_assignments')
                    ->where('order_id', $machine->current_order_id)
                    ->where('machine_id', $machine->id)
                    ->where('process_type', $machine->status)
                    ->where('status', 'active')
                    ->exists();

                if ($exists) {
                    return;
                }

                DB::table('order_machine_assignments')->insert([
                    'order_id' => $machine->current_order_id,
                    'machine_id' => $machine->id,
                    'process_type' => $machine->status,
                    'status' => 'active',
                    'started_at' => $machine->updated_at ?? now(),
                    'estimated_finish_at' => $machine->estimated_finish_time,
                    'finished_at' => null,
                    'notes' => 'Backfill dari status mesin aktif.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('order_machine_assignments', function (Blueprint $table) {
            $table->dropIndex('oma_order_status_idx');
            $table->dropIndex('oma_machine_status_idx');
            $table->dropIndex('oma_process_status_idx');

            if (Schema::hasColumn('order_machine_assignments', 'estimated_finish_at')) {
                $table->dropColumn('estimated_finish_at');
            }

            if (Schema::hasColumn('order_machine_assignments', 'status')) {
                $table->dropColumn('status');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'ready_notification_sent_at')) {
                $table->dropColumn('ready_notification_sent_at');
            }
        });
    }
};
