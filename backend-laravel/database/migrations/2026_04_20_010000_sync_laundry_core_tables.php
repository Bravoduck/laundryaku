<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            if (! Schema::hasColumn('services', 'name')) {
                $table->string('name')->default('')->after('id');
            }
            if (! Schema::hasColumn('services', 'description')) {
                $table->text('description')->nullable()->after('name');
            }
            if (! Schema::hasColumn('services', 'category')) {
                $table->string('category')->default('Lainnya')->after('description');
            }
            if (! Schema::hasColumn('services', 'price_per_kg')) {
                $table->decimal('price_per_kg', 12, 2)->default(0)->after('category');
            }
            if (! Schema::hasColumn('services', 'price_per_item')) {
                $table->decimal('price_per_item', 12, 2)->default(0)->after('price_per_kg');
            }
            if (! Schema::hasColumn('services', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('price_per_item');
            }
        });

        Schema::table('additional_fees', function (Blueprint $table) {
            if (! Schema::hasColumn('additional_fees', 'name')) {
                $table->string('name')->default('')->after('id');
            }
            if (! Schema::hasColumn('additional_fees', 'description')) {
                $table->text('description')->nullable()->after('name');
            }
            if (! Schema::hasColumn('additional_fees', 'amount')) {
                $table->decimal('amount', 12, 2)->default(0)->after('description');
            }
            if (! Schema::hasColumn('additional_fees', 'fee_type')) {
                $table->string('fee_type')->default('fixed')->after('amount');
            }
            if (! Schema::hasColumn('additional_fees', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('fee_type');
            }
        });

        Schema::table('knowledge_bases', function (Blueprint $table) {
            if (! Schema::hasColumn('knowledge_bases', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('keywords');
            }
        });

        Schema::table('promos', function (Blueprint $table) {
            if (! Schema::hasColumn('promos', 'name')) {
                $table->string('name')->default('')->after('id');
            }
            if (! Schema::hasColumn('promos', 'description')) {
                $table->text('description')->nullable()->after('name');
            }
            if (! Schema::hasColumn('promos', 'code')) {
                $table->string('code')->nullable()->after('description');
            }
            if (! Schema::hasColumn('promos', 'discount_percent')) {
                $table->unsignedInteger('discount_percent')->default(0)->after('code');
            }
            if (! Schema::hasColumn('promos', 'min_order_weight')) {
                $table->decimal('min_order_weight', 8, 2)->nullable()->after('discount_percent');
            }
            if (! Schema::hasColumn('promos', 'start_date')) {
                $table->date('start_date')->nullable()->after('min_order_weight');
            }
            if (! Schema::hasColumn('promos', 'end_date')) {
                $table->date('end_date')->nullable()->after('start_date');
            }
            if (! Schema::hasColumn('promos', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('end_date');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'order_number')) {
                $table->string('order_number')->nullable()->after('id');
            }
            if (! Schema::hasColumn('orders', 'customer_name')) {
                $table->string('customer_name')->default('')->after('order_number');
            }
            if (! Schema::hasColumn('orders', 'customer_phone')) {
                $table->string('customer_phone')->default('')->after('customer_name');
            }
            if (! Schema::hasColumn('orders', 'customer_address')) {
                $table->text('customer_address')->nullable()->after('customer_phone');
            }
            if (! Schema::hasColumn('orders', 'service_id')) {
                $table->foreignId('service_id')->nullable()->after('customer_address')->constrained('services')->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'promo_id')) {
                $table->foreignId('promo_id')->nullable()->after('service_id')->constrained('promos')->nullOnDelete();
            }
            if (! Schema::hasColumn('orders', 'weight_kg')) {
                $table->decimal('weight_kg', 8, 2)->default(0)->after('promo_id');
            }
            if (! Schema::hasColumn('orders', 'subtotal')) {
                $table->decimal('subtotal', 12, 2)->default(0)->after('weight_kg');
            }
            if (! Schema::hasColumn('orders', 'additional_fee_total')) {
                $table->decimal('additional_fee_total', 12, 2)->default(0)->after('subtotal');
            }
            if (! Schema::hasColumn('orders', 'discount_amount')) {
                $table->decimal('discount_amount', 12, 2)->default(0)->after('additional_fee_total');
            }
            if (! Schema::hasColumn('orders', 'total_amount')) {
                $table->decimal('total_amount', 12, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('orders', 'status')) {
                $table->string('status')->default('pending')->after('total_amount');
            }
            if (! Schema::hasColumn('orders', 'payment_status')) {
                $table->string('payment_status')->default('unpaid')->after('status');
            }
            if (! Schema::hasColumn('orders', 'payment_method')) {
                $table->string('payment_method')->nullable()->after('payment_status');
            }
            if (! Schema::hasColumn('orders', 'notes')) {
                $table->text('notes')->nullable()->after('payment_method');
            }
            if (! Schema::hasColumn('orders', 'pickup_at')) {
                $table->timestamp('pickup_at')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('orders', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('pickup_at');
            }
        });

        Schema::table('machines', function (Blueprint $table) {
            if (! Schema::hasColumn('machines', 'name')) {
                $table->string('name')->default('')->after('id');
            }
            if (! Schema::hasColumn('machines', 'type')) {
                $table->string('type')->default('cuci')->after('name');
            }
            if (! Schema::hasColumn('machines', 'capacity_kg')) {
                $table->unsignedInteger('capacity_kg')->default(0)->after('type');
            }
            if (! Schema::hasColumn('machines', 'status')) {
                $table->string('status')->default('available')->after('capacity_kg');
            }
            if (! Schema::hasColumn('machines', 'current_order_id')) {
                $table->foreignId('current_order_id')->nullable()->after('status')->constrained('orders')->nullOnDelete();
            }
            if (! Schema::hasColumn('machines', 'estimated_finish_time')) {
                $table->timestamp('estimated_finish_time')->nullable()->after('current_order_id');
            }
            if (! Schema::hasColumn('machines', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('estimated_finish_time');
            }
        });

        Schema::table('order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('order_items', 'order_id')) {
                $table->foreignId('order_id')->nullable()->after('id')->constrained('orders')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('order_items', 'service_id')) {
                $table->foreignId('service_id')->nullable()->after('order_id')->constrained('services')->nullOnDelete();
            }
            if (! Schema::hasColumn('order_items', 'item_name')) {
                $table->string('item_name')->default('')->after('service_id');
            }
            if (! Schema::hasColumn('order_items', 'quantity')) {
                $table->unsignedInteger('quantity')->default(1)->after('item_name');
            }
            if (! Schema::hasColumn('order_items', 'unit_price')) {
                $table->decimal('unit_price', 12, 2)->default(0)->after('quantity');
            }
            if (! Schema::hasColumn('order_items', 'line_total')) {
                $table->decimal('line_total', 12, 2)->default(0)->after('unit_price');
            }
            if (! Schema::hasColumn('order_items', 'notes')) {
                $table->text('notes')->nullable()->after('line_total');
            }
        });

        Schema::table('order_machine_assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('order_machine_assignments', 'order_id')) {
                $table->foreignId('order_id')->nullable()->after('id')->constrained('orders')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('order_machine_assignments', 'machine_id')) {
                $table->foreignId('machine_id')->nullable()->after('order_id')->constrained('machines')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('order_machine_assignments', 'process_type')) {
                $table->string('process_type')->default('washing')->after('machine_id');
            }
            if (! Schema::hasColumn('order_machine_assignments', 'started_at')) {
                $table->timestamp('started_at')->nullable()->after('process_type');
            }
            if (! Schema::hasColumn('order_machine_assignments', 'finished_at')) {
                $table->timestamp('finished_at')->nullable()->after('started_at');
            }
            if (! Schema::hasColumn('order_machine_assignments', 'notes')) {
                $table->text('notes')->nullable()->after('finished_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('order_machine_assignments', function (Blueprint $table) {
            $table->dropColumn(['notes', 'finished_at', 'started_at', 'process_type']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['notes', 'line_total', 'unit_price', 'quantity', 'item_name']);
        });

        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'estimated_finish_time', 'status', 'capacity_kg', 'type', 'name']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'completed_at',
                'pickup_at',
                'notes',
                'payment_method',
                'payment_status',
                'status',
                'total_amount',
                'discount_amount',
                'additional_fee_total',
                'subtotal',
                'weight_kg',
                'customer_address',
                'customer_phone',
                'customer_name',
                'order_number',
            ]);
        });

        Schema::table('promos', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'end_date', 'start_date', 'min_order_weight', 'discount_percent', 'code', 'description', 'name']);
        });

        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->dropColumn(['is_active']);
        });

        Schema::table('additional_fees', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'fee_type', 'amount', 'description', 'name']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'price_per_item', 'price_per_kg', 'category', 'description', 'name']);
        });
    }
};
