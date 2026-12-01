<?php

require __DIR__.'/whatsapp_inbox_qa_seed.php';
$chat = App\Models\WhatsAppConversation::where('phone', '6281234567890')->firstOrFail();
$owner = App\Models\User::where('role', 'owner')->firstOrFail();
$staff = App\Models\User::where('role', 'staff')->firstOrFail();
$staff->update(['phone' => '0812 3456 7890', 'position' => 'Front desk', 'joined_at' => '2026-09-01', 'staff_permissions' => App\Support\StaffPermissions::defaults()]);
app(App\Services\WhatsAppInboxService::class)->claim($chat, $owner);
$fixtures = __DIR__.'/../.codex-backups/whatsapp-interactions-20261009/fixtures';
foreach ([['audio', 'voice.ogg', 'audio/ogg'], ['image', 'photo.jpg', 'image/jpeg'], ['video', 'video.mp4', 'video/mp4']] as $index => [$kind, $name, $mime]) {
    $id = (string) Illuminate\Support\Str::uuid();
    Illuminate\Support\Facades\Storage::disk('local')->put('whatsapp-media/'.$id.'.bin', file_get_contents($fixtures.'/'.$name));
    $chat->messages()->create(['direction' => 'inbound', 'source' => 'customer', 'provider_id' => 'QA-POLISH-'.$index,
        'kind' => $kind, 'body' => $kind === 'audio' ? 'Pesan suara' : ($kind === 'video' ? 'Video' : 'Foto'), 'status' => 'received', 'sent_at' => now()->subMinutes(4-$index),
        'media' => ['id' => $id, 'kind' => $kind, 'mime' => $mime, 'name' => $name, 'state' => 'ready', 'size' => filesize($fixtures.'/'.$name),
            'voice' => $kind === 'audio', 'duration' => $kind === 'audio' ? 2 : null, 'gif' => $kind === 'video',
            'waveform' => $kind === 'audio' ? [10,18,28,40,60,78,90,94,80,60,42,24,14,20,40,60,74,84,94,80,64,44,20,10] : []]]);
}
foreach ([['staff', $staff, 'Sari akan memeriksa cucian Kakak.', 'read'], ['owner', $owner, 'Cuciannya sudah siap diambil sore ini, Kak.', 'delivered'], ['owner', $owner, 'Pesan yang perlu dikirim ulang.', 'failed']] as [$role, $author, $body, $status]) {
    $chat->messages()->create(['direction' => 'outbound', 'source' => 'staff', 'client_id' => (string) Illuminate\Support\Str::uuid(), 'provider_id' => $status === 'failed' ? null : 'QA-'.$role,
        'author_id' => $author->id, 'author_role' => $role, 'author_name' => $author->name, 'body' => $body, 'kind' => 'text', 'status' => $status, 'sent_at' => now()]);
}
$audit = $chat->messages()->create(['direction' => 'outbound', 'source' => 'staff', 'body' => 'Pesan audit staff yang masih dapat diperiksa owner.', 'kind' => 'text', 'status' => 'sent', 'sent_at' => now()->subMinute(),
    'author_id' => $staff->id, 'author_role' => 'staff', 'author_name' => $staff->name]);
app(App\Services\WhatsAppInteractionService::class)->delete($audit, $staff);
echo "Staff and message QA fixtures ready.\n";
