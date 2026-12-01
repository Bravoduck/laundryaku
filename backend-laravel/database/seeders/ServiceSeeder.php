<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            [
                'name' => 'Cuci Kering Kiloan',
                'description' => 'Layanan cuci reguler untuk pakaian harian.',
                'category' => 'Cuci Kering',
                'price_per_kg' => 8000,
                'price_per_item' => 0,
                'is_active' => true,
            ],
            [
                'name' => 'Cuci Express Kiloan',
                'description' => 'Pengerjaan lebih cepat untuk kebutuhan mendesak.',
                'category' => 'Paket Express',
                'price_per_kg' => 12000,
                'price_per_item' => 0,
                'is_active' => true,
            ],
            [
                'name' => 'Setrika Saja',
                'description' => 'Layanan setrika tanpa proses cuci.',
                'category' => 'Setrika',
                'price_per_kg' => 6000,
                'price_per_item' => 0,
                'is_active' => true,
            ],
            [
                'name' => 'Cuci Satuan Baju',
                'description' => 'Cuci satuan untuk item tertentu.',
                'category' => 'Lainnya',
                'price_per_kg' => 0,
                'price_per_item' => 5000,
                'is_active' => true,
            ],
            [
                'name' => 'Cuci Sepatu',
                'description' => 'Perawatan dan pencucian sepatu.',
                'category' => 'Lainnya',
                'price_per_kg' => 0,
                'price_per_item' => 25000,
                'is_active' => true,
            ],
            [
                'name' => 'Cuci Selimut',
                'description' => 'Pencucian selimut dan item tebal sejenis.',
                'category' => 'Lainnya',
                'price_per_kg' => 0,
                'price_per_item' => 18000,
                'is_active' => true,
            ],
            [
                'name' => 'Cuci Bed Cover',
                'description' => 'Pencucian bed cover dan perlengkapan tidur.',
                'category' => 'Lainnya',
                'price_per_kg' => 0,
                'price_per_item' => 25000,
                'is_active' => true,
            ],
        ];

        foreach ($services as $service) {
            Service::query()->updateOrCreate(
                ['name' => $service['name']],
                $service,
            );
        }
    }
}
