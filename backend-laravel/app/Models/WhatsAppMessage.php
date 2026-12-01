<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $guarded = ['id'];

    protected $casts = [
        'sent_at' => 'datetime', 'media' => 'array', 'provider_key' => 'array',
        'quoted' => 'array', 'reactions' => 'array', 'is_forwarded' => 'boolean',
        'pinned_until' => 'datetime', 'deleted_at' => 'datetime',
    ];

    public function getSummaryAttribute(): string
    {
        return $this->deleted_at ? 'Pesan dihapus' : ($this->body ?: match ($this->kind) {
            'image' => 'Foto', 'video' => 'Video', 'audio' => 'Pesan suara',
            'document' => $this->media['name'] ?? 'Dokumen', 'sticker' => 'Stiker', default => 'Pesan',
        });
    }

    public function quoteSnapshot(): array
    {
        return ['id' => $this->id, 'provider_id' => $this->provider_id, 'key' => $this->provider_key,
            'body' => mb_substr($this->summary, 0, 1000), 'kind' => $this->kind,
            'direction' => $this->direction, 'name' => $this->direction === 'inbound'
                ? $this->conversation->display_name : ($this->author?->name ?: 'WhatsApp outlet')];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsAppConversation::class, 'conversation_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function getSenderLabelAttribute(): string
    {
        return match ($this->source) {
            'bot' => 'Chatbot', 'system' => 'Notifikasi order', 'device' => 'Perangkat outlet',
            default => ($this->author_role ?? $this->author?->role) === User::ROLE_OWNER ? 'Owner' : 'Staff',
        };
    }

    public function visibleDeletedContent(?User $viewer): bool
    {
        return $this->deleted_at && $this->deleted_by_role === User::ROLE_STAFF && ($viewer?->isOwner() ?? false);
    }

    public function replyTarget(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }
}
