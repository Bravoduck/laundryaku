<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'queue_date')) {
                $table->date('queue_date')->nullable()->after('order_number');
            }

            if (! Schema::hasColumn('orders', 'queue_number')) {
                $table->unsignedInteger('queue_number')->nullable()->after('queue_date');
            }

            if (! Schema::hasColumn('orders', 'priority_level')) {
                $table->unsignedTinyInteger('priority_level')->default(0)->after('queue_number');
            }

            if (! Schema::hasColumn('orders', 'queued_at')) {
                $table->timestamp('queued_at')->nullable()->after('priority_level');
            }

            if (! Schema::hasColumn('orders', 'estimated_ready_at')) {
                $table->timestamp('estimated_ready_at')->nullable()->after('queued_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'queue_date',
                'queue_number',
                'priority_level',
                'queued_at',
                'estimated_ready_at',
            ]);
        });
    }
};
