<?php

namespace App\Http\Controllers;

use App\Filament\Pages\WhatsAppInbox;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppMediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class WhatsAppMediaController extends Controller
{
    public function avatar(WhatsAppConversation $conversation, WhatsAppMediaService $media)
    {
        abort_unless(WhatsAppInbox::canAccess(), 403);
        $key = 'wa.avatar.v3.'.$conversation->id;
        $image = Cache::get($key);
        if ($image === null) {
            try {
                $response = Http::withToken(config('laundryaku.whatsapp_outbound.token'))->connectTimeout(1)->timeout(2)
                    ->get($media->gatewayUrl('/inbox/avatar'), ['phone' => $conversation->phone]);
                if ($response->status() === 202) {
                    return $this->pendingAvatar();
                }
                if ($response->ok() && str_starts_with($response->header('Content-Type') ?? '', 'image/')
                    && strlen($response->body()) <= 5 * 1024 * 1024 && @getimagesizefromstring($response->body())) {
                    $image = $response->body();
                    Cache::put($key, $image, 1800);
                } elseif ($response->status() === 204) {
                    $image = false;
                    Cache::put($key, false, 300);
                } else {
                    // A stale/unavailable gateway is temporary, not proof of a private photo.
                    return $this->pendingAvatar();
                }
            } catch (\Throwable) {
                return $this->pendingAvatar();
            }
        }
        if (! $image) {
            return response('', 204)->header('Cache-Control', 'private, max-age=300');
        }

        return response($image)->header('Content-Type', 'image/jpeg')
            ->header('Cache-Control', 'private, max-age=1800')->header('X-Content-Type-Options', 'nosniff');
    }

    private function pendingAvatar()
    {
        return response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aRZkAAAAASUVORK5CYII='))
            ->header('Content-Type', 'image/png')->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, WhatsAppMessage $message, WhatsAppMediaService $media)
    {
        abort_unless(WhatsAppInbox::canAccess(), 403);
        abort_if($message->deleted_at && ! $message->visibleDeletedContent(auth()->user()), 404);
        Storage::disk('local')->makeDirectory('whatsapp-media');
        $path = $media->localPath($message);
        abort_unless($path, 404, 'Lampiran belum tersedia.');
        $mime = $message->media['mime'] ?? 'application/octet-stream';
        $inline = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4', 'video/quicktime',
            'video/webm', 'audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/webm', 'audio/wav', 'audio/x-wav', 'audio/flac']);
        $headers = ['Content-Type' => $inline ? $mime : 'application/octet-stream', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"];

        return ($request->boolean('download') || ! $inline)
            ? response()->download($path, $message->media['name'] ?? 'Lampiran', $headers)
            : response()->file($path, $headers);
    }
}
