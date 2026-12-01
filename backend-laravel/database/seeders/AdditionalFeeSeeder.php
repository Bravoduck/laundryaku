<?php

namespace Database\Seeders;

use App\Models\AdditionalFee;
use Illuminate\Database\Seeder;

class AdditionalFeeSeeder extends Seeder
{
    public function run(): void
    {
        $fees = [
            [
                'name' => 'Biaya Jemput',
                'description' => 'Biaya jemput antar untuk area tertentu.',
                'amount' => 5000,
                'amount_per_kg' => 0,
                'amount_per_item' => 0,
                'fee_type' => 'fixed',
                'is_active' => true,
            ],
            [
                'name' => 'Biaya Express',
                'description' => 'Tambahan biaya untuk paket express.',
                'amount' => 4000,
                'amount_per_kg' => 0,
                'amount_per_item' => 0,
                'fee_type' => 'per_kg',
                'is_active' => true,
            ],
            [
                'name' => 'Biaya Setrika Khusus',
                'description' => 'Tambahan setrika khusus untuk pakaian formal.',
                'amount' => 3000,
                'amount_per_kg' => 0,
                'amount_per_item' => 0,
                'fee_type' => 'per_item',
                'is_active' => true,
            ],
        ];

        foreach ($fees as $fee) {
            AdditionalFee::query()->updateOrCreate(
                ['name' => $fee['name']],
                $fee,
            );
        }
    }
}
