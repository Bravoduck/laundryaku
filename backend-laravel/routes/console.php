<?php

use App\Services\KnowledgeBaseSyncService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('whatsapp:maintain-inbox')->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('chatbot:sync-knowledge-base', function (KnowledgeBaseSyncService $syncService) {
    $result = $syncService->syncActiveKnowledgeBase();

    if ($result['success']) {
        $this->info("Knowledge base tersinkron ({$result['count']} data aktif).");

        return self::SUCCESS;
    }

    $this->error('Sinkronisasi knowledge base gagal: '.$result['message']);

    return self::FAILURE;
})->purpose('Sync active knowledge base snapshot to FastAPI');
