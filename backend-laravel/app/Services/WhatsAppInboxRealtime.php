<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class WhatsAppInboxRealtime
{
    public function subscription(string $origin, int $userId): ?array
    {
        $token = (string) config('laundryaku.whatsapp_outbound.token');
        if (! config('laundryaku.whatsapp_inbox.enabled') || ! config('laundryaku.whatsapp_inbox.realtime_enabled') || $token === '') {
            return null;
        }
        $expires = now()->addMinutes(5)->timestamp;
        $payload = rtrim(strtr(base64_encode(json_encode([
            'aud' => 'whatsapp-inbox', 'sub' => $userId, 'origin' => $origin, 'exp' => $expires,
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $ticket = $payload.'.'.hash_hmac('sha256', $payload, $token);
        $configuredUrl = config('laundryaku.whatsapp_inbox.stream_url');
        $url = $configuredUrl ?: preg_replace(
            '~/send-message/?$~', '/inbox/stream', config('laundryaku.whatsapp_outbound.url')
        );
        // Use the panel hostname for a local gateway when opening the app through localhost or a LAN IP.
        if (! $configuredUrl && in_array(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)) {
            $host = parse_url($origin, PHP_URL_HOST);
            $url = preg_replace('~(?<=://)(127\.0\.0\.1|localhost)(?=[:/])~', $host, $url);
        }

        return ['url' => $url.'?ticket='.rawurlencode($ticket), 'expires' => $expires];
    }

    public function publish(): void
    {
        if (! config('laundryaku.whatsapp_inbox.enabled') || ! config('laundryaku.whatsapp_inbox.realtime_enabled')) {
            return;
        }
        $token = (string) config('laundryaku.whatsapp_outbound.token');
        if ($token === '') {
            return;
        }
        // Never announce data before commit, and never undo a saved message if the gateway is offline.
        DB::afterCommit(function () use ($token): void {
            try {
                Http::connectTimeout(0.2)->timeout(0.5)->withToken($token)->post(preg_replace(
                    '~/send-message/?$~', '/inbox/notify', config('laundryaku.whatsapp_outbound.url')
                ));
            } catch (\Throwable) {
                // The browser reconnects and resynchronizes; polling covers unavailable streams.
            }
        });
    }
}
