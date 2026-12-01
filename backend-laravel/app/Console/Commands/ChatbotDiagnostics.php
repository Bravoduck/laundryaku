<?php

namespace App\Console\Commands;

use App\Models\KnowledgeBase;
use App\Services\KnowledgeBaseSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ChatbotDiagnostics extends Command
{
    protected $signature = 'chatbot:diagnose';
    protected $description = 'Check database, customer FAQ visibility and FastAPI without sending WhatsApp messages';

    public function handle(): int
    {
        $start = microtime(true);
        try {
            DB::connection()->getPdo();
            $connectionMs = round((microtime(true) - $start) * 1000, 2);
            $start = microtime(true);
            $count = KnowledgeBase::query()->customerVisible()->count();
            $this->line('Database connection: '.$connectionMs.' ms; FAQ query: '.round((microtime(true) - $start) * 1000, 2).' ms');
            $this->line('Customer FAQs: '.$count.'; pending owner review: '.KnowledgeBase::where('needs_review', true)->count());
        } catch (\Throwable) {
            $this->error('Database unavailable or customer FAQ migration has not been applied.');
            return self::FAILURE;
        }
        $sync = app(KnowledgeBaseSyncService::class);
        $remote = $sync->getFastApiStatus();
        $local = $sync->getLastSyncStatus();
        $expectedVersion = $local['remote']['knowledge_base_version'] ?? null;
        $ready = ($remote['success'] ?? false) && ($remote['data']['data_count'] ?? 0) === $count
            && ! ($local['needs_sync'] ?? true)
            && ($expectedVersion === null || $expectedVersion === ($remote['data']['knowledge_base_version'] ?? null));
        $this->line('Bridge token: '.(config('laundryaku.bridge_token') ? 'configured' : 'missing'));
        $this->line('FastAPI: '.($ready ? 'ready, customer FAQ count matches' : 'unavailable or FAQ count differs'));
        return $ready && config('laundryaku.bridge_token') ? self::SUCCESS : self::FAILURE;
    }
}
