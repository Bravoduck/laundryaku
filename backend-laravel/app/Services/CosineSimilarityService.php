<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class CosineSimilarityService
{
    public function getBestAnswer(string $message): array
    {
        $timeout = (float) config('laundryaku.fastapi_timeout_seconds', 8);
        $connectTimeout = (float) config('laundryaku.fastapi_connect_timeout_seconds', 5);

        try {
            app(KnowledgeBaseSyncService::class)->syncIfNeeded();
            $response = Http::withToken((string) config('laundryaku.fastapi_token'))->connectTimeout(min($connectTimeout, $timeout))
                ->timeout($timeout)
                ->acceptJson()
                ->post(config('laundryaku.fastapi_url'), [
                    'message' => $message,
                ]);

            if ($response->successful() && is_array($response->json()) && isset($response->json()['score'], $response->json()['is_confident'])) {
                return $response->json();
            }

            Log::warning('FastAPI chatbot merespons status non-success.', [
                'status' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('FastAPI chatbot tidak dapat dihubungi.', [
                'error' => $exception->getMessage(),
            ]);
        }

        return [
            'available' => false,
            'answer' => 'Maaf, saat ini chatbot sedang sibuk. Silakan coba lagi nanti.',
            'score' => 0,
            'matched_question' => null,
            'category' => null,
            'is_confident' => false,
            'top_matches' => [],
            'threshold' => config('laundryaku.chatbot_threshold', 0.24),
            'data_count' => null,
            'is_stale' => null,
        ];
    }
}
