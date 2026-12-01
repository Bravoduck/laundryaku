<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

class WhatsAppRuntimeService
{
    public function ensureRunning(): bool
    {
        if (app()->runningUnitTests() || ! config('laundryaku.whatsapp_device.autostart')) {
            return false;
        }
        $url = parse_url(config('laundryaku.whatsapp_outbound.url'));
        // Local startup never touches an external gateway or an arbitrary process.
        if (! in_array($url['host'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)) {
            return false;
        }
        $lock = Cache::lock('whatsapp-device-start', 15);
        if (! $lock->get()) {
            return true;
        }
        try {
            if (! Cache::add('whatsapp-device-start-attempt', true, 10)) {
                return true;
            }
            $root = dirname(base_path());
            $node = (string) config('laundryaku.whatsapp_device.node_binary', 'node');
            if (PHP_OS_FAMILY === 'Windows') {
                $result = Process::timeout(8)->run(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass',
                    '-File', $root.'/scripts/start_whatsapp_service.ps1', '-NodePath', $node, '-Port', (string) ($url['port'] ?? 3001)]);
            } else {
                $log = $root.'/backend-whatsapp/.runtime';
                if (! is_dir($log)) {
                    mkdir($log, 0700, true);
                }
                $command = 'nohup '.escapeshellarg($node).' '.escapeshellarg($root.'/backend-whatsapp/supervisor.js')
                    .' >> '.escapeshellarg($log.'/service.out.log').' 2>> '.escapeshellarg($log.'/service.err.log').' < /dev/null &';
                $result = Process::timeout(3)->path($root.'/backend-whatsapp')->run(['sh', '-c', $command]);
            }

            return $result->successful();
        } catch (\Throwable $exception) {
            report($exception);

            return false;
        } finally {
            $lock->release();
        }
    }
}
