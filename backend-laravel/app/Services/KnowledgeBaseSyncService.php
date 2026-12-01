<?php

namespace App\Services;

use App\Models\KnowledgeBase;
use App\Support\KnowledgeBaseNominal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class KnowledgeBaseSyncService
{
    protected const LAST_SYNC_CACHE_KEY = 'laundryaku.knowledge_base.last_sync_status';

    public function markDirty(): void
    {
        Cache::forget('dashboard.chatbot_readiness');
        Cache::forget('laundryaku.knowledge_base.sync_attempt');
        Cache::forever('laundryaku.knowledge_base.revision', (string) Str::uuid());
    }

    public function syncIfNeeded(): ?array
    {
        $status = $this->getLastSyncStatus();
        if (! ($status['needs_sync'] ?? true)) {
            return null;
        }
        // Avoid repeated failed rebuilds when the inference service is offline.
        if (! Cache::add('laundryaku.knowledge_base.sync_attempt', true, 10)) {
            return null;
        }
        $lock = Cache::lock('laundryaku.knowledge_base.sync_lock', 60);
        if (! $lock->get()) {
            return null;
        }
        try {
            return $this->syncActiveKnowledgeBase();
        } finally {
            $lock->release();
        }
    }

    public function buildActiveSnapshot(): array
    {
        return KnowledgeBase::query()
            ->customerVisible()
            ->select('id', 'question', 'answer', 'category', 'keywords', 'aliases', 'canonical_key', 'response_key', 'is_active', 'is_public')
            ->orderBy('category')
            ->orderBy('question')
            ->get()
            ->map(fn (KnowledgeBase $row): array => [
                'id' => $row->id,
                'question' => (string) $row->question,
                'answer' => KnowledgeBaseNominal::usesDatabase($row->response_key)
                    ? KnowledgeBaseNominal::routingText($row->response_key)
                    : (string) $row->answer,
                'category' => $row->category,
                'keywords' => is_array($row->keywords) ? array_values($row->keywords) : [],
                'is_active' => (bool) $row->is_active,
                'is_public' => (bool) $row->is_public,
                'aliases' => $row->aliases ?? [],
                'canonical_key' => $row->canonical_key,
                'response_key' => $row->response_key,
            ])
            ->values()
            ->all();
    }

    public function syncActiveKnowledgeBase(): array
    {
        $revision = Cache::get('laundryaku.knowledge_base.revision', 'initial');
        $url = (string) config('laundryaku.fastapi_sync_url', '');
        $timeout = (float) config('laundryaku.fastapi_sync_timeout_seconds', 5);
        $payload = [
            'data' => $this->buildActiveSnapshot(),
        ];

        if ($url === '') {
            return $this->recordSyncStatus([
                'success' => false,
                'count' => count($payload['data']),
                'message' => 'FastAPI sync URL belum dikonfigurasi.',
                'url' => $url,
            ]);
        }

        try {
            $response = Http::withToken((string) config('laundryaku.fastapi_token'))
                ->connectTimeout(1)
                ->timeout($timeout)
                ->acceptJson()
                ->post($url, $payload);

            if ($response->successful()) {
                $body = $response->json() ?? [];

                Log::debug('Knowledge base berhasil disinkronkan ke FastAPI.', [
                    'count' => count($payload['data']),
                    'url' => $url,
                    'remote_count' => $body['data_count'] ?? null,
                ]);

                return $this->recordSyncStatus([
                    'success' => true,
                    'revision' => $revision,
                    'count' => count($payload['data']),
                    'remote_count' => $body['data_count'] ?? null,
                    'remote' => $body,
                    'status_code' => $response->status(),
                    'url' => $url,
                    'message' => 'Knowledge base berhasil disinkronkan ke FastAPI.',
                ]);
            }

            Log::warning('Sinkronisasi knowledge base ke FastAPI gagal.', [
                'url' => $url,
                'status' => $response->status(),
                'body' => Str::limit($response->body(), 500),
                'count' => count($payload['data']),
            ]);

            return $this->recordSyncStatus([
                'success' => false,
                'count' => count($payload['data']),
                'status_code' => $response->status(),
                'url' => $url,
                'remote_body' => Str::limit($response->body(), 500),
                'message' => 'FastAPI merespons status '.$response->status().'.',
            ]);
        } catch (Throwable $exception) {
            Log::warning('Sinkronisasi knowledge base ke FastAPI melempar exception.', [
                'url' => $url,
                'count' => count($payload['data']),
                'error' => $exception->getMessage(),
            ]);

            return $this->recordSyncStatus([
                'success' => false,
                'count' => count($payload['data']),
                'url' => $url,
                'error' => $exception->getMessage(),
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function getLastSyncStatus(): array
    {
        $status = Cache::get(self::LAST_SYNC_CACHE_KEY);

        if (! is_array($status)) {
            $status = [
                'success' => false,
                'count' => 0,
                'remote_count' => null,
                'message' => 'Knowledge base belum pernah disinkronkan pada runtime Laravel ini.',
                'synced_at' => null,
                'url' => (string) config('laundryaku.fastapi_sync_url', ''),
            ];
        }

        return $this->withComputedStaleness($status);
    }

    public function getFastApiStatus(): array
    {
        $url = $this->resolveStatusUrl();

        if ($url === '') {
            return [
                'success' => false,
                'message' => 'FastAPI status URL belum dikonfigurasi.',
                'url' => $url,
            ];
        }

        try {
            $response = Http::withToken((string) config('laundryaku.fastapi_token'))->connectTimeout(1)
                ->timeout((float) config('laundryaku.fastapi_timeout_seconds', 3))
                ->acceptJson()
                ->get($url);

            return [
                'success' => $response->successful(),
                'status_code' => $response->status(),
                'url' => $url,
                'data' => $response->json(),
                'message' => $response->successful()
                    ? 'FastAPI status berhasil dibaca.'
                    : 'FastAPI status merespons status '.$response->status().'.',
            ];
        } catch (Throwable $exception) {
            return [
                'success' => false,
                'url' => $url,
                'message' => $exception->getMessage(),
            ];
        }
    }

    public function getSyncDiagnostics(bool $includeRemote = false): array
    {
        $diagnostics = [
            'local_active_count' => KnowledgeBase::query()->customerVisible()->count(),
            'last_sync' => $this->getLastSyncStatus(),
        ];

        if ($includeRemote) {
            $diagnostics['fastapi'] = $this->getFastApiStatus();
        }

        return $diagnostics;
    }

    protected function recordSyncStatus(array $status): array
    {
        $status = array_merge([
            'success' => false,
            'count' => 0,
            'remote_count' => null,
            'message' => '',
            'synced_at' => now()->toIso8601String(),
            'url' => (string) config('laundryaku.fastapi_sync_url', ''),
        ], $status);

        $status = $this->withComputedStaleness($status);

        Cache::forever(self::LAST_SYNC_CACHE_KEY, $status);

        return $status;
    }

    protected function withComputedStaleness(array $status): array
    {
        $syncedAt = $status['synced_at'] ?? null;
        $ageSeconds = null;

        if ($syncedAt !== null && $syncedAt !== '') {
            try {
                $ageSeconds = (int) Carbon::parse($syncedAt)->diffInSeconds(now());
            } catch (Throwable) {
                $ageSeconds = null;
            }
        }

        $staleAfter = (int) config('laundryaku.fastapi_stale_after_seconds', 86400);
        $isSuccessful = (bool) ($status['success'] ?? false);
        $isStale = ! $isSuccessful
            || $ageSeconds === null
            || ($staleAfter > 0 && $ageSeconds > $staleAfter);

        return array_merge($status, [
            'needs_sync' => ! $isSuccessful || ($status['revision'] ?? null) !== Cache::get('laundryaku.knowledge_base.revision', 'initial'),
            'sync_age_seconds' => $ageSeconds,
            'stale_after_seconds' => $staleAfter,
            'is_stale' => $isStale,
        ]);
    }

    protected function resolveStatusUrl(): string
    {
        $configuredUrl = (string) config('laundryaku.fastapi_status_url', '');

        if ($configuredUrl !== '') {
            return $configuredUrl;
        }

        $syncUrl = (string) config('laundryaku.fastapi_sync_url', '');

        if ($syncUrl === '') {
            return '';
        }

        return Str::before($syncUrl, '/knowledge-base/sync').'/knowledge-base/status';
    }
}
