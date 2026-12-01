<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['owner', 'staff'])
                ->default('staff')
                ->after('email')
                ->index();
        });

        // Akun yang sudah ada sebelumnya merupakan akun administrator/pemilik.
        DB::table('users')->update(['role' => 'owner']);

        DB::table('orders')
            ->whereNotIn('payment_status', ['unpaid', 'paid', 'cancelled'])
            ->update([
                'payment_status' => 'unpaid',
                'payment_method' => null,
            ]);

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('payment_method');
            $table->foreignId('paid_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
            $table->string('payment_reference')->nullable()->after('paid_by');
            $table->text('payment_note')->nullable()->after('payment_reference');
            $table->index('payment_status');
        });

        Schema::create('payment_status_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status');
            $table->string('to_status');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->json('before_data');
            $table->json('after_data');
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_status_audits');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_status']);
            $table->dropForeign(['paid_by']);
            $table->dropColumn([
                'paid_at',
                'paid_by',
                'payment_reference',
                'payment_note',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }
};
