<?php

// Time simulation is restricted to the existing isolated SQLite QA database.
require __DIR__.'/../backend-laravel/vendor/autoload.php';
$app = require __DIR__.'/../backend-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || ! str_contains(config('database.connections.sqlite.database'), 'whatsapp-inbox-20261007')) {
    throw new RuntimeException('Handoff time simulation may only use the isolated inbox QA database.');
}
$conversation = App\Models\WhatsAppConversation::query()->where('phone', '6281234567890')->firstOrFail();
$mode = $argv[1] ?? 'normal';
if ($mode === 'inspect') {
    echo json_encode(['assigned' => $conversation->assigned_user_id, 'closed' => $conversation->is_closed,
        'needs_admin' => $conversation->needs_admin]);
    exit;
}
$owner = App\Models\User::query()->where('email', 'admin@laundryaku.test')->firstOrFail();
$seconds = ['normal' => 480, 'warning' => 115, 'reminder' => 180, 'near-expiry' => 3, 'expired' => -1];
if (! array_key_exists($mode, $seconds)) throw new RuntimeException('Unknown QA mode');
$conversation->update(['assigned_user_id' => $owner->id, 'human_expires_at' => now()->addSeconds($seconds[$mode]),
    'human_hold_until' => null, 'waiting_since' => $mode === 'reminder' ? now()->subMinutes(4) : null,
    'waiting_message_id' => null, 'waiting_reminded_at' => null, 'human_warned_at' => null,
    'needs_admin' => false, 'followup_user_id' => null, 'automation_pending_message_id' => null,
    'resume_notice_pending' => false, 'automation_version' => $conversation->automation_version + 1, 'is_closed' => false]);
app(App\Services\WhatsAppInboxRealtime::class)->publish();
echo json_encode(['mode' => $mode, 'id' => $conversation->id, 'expires' => $conversation->human_expires_at->timestamp]);
