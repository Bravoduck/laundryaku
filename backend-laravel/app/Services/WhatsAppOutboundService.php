<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppOutboundService
{
    public function __construct(
        protected OrderQueueService $orderQueueService,
    ) {}

    public function sendReadyNotification(Order $order): bool
    {
        $phone = $this->orderQueueService->normalizePhone((string) $order->customer_phone);

        if ($phone === '') {
            Log::warning('Notifikasi siap diambil tidak dikirim karena nomor pelanggan kosong.', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
            ]);

            return false;
        }

        return $this->sendText($phone, $this->buildReadyMessage($order));
    }

    public function sendText(string $phone, string $text): bool
    {
        $url = (string) config('laundryaku.whatsapp_outbound.url');
        $token = (string) config('laundryaku.whatsapp_outbound.token');
        $timeout = (float) config('laundryaku.whatsapp_outbound.timeout_seconds', 5);

        if ($url === '' || $token === '') {
            Log::warning('Konfigurasi outbound WhatsApp belum lengkap. Pesan tidak dikirim.', [
                'has_url' => $url !== '',
                'has_token' => $token !== '',
            ]);

            return false;
        }

        try {
            $response = Http::timeout($timeout)
                ->withToken($token)
                ->post($url, [
                    'number' => $phone,
                    'text' => $text,
                ]);

            if ($response->successful()) {
                return true;
            }

            Log::warning('Outbound WhatsApp gagal mengirim pesan.', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Outbound WhatsApp tidak dapat dihubungi.', [
                'error' => $exception->getMessage(),
            ]);
        }

        return false;
    }

    protected function buildReadyMessage(Order $order): string
    {
        return implode("\n", [
            'Halo '.($order->customer_name ?: 'Pelanggan Laundryaku').',',
            'Order laundry Anda sudah siap diambil di outlet Laundryaku.',
            '',
            'Order ID: '.$order->order_number,
            'Antrean: '.($order->queue_label ?? '-'),
            'Total: Rp '.number_format((float) $order->total_amount, 0, ',', '.'),
            'Status pembayaran: '.$this->paymentStatusLabel($order->payment_status),
            '',
            'Silakan datang ke outlet dan tunjukkan Order ID ini kepada admin.',
        ]);
    }

    protected function paymentStatusLabel(?string $paymentStatus): string
    {
        return match ($paymentStatus) {
            Order::PAYMENT_PAID => 'Lunas',
            Order::PAYMENT_CANCELLED => 'Dibatalkan',
            default => 'Belum Bayar',
        };
    }
}
