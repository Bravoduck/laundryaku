<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promos', function (Blueprint $table) {
            if (! Schema::hasColumn('promos', 'min_order_items')) {
                $table->unsignedInteger('min_order_items')->default(0)->after('min_order_weight');
            }
        });
    }

    public function down(): void
    {
        Schema::table('promos', function (Blueprint $table) {
            if (Schema::hasColumn('promos', 'min_order_items')) {
                $table->dropColumn('min_order_items');
            }
        });
    }
};
