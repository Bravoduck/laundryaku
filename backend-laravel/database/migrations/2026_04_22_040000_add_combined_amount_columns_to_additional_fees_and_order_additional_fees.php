<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('additional_fees', function (Blueprint $table) {
            if (! Schema::hasColumn('additional_fees', 'amount_per_kg')) {
                $table->decimal('amount_per_kg', 12, 2)->default(0)->after('amount');
            }

            if (! Schema::hasColumn('additional_fees', 'amount_per_item')) {
                $table->decimal('amount_per_item', 12, 2)->default(0)->after('amount_per_kg');
            }
        });

        Schema::table('order_additional_fees', function (Blueprint $table) {
            if (! Schema::hasColumn('order_additional_fees', 'unit_amount_per_kg')) {
                $table->decimal('unit_amount_per_kg', 12, 2)->default(0)->after('unit_amount');
            }

            if (! Schema::hasColumn('order_additional_fees', 'unit_amount_per_item')) {
                $table->decimal('unit_amount_per_item', 12, 2)->default(0)->after('unit_amount_per_kg');
            }

            if (! Schema::hasColumn('order_additional_fees', 'calculation_basis_kg')) {
                $table->decimal('calculation_basis_kg', 10, 2)->default(0)->after('calculation_basis');
            }

            if (! Schema::hasColumn('order_additional_fees', 'calculation_basis_item')) {
                $table->decimal('calculation_basis_item', 10, 2)->default(0)->after('calculation_basis_kg');
            }
        });
    }

    public function down(): void
    {
        Schema::table('order_additional_fees', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('order_additional_fees', 'unit_amount_per_kg') ? 'unit_amount_per_kg' : null,
                Schema::hasColumn('order_additional_fees', 'unit_amount_per_item') ? 'unit_amount_per_item' : null,
                Schema::hasColumn('order_additional_fees', 'calculation_basis_kg') ? 'calculation_basis_kg' : null,
                Schema::hasColumn('order_additional_fees', 'calculation_basis_item') ? 'calculation_basis_item' : null,
            ]);

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('additional_fees', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('additional_fees', 'amount_per_kg') ? 'amount_per_kg' : null,
                Schema::hasColumn('additional_fees', 'amount_per_item') ? 'amount_per_item' : null,
            ]);

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
