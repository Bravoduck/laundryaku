<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['status', 'created_at'], 'orders_status_created_at_idx');
            $table->index(['status', 'priority_level', 'queued_at'], 'orders_queue_status_idx');
            $table->index(['payment_status', 'status'], 'orders_payment_status_idx');
            $table->index('completed_at', 'orders_completed_at_idx');
        });

        Schema::table('machines', function (Blueprint $table): void {
            $table->index(['is_active', 'status', 'estimated_finish_time'], 'machines_dashboard_status_idx');
        });

        Schema::table('knowledge_bases', function (Blueprint $table): void {
            $table->index(['is_active', 'category'], 'knowledge_bases_readiness_idx');
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table): void {
            $table->dropIndex('knowledge_bases_readiness_idx');
        });

        Schema::table('machines', function (Blueprint $table): void {
            $table->dropIndex('machines_dashboard_status_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_status_created_at_idx');
            $table->dropIndex('orders_queue_status_idx');
            $table->dropIndex('orders_payment_status_idx');
            $table->dropIndex('orders_completed_at_idx');
        });
    }
};