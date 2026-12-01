<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class WhatsAppDeviceService
{
    public function control(string $action, User $actor, ?string $expectedPhone = null, ?string $phone = null): array
    {
        abort_unless(config('laundryaku.whatsapp_inbox.enabled') && $actor->hasStaffPermission('whatsapp.device'), 403);
        abort_unless(in_array($action, ['connect', 'reconnect', 'logout', 'pair'], true), 422);
        if ($action === 'pair') {
            $phone = app(WhatsAppInboxService::class)->normalizePhone($phone ?? '');
        }
        $token = (string) config('laundryaku.whatsapp_outbound.token');
        if ($token === '') {
            $this->fail('Pengaturan koneksi belum lengkap. Hubungi pengelola aplikasi.');
        }
        $lock = Cache::lock('whatsapp-device-control', 45);
        if (! $lock->get()) {
            $this->fail('Perangkat sedang diproses oleh petugas lain. Tunggu sebentar.');
        }
        try {
            $inbox = app(WhatsAppInboxService::class);
            $state = $inbox->connection();
            if ($action === 'logout' && ($state['phone'] ?? null) !== $expectedPhone) {
                $this->fail('Nomor perangkat telah berubah. Tutup konfirmasi dan periksa perangkat kembali.');
            }
            if ($state['state'] === 'starting') {
                $this->fail('Layanan sedang disiapkan otomatis. Tunggu sebentar, lalu coba lagi.');
            }
            $url = preg_replace('~/send-message/?$~', '/inbox/device/'.$action, config('laundryaku.whatsapp_outbound.url'));
            try {
                $response = Http::connectTimeout(1)->timeout($action === 'pair' ? 30 : 12)->withToken($token)->post($url,
                    match ($action) { 'logout' => ['expected_phone' => $expectedPhone], 'pair' => ['phone' => $phone], default => [] });
            } catch (\Throwable) {
                $this->fail('Koneksi sedang dipulihkan. Periksa status sebelum mencoba kembali.');
            }
            if (! $response->successful()) {
                $this->fail(match ($response->json('error')) {
                    'device_busy' => 'Perangkat sedang diproses. Tunggu sebentar.',
                    'invalid_phone' => 'Masukkan nomor WhatsApp yang valid beserta kode negara.',
                    'pairing_requires_logout' => 'Nomor outlet sudah tertaut. Logout perangkat terlebih dahulu untuk menautkan nomor lain.',
                    'pairing_timeout', 'pairing_unavailable' => 'Kode belum tersedia. Periksa koneksi, lalu coba lagi.',
                    'device_changed' => 'Nomor perangkat telah berubah. Tutup konfirmasi dan periksa perangkat kembali.',
                    'logout_requires_connection' => 'Pulihkan koneksi terlebih dahulu agar perangkat bisa dilepas dari WhatsApp. Anda juga bisa melepasnya melalui Perangkat tertaut pada ponsel outlet.',
                    'logout_failed' => 'Logout belum dapat dikonfirmasi oleh WhatsApp. Koneksi akan dipulihkan; coba lagi setelah terhubung.',
                    default => match ($response->status()) {
                        401, 403 => 'Pengaturan koneksi belum sesuai. Hubungi pengelola aplikasi.',
                        404 => 'Layanan perlu diperbarui oleh pengelola aplikasi.',
                        default => 'Perangkat belum dapat diproses. Tunggu koneksi pulih, lalu coba lagi.',
                    },
                });
            }
            Log::info('whatsapp.device.action', ['action' => $action, 'user_id' => $actor->id, 'role' => $actor->role,
                'state' => $response->json('state')]);

            return $response->json();
        } finally {
            Cache::forget('whatsapp-inbox.connection.0');
            Cache::forget('whatsapp-inbox.connection.1');
            $lock->release();
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['device' => $message]);
    }
}
