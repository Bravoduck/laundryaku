<?php

namespace App\Models;

use App\Services\KnowledgeBaseSyncService;
use App\Support\KnowledgeBaseNominal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class KnowledgeBase extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (KnowledgeBase $row): void {
            if (KnowledgeBaseNominal::usesDatabase($row->response_key)) {
                // Never persist a second price list, including a hidden form value.
                $row->answer = KnowledgeBaseNominal::routingText($row->response_key);
            }
        });

        static::saved(function (): void {
            app(KnowledgeBaseSyncService::class)->markDirty();
            DB::afterCommit(fn () => app(KnowledgeBaseSyncService::class)->markDirty());
        });

        static::deleted(function (): void {
            app(KnowledgeBaseSyncService::class)->markDirty();
            DB::afterCommit(fn () => app(KnowledgeBaseSyncService::class)->markDirty());
        });
    }

    protected $fillable = [
        'question',
        'answer',
        'keywords',
        'category',
        'is_active',
        'is_public',
        'needs_review',
        'aliases',
        'canonical_key',
        'response_key',
    ];

    protected $casts = [
        'keywords' => 'array',
        'is_active' => 'boolean',
        'is_public' => 'boolean',
        'needs_review' => 'boolean',
        'aliases' => 'array',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCustomerVisible(Builder $query): Builder
    {
        return $query->active()->where('is_public', true)->where('needs_review', false);
    }
}
