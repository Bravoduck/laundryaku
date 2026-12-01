<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@laundryaku.test'],
            [
                'name' => 'Owner Laundryaku',
                'role' => User::ROLE_OWNER,
                'password' => Hash::make('password'),
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'staff@laundryaku.test'],
            [
                'name' => 'Staff Laundryaku',
                'role' => User::ROLE_STAFF,
                'password' => Hash::make('password'),
            ],
        );

        $this->call([
            ServiceSeeder::class,
            AdditionalFeeSeeder::class,
            MachineSeeder::class,
            PromoSeeder::class,
            KnowledgeBaseSeeder::class,
        ]);
    }
}
