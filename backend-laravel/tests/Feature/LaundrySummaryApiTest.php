<?php

namespace Tests\Feature;

use App\Models\Machine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LaundrySummaryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_excludes_internal_machine_and_historical_data(): void
    {
        Carbon::setTestNow('2026-04-22 10:00:00');

        Machine::query()->create([
            'name' => 'Mesin Cuci 1',
            'type' => 'cuci',
            'capacity_kg' => 10,
            'status' => 'washing',
            'estimated_finish_time' => now()->subMinutes(3),
            'is_active' => true,
        ]);

        Machine::query()->create([
            'name' => 'Mesin Cuci 2',
            'type' => 'cuci',
            'capacity_kg' => 10,
            'status' => 'available',
            'estimated_finish_time' => null,
            'is_active' => true,
        ]);

        $response = $this->withToken('test-bridge')->getJson('/api/laundry/summary');

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonMissingPath('data.machines')
            ->assertJsonMissingPath('data.orders')
            ->assertJsonPath('data.queue.waiting', 0)
            ->assertJsonPath('data.prices.services', []);

        Carbon::setTestNow();
    }
}
