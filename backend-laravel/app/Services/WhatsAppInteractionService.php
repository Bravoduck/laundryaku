<?php

namespace App\Services;

use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WhatsAppInteractionService
{
    public function authorize(User $user, string $permission = 'whatsapp.view'): void
    {
        abort_unless(config('laundryaku.whatsapp_inbox.enabled') && $user->hasStaffPermission($permission), 403);
    }

    public function available(WhatsAppMessage $message): void
    {
        if ($message->deleted_at || ! $message->provider_id || in_array($message->status, ['pending', 'failed', 'unknown'], true)) {
            throw ValidationException::withMessages(['messageAction' => 'Pesan ini tidak tersedia untuk tindakan tersebut.']);
        }
    }

    public function presence(WhatsAppConversation $conversation): array
    {
        try {
            $response = Http::withToken(config('laundryaku.whatsapp_outbound.token'))->connectTimeout(.4)->timeout(.8)
                ->get(app(WhatsAppMediaService::class)->gatewayUrl('/inbox/presence'), ['phone' => $conversation->phone]);
            $state = $response->successful() ? $response->json('state') : 'unknown';
        } catch (\Throwable) {
            $state = 'unknown';
        }

        return ['id' => $conversation->id, 'state' => in_array($state, ['online', 'offline', 'typing', 'recording'], true) ? $state : 'unknown'];
    }

    public function react(WhatsAppMessage $message, User $user, string $emoji): void
    {
        $this->authorize($user, 'whatsapp.interact');
        $this->available($message);
        if (mb_strlen($emoji) > 16 || ($emoji !== '' && ! preg_match('/\p{So}|\x{20E3}/u', $emoji))) {
            throw ValidationException::withMessages(['messageAction' => 'Pilih satu emoji untuk reaksi.']);
        }
        $this->gateway($message->conversation, 'react', ['message' => $message->quoteSnapshot(), 'emoji' => $emoji]);
        $this->ingest(['type' => 'reaction', 'phone' => $message->conversation->phone, 'provider_id' => $message->provider_id,
            'actor' => 'outlet', 'emoji' => $emoji, 'reaction_at' => (int) floor(microtime(true) * 1000)]);
    }

    public function pin(WhatsAppMessage $message, User $user): void
    {
        $this->authorize($user, 'whatsapp.interact');
        $this->available($message);
        $pin = ! $message->pinned_until?->isFuture();
        if ($pin && $message->conversation->messages()->whereNull('deleted_at')->where('pinned_until', '>', now())->count() >= 3) {
            throw ValidationException::withMessages(['messageAction' => 'Maksimal 3 pesan disematkan. Lepas salah satu sematan terlebih dahulu.']);
        }
        $this->gateway($message->conversation, $pin ? 'pin' : 'unpin', ['message' => $message->quoteSnapshot()]);
        $message->update(['pinned_until' => $pin ? now()->addDays(7) : null]);
        app(WhatsAppInboxRealtime::class)->publish();
    }

    public function delete(WhatsAppMessage $message, User $user, bool $everyone = false): void
    {
        $this->authorize($user, 'whatsapp.delete');
        abort_if($everyone && ! $user->isOwner(), 403);
        if ($message->deleted_at) {
            return;
        }
        if ($everyone) {
            $this->available($message);
            abort_unless($message->direction === 'outbound', 422);
            $this->gateway($message->conversation, 'delete', ['message' => $message->quoteSnapshot()]);
        }
        $message->update(['deleted_at' => now(), 'deleted_by' => $user->id, 'deleted_by_role' => $user->role,
            'deleted_by_name' => $user->name, 'deletion_scope' => $everyone ? 'everyone' : 'panel', 'pinned_until' => null, 'reactions' => null]);
        $latest = $message->conversation->messages()->latest('id')->first();
        if ($latest?->id === $message->id) {
            $message->conversation->update(['last_message_preview' => 'Pesan dihapus']);
        }
        app(WhatsAppInboxRealtime::class)->publish();
    }

    public function gateway(WhatsAppConversation $conversation, string $action, array $data = []): void
    {
        try {
            $response = Http::withToken(config('laundryaku.whatsapp_outbound.token'))->connectTimeout(2)->timeout(10)
                ->post(app(WhatsAppMediaService::class)->gatewayUrl('/inbox/message-action'),
                    ['phone' => $conversation->phone, 'action' => $action, 'client_id' => (string) Str::uuid(), ...$data]);
            if ($response->successful()) {
                return;
            }
        } catch (\Throwable) {
            // Do not claim success when WhatsApp has not acknowledged the action.
        }
        throw ValidationException::withMessages(['messageAction' => 'Tindakan belum terkonfirmasi. Periksa koneksi WhatsApp lalu coba kembali.']);
    }

    public function ingest(array $event): void
    {
        $phone = app(WhatsAppInboxService::class)->normalizePhone($event['phone']);
        $conversation = WhatsAppConversation::query()->where('phone', $phone)->first();
        $message = $conversation?->messages()->where('provider_id', $event['provider_id'])->first();
        if (! $message) {
            // Own-event notifications can precede the HTTP send response.
            $key = $this->pendingKey($phone, $event['provider_id']);
            $events = Cache::get($key, []);
            $slot = $event['type'].'.'.($event['actor'] ?? '');
            if (($events[$slot]['reaction_at'] ?? 0) <= ($event['reaction_at'] ?? PHP_INT_MAX)) {
                $events[$slot] = $event;
                Cache::put($key, $events, 3600);
            }

            return;
        }
        DB::transaction(function () use ($message, $event): void {
            $locked = WhatsAppMessage::query()->lockForUpdate()->findOrFail($message->id);
            if ($event['type'] === 'delete') {
                $locked->update(['deleted_at' => $locked->deleted_at ?: now(), 'pinned_until' => null, 'reactions' => null]);
                if ($locked->conversation->messages()->max('id') === $locked->id) {
                    $locked->conversation->update(['last_message_preview' => 'Pesan dihapus']);
                }
            } elseif (! $locked->deleted_at && $event['type'] === 'reaction') {
                $reactions = $locked->reactions ?? [];
                $actor = $event['actor'];
                if (($reactions[$actor]['at'] ?? 0) <= $event['reaction_at']) {
                    $reactions[$actor] = ['emoji' => $event['emoji'], 'at' => $event['reaction_at']];
                    $locked->update(['reactions' => $reactions]);
                }
            } elseif (! $locked->deleted_at && $event['type'] === 'pin') {
                $locked->update(['pinned_until' => $event['pinned'] ? now()->addDays(7) : null]);
            }
        });
        app(WhatsAppInboxRealtime::class)->publish();
    }

    public function applyPending(WhatsAppMessage $message): void
    {
        if ($message->provider_id) {
            foreach (Cache::pull($this->pendingKey($message->conversation->phone, $message->provider_id), []) as $event) {
                $this->ingest($event);
            }
        }
    }

    private function pendingKey(string $phone, string $providerId): string
    {
        return 'wa.interactions.'.hash('sha256', $phone.':'.$providerId);
    }
}
