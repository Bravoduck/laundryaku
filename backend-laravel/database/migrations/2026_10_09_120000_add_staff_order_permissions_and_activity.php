<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_record_payments')->default(false);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('intake_revision')->default(1);
            $table->decimal('service_price_per_kg', 14, 2)->nullable();
            $table->decimal('service_price_per_item', 14, 2)->nullable();
        });
        Schema::create('order_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->text('reason')->nullable();
            $table->json('before_data');
            $table->json('after_data');
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
        });
        Schema::create('staff_permission_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->boolean('can_record_payments');
            $table->text('reason');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_permission_audits');
        Schema::dropIfExists('order_activities');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['intake_revision', 'service_price_per_kg', 'service_price_per_item']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('can_record_payments'));
    }
};
