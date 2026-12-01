<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 30)->nullable();
            $table->string('position', 100)->nullable();
            $table->text('address')->nullable();
            $table->text('staff_notes')->nullable();
            $table->date('joined_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('staff_permissions')->nullable();
            $table->softDeletes();
        });
        Schema::table('staff_permission_audits', function (Blueprint $table): void {
            $table->string('action')->default('permissions_updated');
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
        });
        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            $table->string('author_role', 30)->nullable();
            $table->string('author_name')->nullable();
            $table->string('deleted_by_role', 30)->nullable();
            $table->string('deleted_by_name')->nullable();
            $table->string('deletion_scope', 30)->nullable();
        });
        // Preserve attribution of existing panel messages before profiles can change.
        DB::table('whatsapp_messages')->whereNotNull('author_id')->orderBy('id')->chunkById(200, function ($messages): void {
            foreach ($messages as $message) {
                $author = DB::table('users')->find($message->author_id);
                if ($author) {
                    DB::table('whatsapp_messages')->where('id', $message->id)->update(['author_role' => $author->role, 'author_name' => $author->name]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', fn (Blueprint $table) => $table->dropColumn(['author_role', 'author_name', 'deleted_by_role', 'deleted_by_name', 'deletion_scope']));
        Schema::table('staff_permission_audits', fn (Blueprint $table) => $table->dropColumn(['action', 'before_data', 'after_data']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['phone', 'position', 'address', 'staff_notes', 'joined_at', 'is_active', 'staff_permissions', 'deleted_at']));
    }
};
