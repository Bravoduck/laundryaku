<?php

namespace App\Console\Commands;

use App\Models\KnowledgeBase;
use App\Services\KnowledgeBaseSyncService;
use Database\Seeders\CustomerKnowledgeSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CurateCustomerKnowledge extends Command
{
    protected $signature = 'chatbot:curate-knowledge {--archive-legacy : Unpublish unchanged legacy seed answers for owner review} {--export= : Write a customer-only snapshot to this path}';

    protected $description = 'Install reviewed customer FAQs without changing orders, services, prices or owner-edited FAQs';

    public function handle(): int
    {
        $backup = 'chatbot-backups/knowledge-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($backup, KnowledgeBase::query()->get()->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $archived = 0;
        DB::transaction(function () use (&$archived): void {
            if ($this->option('archive-legacy')) {
                $path = database_path('data/legacy_customer_knowledge.json');
                $rows = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
                foreach ($rows as $row) {
                    $archived += KnowledgeBase::query()->whereNull('canonical_key')
                        ->where('question', $row['question'])->where('answer', $row['answer'])
                        ->update(['is_public' => false, 'needs_review' => true]);
                }
            }
            app(CustomerKnowledgeSeeder::class)->run();
        });
        if ($path = $this->option('export')) {
            $data = app(KnowledgeBaseSyncService::class)->buildActiveSnapshot();
            file_put_contents($path, json_encode(['data' => $data, 'synced_at' => microtime(true)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
        $this->info("Customer FAQs installed; {$archived} legacy records marked for review. Backup: storage/app/private/{$backup}");
        return self::SUCCESS;
    }
}
