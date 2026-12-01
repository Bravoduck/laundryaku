<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table): void {
            $table->boolean('is_public')->default(true)->index();
            $table->boolean('needs_review')->default(false);
            $table->json('aliases')->nullable();
            $table->string('canonical_key')->nullable()->index();
            $table->string('response_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table): void {
            $table->dropIndex(['is_public']);
            $table->dropIndex(['canonical_key']);
            $table->dropColumn(['is_public', 'needs_review', 'aliases', 'canonical_key', 'response_key']);
        });
    }
};
