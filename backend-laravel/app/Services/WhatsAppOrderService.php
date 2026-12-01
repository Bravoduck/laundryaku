<?php

namespace App\Services;

use Illuminate\Support\Str;

class WhatsAppOrderService
{
    public function __construct(
        protected ChatContextService $chatContextService,
        protected OrderQueueService $orderQueueService,
    ) {}

    public function handleChat(string $message, array $meta = []): ?array
    {
        $sender = $meta['sender'] ?? null;
        $normalized = $this->normalizeMessage($message);
        $context = $this->chatContextService->get($sender);

        if (
            $this->isOrderTemplateRequest($normalized)
            || $this->isDeliveryQuestion($normalized)
            || $this->looksLikeOrderForm($message, $context)
            || preg_match('/\b(?:konfirmasi|confirm)\s+\d{4,6}\b/i', $message) === 1
        ) {
            $this->chatContextService->clear($sender);

            return [
                'response_type' => 'offline_order_info',
                'answer' => $this->buildOfflineOrderReply(),
            ];
        }

        return null;
    }

    protected function buildOfflineOrderReply(): string
    {
        return implode("\n", [
            'Untuk pembuatan order baru, pelanggan perlu datang langsung ke outlet Laundryaku.',
            '- Order baru didata langsung oleh petugas outlet.',
            '- Dengan datang langsung, petugas bisa menimbang cucian, mencatat detail layanan, dan memberikan Order ID yang valid.',
            '- Bot ini tetap bisa membantu informasi harga, layanan, promo, status order, antrean, dan informasi mesin.',
        ]);
    }

    protected function isOrderTemplateRequest(string $normalized): bool
    {
        return Str::contains($normalized, [
            'bisa order',
            'mau order',
            'ingin order',
            'cara order',
            'cara pesan',
            'order via wa',
            'order via whatsapp',
            'format pesan',
            'format pesanannya',
            'format pemesanan',
            'format pemesanannya',
            'format order',
            'format ordernya',
            'template order',
            'contoh order',
            'copy paste format',
        ]);
    }

    protected function isDeliveryQuestion(string $normalized): bool
    {
        return Str::contains($normalized, [
            'diantar bisa',
            'bisa diantar',
            'bisa dianter',
            'antar bisa',
            'bisa dijemput',
            'bisa dijemputin',
            'jemput antar',
        ]);
    }

    protected function looksLikeOrderForm(string $message, ?array $context): bool
    {
        $normalized = $this->normalizeMessage($message);
        $labelHits = 0;

        foreach ([
            'nama:',
            'alamat:',
            'alamat jemput:',
            'layanan:',
            'estimasi berat:',
            'opsi layanan:',
            'waktu jemput:',
            'metode pembayaran:',
        ] as $needle) {
            if (str_contains(Str::lower($message), $needle)) {
                $labelHits++;
            }
        }

        if ($labelHits >= 3) {
            return true;
        }

        return ($context['type'] ?? null) === 'order_request'
            && str_contains($message, ':')
            && Str::contains($normalized, ['nama', 'alamat', 'layanan']);
    }

    protected function normalizeMessage(string $message): string
    {
        return Str::of($message)
            ->lower()
            ->ascii()
            ->replaceMatches('/[^a-z0-9\s:\/\+\-]/', ' ')
            ->squish()
            ->toString();
    }
}
