<?php

namespace Database\Seeders;

use App\Models\Machine;
use Illuminate\Database\Seeder;

class MachineSeeder extends Seeder
{
    public function run(): void
    {
        $machines = [
            ['name' => 'Mesin Cuci 1', 'type' => 'cuci', 'capacity_kg' => 10, 'status' => 'available', 'is_active' => true],
            ['name' => 'Mesin Cuci 2', 'type' => 'cuci', 'capacity_kg' => 10, 'status' => 'washing', 'is_active' => true],
            ['name' => 'Mesin Cuci 3', 'type' => 'cuci', 'capacity_kg' => 12, 'status' => 'available', 'is_active' => true],
            ['name' => 'Mesin Pengering 1', 'type' => 'pengering', 'capacity_kg' => 8, 'status' => 'available', 'is_active' => true],
            ['name' => 'Mesin Pengering 2', 'type' => 'pengering', 'capacity_kg' => 8, 'status' => 'maintenance', 'is_active' => true],
            ['name' => 'Mesin Pengering 3', 'type' => 'pengering', 'capacity_kg' => 8, 'status' => 'available', 'is_active' => true],
        ];

        foreach ($machines as $machine) {
            Machine::query()->updateOrCreate(
                ['name' => $machine['name']],
                $machine,
            );
        }
    }
}
