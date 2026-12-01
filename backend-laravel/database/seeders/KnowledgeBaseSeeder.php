<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class KnowledgeBaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CustomerKnowledgeSeeder::class);
    }
}