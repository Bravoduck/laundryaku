<?php

namespace App\Services;

use App\Models\WhatsAppMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WhatsAppMediaService
{
    public const MAX_BYTES = 64 * 1024 * 1024;

    public function gatewayUrl(string $path): string
    {
        return preg_replace('~/send-message/?$~', $path, (string) config('laundryaku.whatsapp_outbound.url'));
    }

    public function store(UploadedFile $file, string $mode, ?float $duration = null): array
    {
        if (! $file->isValid() || $file->getSize() > self::MAX_BYTES || $file->getSize() === 0) {
            throw ValidationException::withMessages(['attachment' => 'Pilih berkas yang valid, maksimal 64 MB.']);
        }
        $mime = strtolower($file->getMimeType() ?: 'application/octet-stream');
        $kind = match (true) {
            in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif']) => 'image',
            in_array($mime, ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-matroska']) => 'video',
            in_array($mime, ['audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/webm', 'audio/wav', 'audio/x-wav', 'audio/flac', 'audio/aac', 'application/ogg']) => 'audio',
            default => 'document',
        };
        // Some file detectors identify an audio-only MediaRecorder WebM as video/webm.
        if ($mode === 'voice' && $mime === 'video/webm') {
            $kind = 'audio';
            $mime = 'audio/webm';
        }
        if (($mode === 'gallery' && ! in_array($kind, ['image', 'video'])) ||
            (in_array($mode, ['audio', 'voice']) && $kind !== 'audio')) {
            throw ValidationException::withMessages(['attachment' => 'Format berkas tidak sesuai. Pilih foto/video atau audio yang didukung.']);
        }
        if ($mode === 'document') {
            $kind = 'document';
        }
        if ($mode === 'sticker') {
            $dimensions = @getimagesize($file->getRealPath());
            if ($mime !== 'image/webp' || ! $dimensions || $dimensions[0] > 512 || $dimensions[1] > 512 || $file->getSize() > 1024 * 1024) {
                throw ValidationException::withMessages(['attachment' => 'Pilih stiker WebP maksimal 512 × 512 piksel dan 1 MB.']);
            }
            $kind = 'sticker';
        }
        $id = (string) Str::uuid();
        $path = $file->storeAs('whatsapp-media', $id.'.bin', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['attachment' => 'Berkas belum dapat disimpan. Coba kembali.']);
        }

        return ['id' => $id, 'path' => $path, 'kind' => $kind, 'mime' => $mime,
            'name' => mb_substr(preg_replace('/[\x00-\x1f\x7f\/\\\\]/u', '_', $file->getClientOriginalName()), 0, 200),
            'size' => $file->getSize(), 'voice' => $mode === 'voice', 'state' => 'ready',
            'duration' => $mode === 'voice' ? $duration : null,
            'gif' => $mime === 'image/gif',
            'quality' => in_array($kind, ['image', 'video']) ? 'original' : null];
    }

    public function localPath(WhatsAppMessage $message): ?string
    {
        $media = $message->media;
        if (! $media || ($media['state'] ?? '') !== 'ready' || ! Str::isUuid($media['id'] ?? '')) {
            return null;
        }
        $path = 'whatsapp-media/'.$media['id'].'.bin';
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            $temporary = $path.'.'.Str::uuid().'.part';
            try {
                $response = Http::withToken(config('laundryaku.whatsapp_outbound.token'))
                    ->connectTimeout(2)->timeout(120)->withOptions(['sink' => $disk->path($temporary)])
                    ->get($this->gatewayUrl('/inbox/media/'.$media['id']));
                if (! $response->successful() || filesize($disk->path($temporary)) > self::MAX_BYTES) {
                    $disk->delete($temporary);

                    return null;
                }
                if ($disk->exists($path)) {
                    $disk->delete($temporary);
                } else {
                    $disk->move($temporary, $path);
                }
            } catch (\Throwable) {
                $disk->delete($temporary);

                return null;
            }
        }

        return $disk->path($path);
    }
}
