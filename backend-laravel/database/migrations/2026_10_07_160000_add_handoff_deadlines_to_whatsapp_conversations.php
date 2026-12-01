<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->timestamp('human_expires_at')->nullable()->index();
            $table->timestamp('human_hold_until')->nullable();
            $table->timestamp('waiting_since')->nullable();
            $table->unsignedBigInteger('waiting_message_id')->nullable();
            $table->timestamp('waiting_reminded_at')->nullable();
            $table->timestamp('human_warned_at')->nullable();
            $table->boolean('needs_admin')->default(false)->index();
            $table->foreignId('followup_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('automation_version')->default(0);
            $table->unsignedBigInteger('automation_pending_message_id')->nullable();
            $table->boolean('resume_notice_pending')->default(false);
        });

        // Existing takeovers receive a full grace period; no history is replayed.
        DB::table('whatsapp_conversations')->whereNotNull('assigned_user_id')->update([
            'human_expires_at' => now()->addMinutes(8),
        ]);
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->dropForeign(['followup_user_id']);
            $table->dropIndex(['human_expires_at']);
            $table->dropIndex(['needs_admin']);
            $table->dropColumn(['human_expires_at', 'human_hold_until', 'waiting_since', 'waiting_message_id',
                'waiting_reminded_at', 'human_warned_at', 'needs_admin', 'followup_user_id', 'automation_version',
                'automation_pending_message_id', 'resume_notice_pending']);
        });
    }
};
