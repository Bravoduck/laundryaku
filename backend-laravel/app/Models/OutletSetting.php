<?php

namespace App\Models;

use App\Services\KnowledgeBaseSyncService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OutletSetting extends Model
{
    use HasFactory;

    protected const CACHE_KEY = 'laundryaku.outlet_setting.current';

    protected $fillable = [
        'business_name',
        'tagline',
        'address',
        'benchmark_location',
        'phone_number',
        'weekday_hours',
        'weekend_hours',
        'weekly_hours',
        'special_hours',
        'operational_status',
        'payment_methods',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'qris_notes',
        'pickup_radius_km',
    ];

    protected $casts = [
        'payment_methods' => 'array',
        'pickup_radius_km' => 'integer',
        'weekly_hours' => 'array',
        'special_hours' => 'array',
    ];

    protected static function booted(): void
    {
        static::saved(function (): void {
            Cache::forget(self::CACHE_KEY);
            DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
            try {
                app(KnowledgeBaseSyncService::class)->markDirty();
            } catch (\Throwable $e) {
                // Jangan gagalkan penyimpanan jika FastAPI sementara offline
            }
        });

        static::deleted(function (): void {
            Cache::forget(self::CACHE_KEY);
            DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
            try {
                app(KnowledgeBaseSyncService::class)->markDirty();
            } catch (\Throwable $e) {
                // Ignore
            }
        });
    }

    public static function current(): self
    {
        return Cache::remember(self::CACHE_KEY, 3600, function () {
            $record = static::query()->first();

            if (! $record) {
                $record = static::query()->create([
                    'business_name' => config('laundryaku.business_name', 'Laundryaku'),
                    'tagline' => 'Bersih, Rapi, Wangi, & Terpercaya',
                    'address' => config('laundryaku.address', 'Jl. Raya Bogor Km 12 No. 45, Cimanggis, Depok'),
                    'benchmark_location' => 'Dekat SPBU Cimanggis, seberang Indomaret',
                    'phone_number' => '0812-9049-3785',
                    'weekday_hours' => config('laundryaku.operating_hours.weekday', '08:00 - 20:00'),
                    'weekend_hours' => config('laundryaku.operating_hours.weekend', '08:00 - 18:00'),
                    'payment_methods' => config('laundryaku.payment_methods', ['Cash', 'Transfer Bank', 'QRIS']),
                    'bank_name' => 'BCA',
                    'bank_account_number' => '1234567890',
                    'bank_account_holder' => 'Laundryaku',
                    'qris_notes' => 'QRIS dinamis & statis tersedia langsung di meja kasir outlet.',
                    'pickup_radius_km' => config('laundryaku.pickup_radius_km', 5),
                ]);
            }

            return $record;
        });
    }
}
