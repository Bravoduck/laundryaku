<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppConversation extends Model
{
    protected $table = 'whatsapp_conversations';

    protected $guarded = ['id'];

    protected $casts = [
        'is_closed' => 'boolean', 'last_message_at' => 'datetime', 'needs_admin' => 'boolean',
        'human_expires_at' => 'datetime', 'human_hold_until' => 'datetime', 'waiting_since' => 'datetime',
        'waiting_reminded_at' => 'datetime', 'human_warned_at' => 'datetime',
        'resume_notice_pending' => 'boolean', 'automation_version' => 'integer',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'conversation_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->custom_name ?: '+'.$this->phone;
    }
}
