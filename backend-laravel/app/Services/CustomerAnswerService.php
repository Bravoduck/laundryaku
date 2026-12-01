<?php

namespace App\Services;

use App\Models\OutletSetting;
use App\Models\Service;
use App\Support\KnowledgeBaseNominal;
use Illuminate\Support\Str;

/** Explicit allowlist: never pass model records or arbitrary dashboard data to a customer. */
class CustomerAnswerService
{
    public const RESPONSE_OPTIONS = [
        'prices' => 'Harga layanan aktif', 'services' => 'Layanan aktif',
        'fees' => 'Biaya tambahan aktif', 'promos' => 'Promo yang sedang berlaku',
        'location' => 'Alamat outlet', 'hours' => 'Jam operasional', 'contact' => 'Kontak petugas',
        'outlet_status' => 'Status buka / libur outlet',
        'payment' => 'Pembayaran di kasir', 'complaint' => 'Arahan komplain',
        'regular_time' => 'Estimasi reguler', 'express_time' => 'Estimasi express',
    ];

    public function resolve(?string $key, string $message, string $fallback): string
    {
        $summary = app(LaundryPublicSummaryService::class);
        if (in_array($key, ['prices', 'services'], true)) {
            $services = Service::query()->active()->orderBy('name')->get();
            $subject = $this->subject($message);
            if ($subject !== null) {
                $services = $services->filter(fn (Service $service): bool => $this->subject($service->name) === $subject);
            }
            if ($services->isEmpty()) {
                return $subject !== null
                    ? 'Layanan '.$subject.' belum tercatat sebagai layanan aktif. Silakan konfirmasi ketersediaannya ke kasir.'
                    : 'Daftar layanan aktif belum tersedia. Silakan hubungi kasir untuk informasi terbaru.';
            }
            $lines = [$key === 'prices' ? 'Harga layanan saat ini:' : 'Layanan yang tersedia:'];
            foreach ($services->take(12) as $service) {
                $lines[] = '- '.$service->name.($key === 'prices' ? ': '.$summary->formatServicePrice($service) : '');
            }

            return implode("\n", $lines);
        }
        if ($key === 'promos') {
            $promos = $summary->getPriceSnapshot(promoLimit: 10)['promos'];

            return $promos === [] ? 'Saat ini belum ada promo aktif yang tercatat.' : "Promo yang sedang berlaku:\n".collect($promos)
                ->map(fn (array $promo): string => '- '.$promo['name'].' ('.$promo['discount_percent'].'%): '.$promo['requirement_summary'])->implode("\n");
        }
        if ($key === 'fees') {
            $fees = $summary->getPriceSnapshot(additionalFeeLimit: 12)['additional_fees'];

            return $fees === [] ? 'Belum ada biaya tambahan aktif yang tercatat. Tagihan akhir dikonfirmasi kasir setelah pemeriksaan.'
                : "Biaya tambahan yang tercatat:\n".collect($fees)->map(fn (array $fee): string => '- '.$fee['name'].': '.$fee['amount_summary'])->implode("\n")."\nPenerapannya dikonfirmasi kasir setelah pemeriksaan cucian.";
        }
        if ($key === 'payment') {
            $methods = collect(OutletSetting::current()->payment_methods ?: ['Cash', 'QRIS', 'Transfer Bank'])
                ->map(fn (string $method): ?string => match (Str::lower(trim($method))) {
                    'cash', 'tunai' => 'tunai', 'qris' => 'QRIS', 'transfer', 'transfer bank' => 'transfer di kasir', default => null,
                })->filter()->unique()->implode(', ');

            return 'Pembayaran dilakukan langsung di kasir'.($methods !== '' ? ', dengan '.$methods : '; metode yang tersedia dikonfirmasi ke kasir').'. Bot tidak menyediakan pembayaran online, nomor rekening, atau verifikasi bukti transfer. Status lunas hanya dicatat petugas kasir.';
        }
        if ($key === 'complaint') {
            return 'Maaf atas kendalanya. Silakan sampaikan Order ID, jenis cucian, dan rincian keluhan kepada petugas kasir agar diperiksa. Bot belum meneruskan atau menyimpan laporan komplain; untuk penanganan langsung hubungi petugas outlet.';
        }
        if (in_array($key, ['regular_time', 'express_time'], true)) {
            $express = $key === 'express_time';
            $hours = (int) config($express ? 'laundryaku.queue.express_estimated_hours' : 'laundryaku.queue.regular_estimated_hours');

            return 'Estimasi awal layanan '.($express ? 'express' : 'reguler').' sekitar '.$hours.' jam. Ini perkiraan, bukan jaminan; waktu selesai mengikuti antrean dan konfirmasi petugas. Untuk order yang sudah tercatat, kirim Order ID dari nomor WhatsApp yang terdaftar.';
        }
        if (in_array($key, ['location', 'hours', 'outlet_status', 'contact'], true)) {
            $setting = OutletSetting::current();

            return match ($key) {
                'location' => 'Alamat '.($setting->business_name ?: 'LaundryAku').': '.($setting->address ?: 'belum diatur').(! empty($setting->benchmark_location) ? "\nPatokan: ".$setting->benchmark_location : ''),
                'hours', 'outlet_status' => app(OutletOperatingHours::class)->reply($setting, $message),
                'contact' => ! empty($setting->phone_number) ? 'Petugas outlet dapat dihubungi di '.$setting->phone_number.'. Silakan minta bantuan kasir untuk hal yang perlu pemeriksaan langsung.' : 'Silakan hubungi petugas di outlet untuk bantuan langsung.',
            };
        }

        // Unknown keys fail closed: avoid publishing an incorrectly configured data source.
        return ($key === null || $key === '') && ! KnowledgeBaseNominal::containsAmount($fallback)
            ? $fallback
            : 'Informasi ini perlu dikonfirmasi ke kasir.';
    }

    public function subject(string $text): ?string
    {
        $text = Str::lower(Str::ascii($text));
        foreach ([
            'setrika' => 'setrika|gosok|nyetrika', 'express' => 'express|kilat',
            'sepatu' => 'sepatu|sneakers', 'bedcover' => 'bed\s*cover|bedcover',
            'selimut' => 'selimut', 'sprei' => 'sprei', 'reguler' => 'reguler|regular',
            'karpet' => 'karpet', 'helm' => 'helm', 'tas' => 'tas', 'stroller' => 'stroller',
            'dry cleaning' => 'dry\s*clean(?:ing)?', 'boneka' => 'boneka',
        ] as $subject => $pattern) {
            if (preg_match('/\b(?:'.$pattern.')\b/u', $text)) {
                return $subject;
            }
        }

        return null;
    }
}
