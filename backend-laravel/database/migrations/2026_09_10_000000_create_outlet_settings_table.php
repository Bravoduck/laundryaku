<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlet_settings', function (Blueprint $table) {
            $table->id();
            $table->string('business_name')->default('Laundryaku');
            $table->string('tagline')->nullable()->default('Bersih, Rapi, Wangi, & Terpercaya');
            $table->text('address')->nullable();
            $table->string('benchmark_location')->nullable()->comment('Patokan lokasi');
            $table->string('phone_number')->nullable();
            $table->string('weekday_hours')->default('08.00 - 20.00');
            $table->string('weekend_hours')->default('08.00 - 18.00');
            $table->json('payment_methods')->nullable();
            $table->string('bank_name')->nullable()->default('BCA');
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->string('qris_notes')->nullable()->default('QRIS dinamis & statis tersedia langsung di meja kasir outlet.');
            $table->unsignedInteger('pickup_radius_km')->default(5);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_settings');
    }
};
