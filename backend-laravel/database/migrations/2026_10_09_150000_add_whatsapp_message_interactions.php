<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            $table->json('provider_key')->nullable();
            $table->unsignedBigInteger('reply_to_id')->nullable()->index();
            $table->json('quoted')->nullable();
            $table->json('reactions')->nullable();
            $table->boolean('is_forwarded')->default(false);
            $table->timestamp('pinned_until')->nullable()->index();
            $table->timestamp('deleted_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('whatsapp_quick_replies', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 80);
            $table->string('shortcut', 40)->unique();
            $table->text('body');
            $table->timestamps();
        });
        DB::table('whatsapp_quick_replies')->insert([
            ['title' => 'Sapaan pelanggan', 'shortcut' => 'sapaan', 'body' => 'Halo Kak, terima kasih sudah menghubungi Laundryaku. Ada yang bisa kami bantu?', 'created_at' => now(), 'updated_at' => now()],
            ['title' => 'Ucapan terima kasih', 'shortcut' => 'terimakasih', 'body' => 'Terima kasih sudah menggunakan layanan Laundryaku. Semoga harinya menyenangkan!', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_quick_replies');
        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropIndex(['reply_to_id']);
            $table->dropIndex(['pinned_until']);
            $table->dropColumn(['provider_key', 'reply_to_id', 'quoted', 'reactions', 'is_forwarded', 'pinned_until', 'deleted_at']);
        });
    }
};
