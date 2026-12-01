<?php

// Inject an event only into the isolated SQLite QA database. Never send to WhatsApp.
require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || ! str_contains(config('database.connections.sqlite.database'), 'whatsapp-inbox-20261007')) {
    throw new RuntimeException('QA events require the isolated WhatsApp inbox database.');
}
$event = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$started = microtime(true) * 1000;
$result = app(App\Services\WhatsAppInboxService::class)->ingest($event);
echo json_encode(['result' => $result, 'started_at' => $started, 'finished_at' => microtime(true) * 1000], JSON_THROW_ON_ERROR);
