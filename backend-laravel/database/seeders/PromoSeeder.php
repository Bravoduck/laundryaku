<?php

namespace Database\Seeders;

use App\Models\Promo;
use Illuminate\Database\Seeder;

class PromoSeeder extends Seeder
{
    public function run(): void
    {
        $promos = [
            [
                'name' => 'Diskon Pelanggan Tetap',
                'description' => 'Minimal 3 kali order dalam sebulan.',
                'code' => null,
                'discount_percent' => 10,
                'min_order_weight' => 5,
                'min_order_items' => 0,
                'start_date' => now()->subMonth()->toDateString(),
                'end_date' => now()->addMonth()->toDateString(),
                'is_active' => true,
            ],
            [
                'name' => 'Promo Ramadhan',
                'description' => 'Promo musiman untuk pelanggan Laundryaku.',
                'code' => null,
                'discount_percent' => 15,
                'min_order_weight' => 5,
                'min_order_items' => 0,
                'start_date' => now()->subDays(7)->toDateString(),
                'end_date' => now()->addDays(14)->toDateString(),
                'is_active' => true,
            ],
        ];

        foreach ($promos as $promo) {
            Promo::query()->updateOrCreate(
                ['name' => $promo['name']],
                $promo,
            );
        }
    }
}
