<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ChatContextService
{
    public function getFaq(?string $sender): ?array
    {
        $key = $this->makeKey($sender);
        return $key ? Cache::get($key.':faq') : null;
    }

    public function rememberFaq(?string $sender, array $payload): void
    {
        $key = $this->makeKey($sender);
        if ($key) {
            Cache::put($key.':faq', $payload, now()->addMinutes(10));
        }
    }

    public function remember(?string $sender, string $type, array $payload = [], ?int $minutes = null): void
    {
        $key = $this->makeKey($sender);

        if ($key === null) {
            return;
        }

        $ttl = now()->addMinutes($minutes ?? (int) config('laundryaku.chat_context_ttl_minutes', 15));

        Cache::put($key, [
            'type' => $type,
            'payload' => $payload,
            'updated_at' => now()->toIso8601String(),
        ], $ttl);
    }

    public function get(?string $sender): ?array
    {
        $key = $this->makeKey($sender);

        if ($key === null) {
            return null;
        }

        $context = Cache::get($key);

        return is_array($context) ? $context : null;
    }

    public function clear(?string $sender): void
    {
        $key = $this->makeKey($sender);

        if ($key === null) {
            return;
        }

        Cache::forget($key);
    }

    protected function makeKey(?string $sender): ?string
    {
        if ($sender === null || trim($sender) === '') {
            return null;
        }

        $normalized = Str::of($sender)
            ->lower()
            ->replace('@s.whatsapp.net', '')
            ->replace('@c.us', '')
            ->replaceMatches('/[^a-z0-9]/', '')
            ->toString();

        if ($normalized === '') {
            return null;
        }

        return 'chat_context:'.$normalized;
    }
}
