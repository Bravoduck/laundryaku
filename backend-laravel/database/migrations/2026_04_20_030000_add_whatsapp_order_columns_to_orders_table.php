<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'source_channel')) {
                $table->string('source_channel')->default('admin_panel')->after('order_number');
            }

            if (! Schema::hasColumn('orders', 'verification_status')) {
                $table->string('verification_status')->default('verified')->after('source_channel');
            }

            if (! Schema::hasColumn('orders', 'verification_code')) {
                $table->string('verification_code')->nullable()->after('verification_status');
            }

            if (! Schema::hasColumn('orders', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verification_code');
            }

            if (! Schema::hasColumn('orders', 'pickup_type')) {
                $table->string('pickup_type')->default('pickup')->after('payment_method');
            }

            if (! Schema::hasColumn('orders', 'requested_pickup_time')) {
                $table->timestamp('requested_pickup_time')->nullable()->after('pickup_type');
            }

            if (! Schema::hasColumn('orders', 'raw_order_message')) {
                $table->longText('raw_order_message')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'source_channel',
                'verification_status',
                'verification_code',
                'verified_at',
                'pickup_type',
                'requested_pickup_time',
                'raw_order_message',
            ]);
        });
    }
};
