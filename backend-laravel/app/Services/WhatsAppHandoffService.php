<?php

namespace App\Services;

use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WhatsAppHandoffService
{
    public const IDLE_MINUTES = 8;

    public const REMINDER_MINUTES = 4;

    public const WARNING_MINUTES = 2;

    public function deadline(WhatsAppConversation $conversation): ?Carbon
    {
        if (! $conversation->assigned_user_id) {
            return null;
        }
        $deadline = $conversation->human_expires_at?->copy();
        if ($conversation->waiting_since) {
            $waitingDeadline = $conversation->waiting_since->copy()->addMinutes(self::IDLE_MINUTES);
            if (! $deadline || $waitingDeadline->lt($deadline)) {
                $deadline = $waitingDeadline;
            }
        }
        if ($conversation->human_hold_until && (! $deadline || $conversation->human_hold_until->gt($deadline))) {
            $deadline = $conversation->human_hold_until->copy();
        }

        return $deadline;
    }

    // Call under the conversation row lock before accepting new activity.
    public function expireLocked(WhatsAppConversation $conversation): bool
    {
        $deadline = $this->deadline($conversation);
        if (! $deadline || $deadline->isFuture()) {
            return false;
        }
        // Do not transfer a conversation while an outbound request is still in flight.
        if ($conversation->messages()->where('direction', 'outbound')->where('status', 'pending')
            ->where(fn ($query) => $query->where('created_at', '>', now()->subSeconds(30))
                ->orWhere(fn ($media) => $media->whereNotNull('media')->where('created_at', '>', now()->subSeconds(180))))->exists()) {
            return false;
        }
        $previousUserId = $conversation->assigned_user_id;
        $conversation->update([
            'followup_user_id' => null,
            'needs_admin' => false,
            'assigned_user_id' => null, 'human_expires_at' => null, 'human_hold_until' => null,
            'human_warned_at' => null, 'automation_version' => $conversation->automation_version + 1,
            'automation_pending_message_id' => $conversation->waiting_message_id,
            'resume_notice_pending' => true,
        ]);
        app(WhatsAppInboxRealtime::class)->publish();
        DB::afterCommit(fn () => Log::info('WhatsApp human takeover expired', [
            'conversation_id' => $conversation->id, 'previous_user_id' => $previousUserId,
            'needs_admin' => $conversation->needs_admin, 'automation_version' => $conversation->automation_version,
        ]));

        return true;
    }

    public function incomingLocked(WhatsAppConversation $conversation, WhatsAppMessage $message): void
    {
        $changes = ['automation_pending_message_id' => null];
        if ($this->requiresHuman($message->body) || ! in_array($message->kind, ['text', 'sticker'], true)) {
            $changes['needs_admin'] = true;
            if ($conversation->assigned_user_id) {
                $changes['followup_user_id'] = $conversation->assigned_user_id;
            }
        }
        if ($conversation->assigned_user_id) {
            $changes += ['human_expires_at' => now()->addMinutes(self::IDLE_MINUTES), 'human_warned_at' => null,
                'waiting_message_id' => $message->id];
            if (! $conversation->waiting_since) {
                $changes['waiting_since'] = now();
                $changes['waiting_reminded_at'] = null;
            }
        }
        $conversation->update($changes);
    }

    public function repliedLocked(WhatsAppConversation $conversation, bool $human = true, ?WhatsAppMessage $reply = null): void
    {
        $changes = [];
        // A customer message received while the previous reply was sending still needs an answer.
        if (! $reply || ! $conversation->waiting_message_id || $conversation->waiting_message_id < $reply->id) {
            $changes = ['waiting_since' => null, 'waiting_message_id' => null, 'waiting_reminded_at' => null,
                'automation_pending_message_id' => null];
        }
        if ($human && $conversation->assigned_user_id) {
            $changes += ['human_expires_at' => now()->addMinutes(self::IDLE_MINUTES), 'human_warned_at' => null];
        }
        if ($changes) {
            $conversation->update($changes);
        }
    }

    public function state(WhatsAppConversation $conversation): array
    {
        $deadline = $this->deadline($conversation);

        return [
            'deadline' => $deadline?->timestamp,
            'server_now' => now()->timestamp,
            'warning' => $deadline && $deadline->lte(now()->addMinutes(self::WARNING_MINUTES)),
            'waiting' => $conversation->assigned_user_id && $conversation->waiting_since
                && $conversation->waiting_since->lte(now()->subMinutes(self::REMINDER_MINUTES)),
            'special' => $conversation->human_hold_until?->isFuture() && $conversation->needs_admin,
        ];
    }

    public function maintain(): int
    {
        if (! config('laundryaku.whatsapp_inbox.enabled')) {
            return 0;
        }
        $released = 0;
        WhatsAppConversation::query()->whereNotNull('assigned_user_id')->select('id')->chunkById(100, function ($rows) use (&$released): void {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row, &$released): void {
                    $conversation = WhatsAppConversation::query()->lockForUpdate()->find($row->id);
                    if (! $conversation?->assigned_user_id) {
                        return;
                    }
                    if ($this->expireLocked($conversation)) {
                        $released++;

                        return;
                    }
                    $state = $this->state($conversation);
                    $changes = [];
                    if ($state['warning'] && ! $conversation->human_warned_at) {
                        $changes['human_warned_at'] = now();
                    }
                    if ($state['waiting'] && ! $conversation->waiting_reminded_at) {
                        $changes['waiting_reminded_at'] = now();
                    }
                    if ($changes) {
                        $conversation->update($changes);
                        app(WhatsAppInboxRealtime::class)->publish();
                    }
                });
            }
        });

        return $released;
    }

    public function requiresHuman(string $body): bool
    {
        return (bool) preg_match('/\b(komplain|keluhan|complaint|refund|rusak|hilang|tertukar|luntur|sobek|ganti rugi|pengembalian dana|bukti (transfer|pembayaran)|sudah (transfer|bayar)|(?:cek|konfirmasi|verifikasi)\s+pembayaran|(?:hubungi|bicara|berbicara|ketemu|minta|panggil|ingin|mau|butuh)\s+(?:dengan\s+)?(?:admin|petugas|manusia|kasir))\b|^\s*(admin|petugas|kasir|manusia)[!.?\s]*$/iu', $body);
    }

    public function automationFallbackReply(): string
    {
        return 'Pesan Anda belum dapat saya proses. Silakan kirim pesan teks atau hubungi admin untuk bantuan.';
    }
}
