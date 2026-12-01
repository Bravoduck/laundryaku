<?php

namespace App\Services;

use App\Models\KnowledgeBase;
use App\Models\OutletSetting;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

class OutletOperatingHours
{
    public const DAYS = [
        'monday' => 'Senin', 'tuesday' => 'Selasa', 'wednesday' => 'Rabu',
        'thursday' => 'Kamis', 'friday' => 'Jumat', 'saturday' => 'Sabtu', 'sunday' => 'Minggu',
    ];

    public const HOLIDAY_MESSAGE = 'Mohon maaf, saat ini {nama_outlet} sedang libur/tutup sehingga penerimaan dan pengambilan cucian di outlet belum tersedia. Silakan berkunjung kembali saat outlet beroperasi. Terima kasih atas pengertian Anda.';

    public static function legacySchedule(?string $weekday, ?string $weekend): array
    {
        $schedule = [];
        foreach (array_keys(self::DAYS) as $index => $day) {
            $text = $index < 5 ? $weekday : $weekend;
            $valid = preg_match('/^\s*([01]?\d|2[0-3])[.:]([0-5]\d)\s*[-–]\s*([01]?\d|2[0-3])[.:]([0-5]\d)\s*$/u', $text ?? '', $matches);
            $schedule[$day] = [
                'is_closed' => ! $valid,
                'opens_at' => $valid ? sprintf('%02d:%s', $matches[1], $matches[2]) : null,
                'closes_at' => $valid ? sprintf('%02d:%s', $matches[3], $matches[4]) : null,
            ];
        }

        return $schedule;
    }

    public function weeklySchedule(OutletSetting $setting): array
    {
        return $setting->weekly_hours ?? self::legacySchedule($setting->weekday_hours, $setting->weekend_hours);
    }

    public function localTime(?DateTimeInterface $time = null): CarbonImmutable
    {
        $zone = config('app.timezone', 'Asia/Jakarta');

        return $time ? CarbonImmutable::instance($time)->setTimezone($zone) : CarbonImmutable::now($zone);
    }

    public function scheduleFor(OutletSetting $setting, CarbonImmutable $date): array
    {
        foreach ($setting->special_hours ?? [] as $special) {
            if (($special['date'] ?? null) === $date->toDateString()) {
                return $special;
            }
        }

        return $this->weeklySchedule($setting)[strtolower($date->format('l'))] ?? ['is_closed' => true];
    }

    public function status(OutletSetting $setting, ?DateTimeInterface $time = null): array
    {
        $now = $this->localTime($time);
        $schedule = $this->scheduleFor($setting, $now);
        if ($setting->operational_status === 'closed' || ($schedule['is_closed'] ?? false)) {
            return ['state' => 'holiday', 'label' => 'Libur / Tutup', 'schedule' => $schedule];
        }
        $opens = $schedule['opens_at'] ?? null;
        $closes = $schedule['closes_at'] ?? null;
        if (! $this->validTime($opens) || ! $this->validTime($closes) || $closes <= $opens) {
            return ['state' => 'unconfigured', 'label' => 'Jadwal belum lengkap', 'schedule' => $schedule];
        }
        $open = $now->format('H:i') >= $opens && $now->format('H:i') < $closes;

        return ['state' => $open ? 'open' : 'closed', 'label' => $open ? 'Buka' : 'Tutup (di luar jam)', 'schedule' => $schedule];
    }

    private function validTime(?string $time): bool
    {
        return $time !== null && (bool) preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time);
    }

    public function hoursText(array $schedule): string
    {
        if ($schedule['is_closed'] ?? false) {
            return 'Libur / Tutup';
        }
        if (! $this->validTime($schedule['opens_at'] ?? null) || ! $this->validTime($schedule['closes_at'] ?? null)) {
            return 'Jadwal belum lengkap; silakan konfirmasi ke petugas.';
        }

        return $schedule['opens_at'].' - '.$schedule['closes_at'];
    }

    public function holidayReply(OutletSetting $setting): string
    {
        $template = KnowledgeBase::query()->customerVisible()
            ->where('canonical_key', 'outlet-status')->where('response_key', 'outlet_status')->value('answer');

        return str_replace('{nama_outlet}', $setting->business_name ?: 'LaundryAku', $template ?: self::HOLIDAY_MESSAGE);
    }

    public function reply(OutletSetting $setting, string $message = ''): string
    {
        $now = $this->localTime();
        $status = $this->status($setting, $now);
        $name = $setting->business_name ?: 'LaundryAku';
        $lines = [match ($status['state']) {
            'holiday' => $this->holidayReply($setting),
            'open' => 'Saat ini '.$name.' sedang buka.',
            'closed' => 'Saat ini '.$name.' tutup karena berada di luar jam operasional, bukan libur.',
            default => 'Jadwal operasional '.$name.' belum lengkap. Silakan konfirmasi ke petugas.',
        }];
        $message = Str::lower($message);
        $date = null;
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $message, $match)) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $match[1], $now->timezone);
                if ($parsed && $parsed->toDateString() === $match[1]) {
                    $date = $parsed;
                }
            } catch (\Throwable) {
                // Invalid dates fall back to the current weekly schedule.
            }
        } elseif (str_contains($message, 'besok')) {
            $date = $now->addDay();
        } elseif (preg_match('/\b(hari ini|sekarang|saat ini)\b/', $message)) {
            $date = $now;
        } else {
            foreach (self::DAYS as $english => $indonesian) {
                if (preg_match('/\b'.strtolower($indonesian).'\b/', $message)) {
                    $offset = (array_search($english, array_keys(self::DAYS), true) + 1 - $now->isoWeekday() + 7) % 7;
                    $date = $now->addDays($offset);
                    break;
                }
            }
        }
        if ($date) {
            $lines[] = self::DAYS[strtolower($date->format('l'))].' ('.$date->format('d-m-Y').'): '.($setting->operational_status === 'closed' ? 'Libur / Tutup sementara' : $this->hoursText($this->scheduleFor($setting, $date))).'.';
        } else {
            $lines[] = 'Jam operasional'.($setting->operational_status === 'closed' ? ' normal setelah status Buka diaktifkan kembali' : '').' ('.config('app.timezone', 'Asia/Jakarta').'):';
            foreach (self::DAYS as $day => $label) {
                $lines[] = '- '.$label.': '.$this->hoursText($this->weeklySchedule($setting)[$day] ?? ['is_closed' => true]);
            }
            $upcoming = collect($setting->special_hours ?? [])->filter(fn (array $row): bool => ($row['date'] ?? '') >= $now->toDateString())->sortBy('date');
            foreach ($upcoming as $row) {
                $lines[] = '- Jadwal khusus '.$row['date'].': '.$this->hoursText($row);
            }
        }
        if ($setting->operational_status === 'closed') {
            $lines[] = 'Status libur/tutup sementara berlaku sampai outlet mengaktifkan kembali jadwal operasional.';
        }

        return implode("\n", $lines);
    }
}
