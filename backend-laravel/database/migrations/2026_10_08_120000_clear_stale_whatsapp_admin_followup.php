<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Conversations already returned to automation must not retain the old handoff marker.
        DB::table('whatsapp_conversations')->whereNull('assigned_user_id')->update([
            'needs_admin' => false,
            'followup_user_id' => null,
        ]);
    }

    public function down(): void
    {
        // Historical admin markers cannot be reconstructed; messages remain intact.
    }
};
