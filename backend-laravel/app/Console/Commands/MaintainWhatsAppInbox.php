<?php

namespace App\Console\Commands;

use App\Services\WhatsAppHandoffService;
use App\Services\WhatsAppInboxService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class MaintainWhatsAppInbox extends Command
{
    protected $signature = 'whatsapp:maintain-inbox {--watch : Run every two seconds} {--no-send : Update timers only}';

    protected $description = 'Release expired human takeovers, signal reminders, and help unanswered customers';

    public function handle(WhatsAppHandoffService $handoff, WhatsAppInboxService $inbox): int
    {
        do {
            $lock = null;
            $acquired = false;
            try {
                if (config('laundryaku.whatsapp_inbox.enabled')) {
                    $lock = Cache::lock('whatsapp-inbox-maintenance', 120);
                    if ($acquired = $lock->get()) {
                        $released = $handoff->maintain();
                        $sent = $this->option('no-send') ? 0 : $inbox->deliverPendingAutomation();
                        if (! $this->option('watch') || $released || $sent) {
                            $this->info("Released: {$released}; automatic replies: {$sent}");
                        }
                    }
                }
            } catch (\Throwable $exception) {
                report($exception);
                if (! $this->option('watch')) {
                    throw $exception;
                }
                $this->error('Inbox maintenance will retry after a temporary failure.');
            } finally {
                if ($acquired) {
                    try {
                        $lock->release();
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            }
            if ($this->option('watch')) {
                sleep(2);
            }
        } while ($this->option('watch'));

        return self::SUCCESS;
    }
}
