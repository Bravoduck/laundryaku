<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_additional_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('additional_fee_id')->nullable()->index();
            $table->string('fee_name');
            $table->string('fee_type')->default('fixed');
            $table->decimal('unit_amount', 12, 2)->default(0);
            $table->decimal('calculation_basis', 10, 2)->default(1);
            $table->decimal('calculated_total', 12, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_additional_fees');
    }
};
