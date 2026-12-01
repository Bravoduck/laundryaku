<?php

namespace Database\Seeders;

use App\Models\KnowledgeBase;
use App\Services\KnowledgeBaseSyncService;
use App\Support\CustomerKnowledgeCatalog;
use Illuminate\Database\Seeder;

class CustomerKnowledgeSeeder extends Seeder
{
    public function run(): void
    {
        KnowledgeBase::withoutEvents(function (): void {
            foreach (CustomerKnowledgeCatalog::rows() as $row) {
                // Preserve owner edits when the canonical FAQ already exists.
                KnowledgeBase::query()->firstOrCreate(['canonical_key' => $row['canonical_key']], $row);
            }
        });
        app(KnowledgeBaseSyncService::class)->markDirty();
    }
}
