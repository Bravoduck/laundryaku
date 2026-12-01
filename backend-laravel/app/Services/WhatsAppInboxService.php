<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class WhatsAppInboxService
{
    public function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '62'.$phone;
        }
        if (! preg_match('/^62\d{8,13}$/', $phone)) {
            throw ValidationException::withMessages(['phone' => 'Masukkan nomor WhatsApp Indonesia yang valid, contoh 081234567890.']);
        }

        return $phone;
    }

    public function orders(string $phone): Collection
    {
        return Order::query()->forCustomerPhone($this->normalizePhone($phone))
            ->with('service')->latest()->latest('id')->limit(5)->get();
    }

    public function open(string $phone, ?string $customName = null): WhatsAppConversation
    {
        $phone = $this->normalizePhone($phone);
        $customName = $this->validateCustomName($customName);

        $conversation = WhatsAppConversation::query()->firstOrCreate(['phone' => $phone], [
            'custom_name' => $customName,
        ]);
        if ($customName !== null && ! $conversation->wasRecentlyCreated) {
            $conversation->update(['custom_name' => $customName]);
        }
        if ($conversation->wasRecentlyCreated || $conversation->wasChanged('custom_name')) {
            app(WhatsAppInboxRealtime::class)->publish();
        }

        return $conversation;
    }

    public function setCustomName(WhatsAppConversation $conversation, ?string $customName): void
    {
        $conversation->update(['custom_name' => $this->validateCustomName($customName)]);
        if ($conversation->wasChanged('custom_name')) {
            app(WhatsAppInboxRealtime::class)->publish();
        }
    }

    private function validateCustomName(?string $customName): ?string
    {
        $customName = trim($customName ?? '');
        if (mb_strlen($customName) > 100) {
            throw ValidationException::withMessages(['customName' => 'Nama penanda maksimal 100 karakter.']);
        }

        return $customName === '' ? null : $customName;
    }

    public function shouldReply(string $phone, ?int $messageId = null, ?int $version = null): bool
    {
        return DB::transaction(function () use ($phone, $messageId, $version): bool {
            $conversation = WhatsAppConversation::query()->where('phone', $this->normalizePhone($phone))->lockForUpdate()->first();
            if (! $conversation) {
                return $messageId === null && $version === null;
            }
            app(WhatsAppHandoffService::class)->expireLocked($conversation);

            return $conversation->assigned_user_id === null
                && ($version === null || $conversation->automation_version === $version)
                && ($messageId === null || (int) $conversation->messages()->where('direction', 'inbound')->max('id') === $messageId);
        });
    }

    public function ingest(array $event): array
    {
        if (in_array($event['type'], ['reaction', 'pin', 'delete'], true)) {
            app(WhatsAppInteractionService::class)->ingest($event);

            return ['should_reply' => false];
        }
        if ($event['type'] === 'receipt') {
            $conversation = WhatsAppConversation::query()->where('phone', $this->normalizePhone($event['phone']))->first();
            if ($conversation) {
                $rank = ['sent' => 1, 'delivered' => 2, 'read' => 3];
                $message = $conversation->messages()->where('provider_id', $event['provider_id'])->where('direction', 'outbound')->first();
                if ($message) {
                    $below = array_keys(array_filter($rank, fn ($value) => $value < $rank[$event['status']]));
                    $changed = WhatsAppMessage::query()->whereKey($message->id)
                        ->whereIn('status', [...$below, 'pending', 'unknown', 'failed'])
                        ->update(['status' => $event['status']]);
                    if ($changed) {
                        app(WhatsAppInboxRealtime::class)->publish();
                    }
                } else {
                    $key = $this->receiptKey($event['phone'], $event['provider_id']);
                    $previous = Cache::get($key);
                    if (($rank[$event['status']] ?? 0) > ($rank[$previous] ?? 0)) {
                        Cache::put($key, $event['status'], 3600);
                    }
                }
            }

            return ['should_reply' => false];
        }

        // Profile and order names can belong to different people sharing one number.
        // Only an explicit admin action may set the internal contact label.
        $conversation = $this->open($event['phone']);

        return DB::transaction(function () use ($conversation, $event): array {
            $conversation = WhatsAppConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $existing = $conversation->messages()->where('provider_id', $event['provider_id'])->first();
            if ($existing) {
                // The message is recorded immediately; its original media arrives asynchronously.
                if (isset($event['media']) && $existing->direction === $event['direction']
                    && $existing->source === ($event['source'] ?? 'customer')
                    && (! $existing->media || ($existing->media['state'] ?? '') !== 'ready')) {
                    $existing->update(['media' => $event['media']]);
                    app(WhatsAppInboxRealtime::class)->publish();
                }

                return ['should_reply' => false, 'duplicate' => true];
            }
            $handoff = app(WhatsAppHandoffService::class);
            $handoff->expireLocked($conversation);
            $message = $conversation->messages()->create([
                'provider_id' => $event['provider_id'],
                'direction' => $event['direction'],
                'source' => $event['source'] ?? 'customer',
                'kind' => $event['kind'] ?? 'text',
                'media' => $event['media'] ?? null,
                'provider_key' => $event['provider_key'] ?? null,
                'quoted' => $event['quoted'] ?? null,
                'reply_to_id' => isset($event['quoted']['provider_id']) ? $conversation->messages()->where('provider_id', $event['quoted']['provider_id'])->value('id') : null,
                'is_forwarded' => $event['is_forwarded'] ?? false,
                'body' => $event['body'],
                'status' => $event['direction'] === 'inbound' ? 'received' : Cache::pull($this->receiptKey($event['phone'], $event['provider_id']), 'sent'),
                'sent_at' => isset($event['timestamp']) ? Carbon::createFromTimestamp($event['timestamp'], config('app.timezone')) : now(),
            ]);
            $this->updatePreview($conversation, $message);
            app(WhatsAppInteractionService::class)->applyPending($message);
            if ($event['direction'] === 'inbound') {
                $conversation->update(['is_closed' => false]);
                $handoff->incomingLocked($conversation, $message);
            } elseif (in_array($message->source, ['bot', 'device'], true)) {
                $handoff->repliedLocked($conversation, $message->source === 'device');
                if ($message->source === 'bot') {
                    $conversation->update(['resume_notice_pending' => false]);
                }
            }
            app(WhatsAppInboxRealtime::class)->publish();

            return [
                'should_reply' => $event['direction'] === 'inbound' && $conversation->assigned_user_id === null,
                'message_id' => $message->id, 'automation_version' => $conversation->automation_version,
                // Admin attention is an inbox marker, never a gate on chatbot replies.
                'reply_override' => null,
                'resume_notice' => $conversation->resume_notice_pending
                    ? 'Saya asisten otomatis Laundryaku. Saya kembali membantu percakapan ini.' : null,
            ];
        });
    }

    public function conversations(string $search, string $filter, User $user): Collection
    {
        $query = WhatsAppConversation::query()->with('assignee')->withCount([
            'messages as unread_count' => fn (Builder $q) => $q->where('direction', 'inbound')
                ->whereColumn('whatsapp_messages.id', '>', 'whatsapp_conversations.last_read_message_id'),
        ]);
        if ($search !== '') {
            $phoneSearch = preg_replace('/[\s()+.\-]/', '', $search);
            if (preg_match('/^0\d+$/', $phoneSearch)) {
                $phoneSearch = '62'.substr($phoneSearch, 1);
            }
            $query->where(function (Builder $q) use ($search, $phoneSearch): void {
                $q->where('custom_name', 'like', '%'.$search.'%');
                if ($phoneSearch !== '') {
                    $q->orWhere('phone', 'like', '%'.$phoneSearch.'%');
                }
            });
        }
        match ($filter) {
            'unread' => $query->whereHas('messages', fn (Builder $q) => $q->where('direction', 'inbound')
                ->whereColumn('whatsapp_messages.id', '>', 'whatsapp_conversations.last_read_message_id')),
            'mine' => $query->where(fn (Builder $q) => $q->where('assigned_user_id', $user->id)
                ->orWhere(fn (Builder $q) => $q->where('followup_user_id', $user->id)->where('needs_admin', true))),
            'needs_admin' => $query->where('needs_admin', true)->where('is_closed', false),
            'closed' => $query->where('is_closed', true),
            default => $query->where('is_closed', false),
        };

        return $query->orderByDesc('last_message_at')->orderByDesc('id')->limit(100)->get();
    }

    public function markRead(WhatsAppConversation $conversation, int $lastMessageId): void
    {
        $changed = WhatsAppConversation::query()->whereKey($conversation->id)->where('last_read_message_id', '<', $lastMessageId)
            ->update(['last_read_message_id' => $lastMessageId]);
        if ($changed) {
            app(WhatsAppInboxRealtime::class)->publish();
        }
    }

    public function claim(WhatsAppConversation $conversation, User $user): void
    {
        app(WhatsAppInteractionService::class)->authorize($user, 'whatsapp.reply');
        DB::transaction(function () use ($conversation, $user): void {
            $locked = WhatsAppConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            app(WhatsAppHandoffService::class)->expireLocked($locked);
            if ($locked->assigned_user_id && $locked->assigned_user_id !== $user->id) {
                throw ValidationException::withMessages(['conversation' => 'Percakapan sedang ditangani petugas lain.']);
            }
            if (! $locked->assigned_user_id && $locked->messages()->where('source', 'bot')->where('status', 'pending')
                ->where('created_at', '>', now()->subSeconds(30))->exists()) {
                throw ValidationException::withMessages(['conversation' => 'Balasan otomatis sedang dikirim. Coba ambil alih kembali beberapa saat lagi.']);
            }
            // Clicking take over again does not silently extend an existing lease.
            if ($locked->assigned_user_id === $user->id) {
                return;
            }
            $latest = $locked->messages()->latest('id')->first();
            $waiting = $latest?->direction === 'inbound';
            $locked->update(['assigned_user_id' => $user->id, 'is_closed' => false,
                'human_expires_at' => now()->addMinutes(WhatsAppHandoffService::IDLE_MINUTES),
                'human_hold_until' => null, 'waiting_since' => $waiting ? now() : null,
                'waiting_message_id' => $waiting ? $latest->id : null,
                'waiting_reminded_at' => null, 'human_warned_at' => null,
                'automation_pending_message_id' => null, 'resume_notice_pending' => false,
                'automation_version' => $locked->automation_version + 1,
                'followup_user_id' => $locked->needs_admin ? $user->id : $locked->followup_user_id]);
        });
        app(WhatsAppInboxRealtime::class)->publish();
    }

    public function extend(WhatsAppConversation $conversation, User $user, int $minutes): void
    {
        app(WhatsAppInteractionService::class)->authorize($user, 'whatsapp.reply');
        if (! in_array($minutes, [8, 30], true)) {
            throw ValidationException::withMessages(['conversation' => 'Pilih perpanjangan 8 atau 30 menit.']);
        }
        // Persist expiry before raising validation, so an expired draft cannot revive the lease.
        $this->shouldReply($conversation->phone);
        DB::transaction(function () use ($conversation, $user, $minutes): void {
            $locked = WhatsAppConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if (! $locked->assigned_user_id || ($locked->assigned_user_id !== $user->id && ! $user->isOwner())) {
                throw ValidationException::withMessages(['conversation' => 'Penanganan telah berakhir atau sedang ditangani petugas lain. Ambil alih kembali bila diperlukan.']);
            }
            $deadline = app(WhatsAppHandoffService::class)->deadline($locked);
            if ($deadline && $deadline->lte(now())) {
                throw ValidationException::withMessages(['conversation' => 'Waktu penanganan habis. Ambil alih kembali untuk melanjutkan.']);
            }
            $until = $minutes === 8 ? ($deadline ?? now())->addMinutes(8) : now()->addMinutes(30);
            $locked->update(['human_hold_until' => $until,
                'human_expires_at' => $until, 'human_warned_at' => null,
                'needs_admin' => $minutes === 30 || $locked->needs_admin,
                'followup_user_id' => $minutes === 30 ? $locked->assigned_user_id : $locked->followup_user_id]);
        });
        app(WhatsAppInboxRealtime::class)->publish();
    }

    public function release(WhatsAppConversation $conversation, User $user, bool $close = false): void
    {
        app(WhatsAppInteractionService::class)->authorize($user, 'whatsapp.reply');
        DB::transaction(function () use ($conversation, $user, $close): void {
            $locked = WhatsAppConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if (! $user->isOwner() && $locked->assigned_user_id !== $user->id
                && ! ($close && $locked->needs_admin && $locked->followup_user_id === $user->id)) {
                throw ValidationException::withMessages(['conversation' => 'Hanya petugas yang menangani chat atau owner yang dapat melakukan tindakan ini.']);
            }
            $locked->update(['assigned_user_id' => null, 'is_closed' => $close,
                'human_expires_at' => null, 'human_hold_until' => null, 'human_warned_at' => null,
                'waiting_since' => null, 'waiting_message_id' => null, 'waiting_reminded_at' => null,
                'automation_pending_message_id' => null, 'resume_notice_pending' => false,
                'automation_version' => $locked->automation_version + 1,
                'needs_admin' => false,
                'followup_user_id' => null]);
        });
        app(WhatsAppInboxRealtime::class)->publish();
    }

    public function send(WhatsAppConversation $conversation, User $user, string $body, string $clientId, ?array $media = null, ?int $replyToId = null, bool $forwarded = false): WhatsAppMessage
    {
        app(WhatsAppInteractionService::class)->authorize($user, 'whatsapp.reply');
        if ($media) {
            app(WhatsAppInteractionService::class)->authorize($user, 'whatsapp.media');
        }
        if ($forwarded) {
            app(WhatsAppInteractionService::class)->authorize($user, 'whatsapp.forward');
        }
        $body = trim($body);
        if (($body === '' && $media === null) || mb_strlen($body) > 4000 || ! Str::isUuid($clientId)) {
            throw ValidationException::withMessages(['body' => 'Pesan harus berisi 1–4.000 karakter.']);
        }
        $this->shouldReply($conversation->phone);
        $message = DB::transaction(function () use ($conversation, $user, $body, $clientId, $media, $replyToId, $forwarded): WhatsAppMessage {
            $locked = WhatsAppConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $deadline = app(WhatsAppHandoffService::class)->deadline($locked);
            if ($locked->assigned_user_id !== $user->id || ($deadline && $deadline->lte(now()))) {
                throw ValidationException::withMessages(['body' => 'Ambil alih percakapan sebelum membalas pelanggan. Draf Anda tetap tersimpan.']);
            }
            $existing = WhatsAppMessage::query()->where('client_id', $clientId)->first();
            if ($existing) {
                abort_unless($existing->conversation_id === $locked->id && $existing->author_id === $user->id, 403);

                return $existing;
            }

            $reply = $replyToId ? $locked->messages()->findOrFail($replyToId) : null;
            if ($reply) {
                app(WhatsAppInteractionService::class)->available($reply);
            }

            return $locked->messages()->create([
                'client_id' => $clientId, 'direction' => 'outbound', 'source' => 'staff',
                'body' => $body, 'status' => 'pending', 'author_id' => $user->id,
                'author_role' => $user->role, 'author_name' => $user->name, 'sent_at' => now(),
                'kind' => $media['kind'] ?? 'text', 'media' => $media,
                'reply_to_id' => $reply?->id, 'quoted' => $reply?->quoteSnapshot(), 'is_forwarded' => $forwarded,
            ]);
        });
        if (! $message->wasRecentlyCreated) {
            return $message;
        }

        return $this->dispatch($conversation, $message);
    }

    public function retry(WhatsAppMessage $message, User $user): WhatsAppMessage
    {
        app(WhatsAppInteractionService::class)->authorize($user, 'whatsapp.reply');
        if ($message->media) {
            app(WhatsAppInteractionService::class)->authorize($user, 'whatsapp.media');
        }
        abort_if($message->deleted_at, 410);
        $this->shouldReply($message->conversation->phone);
        $message->load('conversation');
        if ($message->author_id !== $user->id || $message->conversation->assigned_user_id !== $user->id) {
            abort(403);
        }
        if (! WhatsAppMessage::query()->whereKey($message->id)->where('status', 'failed')->update(['status' => 'pending'])) {
            return $message->fresh();
        }

        return $this->dispatch($message->conversation, $message->fresh());
    }

    private function dispatch(WhatsAppConversation $conversation, WhatsAppMessage $message): WhatsAppMessage
    {
        $token = (string) config('laundryaku.whatsapp_outbound.token');
        if ($token === '') {
            $message->update(['status' => 'failed']);
            $this->updatePreview($conversation, $message);
            app(WhatsAppInboxRealtime::class)->publish();

            return $message;
        }
        try {
            $request = Http::connectTimeout(2)->timeout($message->media ? 150 : 10)->withToken($token);
            if ($message->media) {
                $media = $message->media;
                $path = app(WhatsAppMediaService::class)->localPath($message);
                if (! $path) {
                    throw new \RuntimeException('Lampiran tidak tersedia.');
                }
                $metadata = ['number' => $conversation->phone, 'caption' => $message->body,
                    'client_id' => $message->client_id, 'media' => Arr::except($media, ['path']),
                    'quoted' => $message->quoted, 'is_forwarded' => $message->is_forwarded];
                $response = $request->withHeaders(['X-Media-Data' => base64_encode(json_encode($metadata))])
                    ->withBody(fopen($path, 'rb'), $media['mime'])
                    ->post(app(WhatsAppMediaService::class)->gatewayUrl('/send-media'));
            } else {
                $response = $request->post(config('laundryaku.whatsapp_outbound.url'), [
                    'number' => $conversation->phone, 'text' => $message->body, 'client_id' => $message->client_id,
                    'inbox_message_id' => $message->id,
                    'quoted' => $message->quoted, 'is_forwarded' => $message->is_forwarded,
                ]);
            }
            DB::transaction(function () use ($message, $response, $conversation): void {
                $locked = WhatsAppMessage::query()->lockForUpdate()->findOrFail($message->id);
                $providerId = $response->successful() ? $response->json('message_id') : null;
                $status = $response->successful() ? ($providerId ? Cache::pull($this->receiptKey($conversation->phone, $providerId), 'sent') : 'sent')
                    : ($response->serverError() && $response->status() !== 503 ? 'unknown' : 'failed');
                if (in_array($locked->status, ['delivered', 'read'], true)) {
                    $status = $locked->status;
                }
                $locked->update(['status' => $status, 'provider_id' => $providerId,
                    'provider_key' => $response->successful() ? $response->json('key') : null]);
            });
            $message->refresh();
        } catch (ConnectionException) {
            $message->update(['status' => 'unknown']);
        } catch (\Throwable $exception) {
            report($exception);
            $message->update(['status' => 'unknown']);
        }
        $this->updatePreview($conversation, $message);
        if (in_array($message->status, ['sent', 'delivered', 'read'], true) && $message->source === 'staff') {
            DB::transaction(function () use ($conversation, $message): void {
                $locked = WhatsAppConversation::query()->lockForUpdate()->findOrFail($conversation->id);
                if ($locked->assigned_user_id === $message->author_id) {
                    app(WhatsAppHandoffService::class)->repliedLocked($locked, true, $message);
                }
            });
        }
        app(WhatsAppInboxRealtime::class)->publish();

        app(WhatsAppInteractionService::class)->applyPending($message);

        return $message;
    }

    public function sendBotReply(string $phone, int $messageId, int $version, string $body): array
    {
        return DB::transaction(function () use ($phone, $messageId, $version, $body): array {
            $locked = WhatsAppConversation::query()->where('phone', $this->normalizePhone($phone))->lockForUpdate()->firstOrFail();
            app(WhatsAppHandoffService::class)->expireLocked($locked);
            if ($locked->assigned_user_id || $locked->automation_version !== $version
                || (int) $locked->messages()->where('direction', 'inbound')->max('id') !== $messageId) {
                return ['handled' => true, 'sent' => false, 'suppressed' => true];
            }
            $clientId = (string) Uuid::uuid5(Uuid::NAMESPACE_URL,
                'laundryaku-bot/'.$locked->id.'/'.$messageId.'/'.$version);
            $existing = $locked->messages()->where('client_id', $clientId)->first();
            if ($existing) {
                return ['handled' => true, 'sent' => in_array($existing->status, ['sent', 'delivered', 'read'], true),
                    'message_id' => $existing->id];
            }
            $message = $locked->messages()->create(['client_id' => $clientId, 'direction' => 'outbound', 'source' => 'bot',
                'body' => $body, 'status' => 'pending', 'sent_at' => now()]);
            // Keep the row locked through dispatch: takeover and text delivery cannot pass each other.
            $message = $this->dispatch($locked, $message);
            $sent = in_array($message->status, ['sent', 'delivered', 'read'], true);
            if ($sent) {
                app(WhatsAppHandoffService::class)->repliedLocked($locked, false, $message);
                $locked->update(['resume_notice_pending' => false]);
            } else {
                $locked->update(['needs_admin' => true]);
            }

            return ['handled' => true, 'sent' => $sent, 'message_id' => $message->id];
        });
    }

    public function deliverPendingAutomation(): int
    {
        $sent = 0;
        $handoff = app(WhatsAppHandoffService::class);
        $conversations = WhatsAppConversation::query()->whereNull('assigned_user_id')
            ->whereNotNull('automation_pending_message_id')->limit(20)->get();
        foreach ($conversations as $conversation) {
            $incoming = $conversation->messages()->find($conversation->automation_pending_message_id);
            if (! $incoming) {
                $conversation->update(['automation_pending_message_id' => null]);

                continue;
            }
            $answer = $handoff->automationFallbackReply();
            $needsAdminReply = true;
            if ($incoming->kind === 'text') {
                try {
                    $payload = app(LaundryChatbotService::class)->getReply(mb_substr($incoming->body, 0, 2000), [
                        'sender' => $conversation->phone.'@s.whatsapp.net', 'channel' => 'whatsapp',
                    ]);
                    $answer = trim((string) ($payload['answer'] ?? '')) ?: $answer;
                    $needsAdminReply = ! ($payload['is_confident'] ?? true) || trim((string) ($payload['answer'] ?? '')) === '';
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
            DB::transaction(function () use ($conversation, $incoming, $answer, $needsAdminReply, $handoff, &$sent): void {
                $locked = WhatsAppConversation::query()->lockForUpdate()->findOrFail($conversation->id);
                if ($locked->assigned_user_id || $locked->automation_version !== $conversation->automation_version
                    || (int) $locked->automation_pending_message_id !== $incoming->id
                    || (int) $locked->messages()->where('direction', 'inbound')->max('id') !== $incoming->id) {
                    return;
                }
                $body = 'Saya asisten otomatis Laundryaku. Saya kembali membantu percakapan ini.'."\n\n".$answer;
                $message = $locked->messages()->create([
                    'client_id' => (string) Str::uuid(), 'direction' => 'outbound', 'source' => 'bot',
                    'body' => mb_substr($body, 0, 4000), 'status' => 'pending', 'sent_at' => now(),
                ]);
                // Consume once before dispatch; ambiguous failures must never be resent automatically.
                $locked->update(['automation_pending_message_id' => null,
                    'needs_admin' => $locked->needs_admin || $needsAdminReply]);
                $message = $this->dispatch($locked, $message);
                if (in_array($message->status, ['sent', 'delivered', 'read'], true)) {
                    $handoff->repliedLocked($locked, false);
                    $locked->update(['resume_notice_pending' => false]);
                    $sent++;
                } else {
                    $locked->update(['needs_admin' => true]);
                }
            });
        }

        return $sent;
    }

    private function updatePreview(WhatsAppConversation $conversation, WhatsAppMessage $message): void
    {
        WhatsAppConversation::query()->whereKey($conversation->id)
            ->where(fn (Builder $q) => $q->whereNull('last_message_at')->orWhere('last_message_at', '<=', $message->sent_at))
            ->update(['last_message_preview' => Str::limit($message->deleted_at ? 'Pesan dihapus' : ($message->body ?: match ($message->kind) {
                'image' => 'Foto', 'video' => 'Video', 'audio' => ($message->media['voice'] ?? false) ? 'Pesan suara' : 'Audio',
                'document' => 'Dokumen: '.($message->media['name'] ?? 'Lampiran'), default => 'Lampiran',
            }), 120), 'last_message_at' => $message->sent_at]);
    }

    private function receiptKey(string $phone, string $providerId): string
    {
        return 'whatsapp-inbox.receipt.'.hash('sha256', $this->normalizePhone($phone).':'.$providerId);
    }

    public function connection(bool $includeQr = false): array
    {
        $token = (string) config('laundryaku.whatsapp_outbound.token');
        $offline = ['state' => 'unavailable', 'phone' => null, 'qr' => null];
        if ($token === '') {
            return [...$offline, 'state' => 'configuration_error'];
        }
        $url = preg_replace('~/send-message/?$~', '/inbox/status', config('laundryaku.whatsapp_outbound.url'));
        try {
            $response = Http::connectTimeout(0.4)->timeout(0.8)->withToken($token)->get($url);
            $data = $response->successful() ? $response->json() : match ($response->status()) {
                404 => ['state' => 'needs_restart'],
                401, 403 => ['state' => 'configuration_error'],
                default => $offline,
            };

            $supportsMedia = (int) ($data['media_protocol'] ?? 0) >= 1;
            $supportsInteractions = (int) ($data['interaction_protocol'] ?? 0) >= 1;
            if (($data['state'] ?? '') === 'connected' && (! $supportsMedia || ! $supportsInteractions)) {
                // A live socket may still be running code from before the media update.
                // The local launcher refreshes only outdated processes from this project.
                if (app(WhatsAppRuntimeService::class)->ensureRunning()) {
                    $data['state'] = 'starting';
                }
            }

            return ['state' => $data['state'] ?? 'offline', 'phone' => $data['phone'] ?? null,
                'qr' => $includeQr ? ($data['qr'] ?? null) : null, 'media_supported' => $supportsMedia,
                'pairing_code' => $includeQr ? ($data['pairing_code'] ?? null) : null,
                'pairing_phone' => $includeQr ? ($data['pairing_phone'] ?? null) : null,
                'pairing_expires_at' => $includeQr ? ($data['pairing_expires_at'] ?? null) : null,
                'pairing_supported' => (int) ($data['pairing_protocol'] ?? 0) >= 1,
                'interaction_supported' => $supportsInteractions];
        } catch (\Throwable) {
            return app(WhatsAppRuntimeService::class)->ensureRunning() ? [...$offline, 'state' => 'starting'] : $offline;
        }
    }
}
