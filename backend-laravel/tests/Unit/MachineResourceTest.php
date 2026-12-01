<?php

namespace Tests\Unit;

use App\Filament\Resources\MachineResource;
use App\Models\Machine;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MachineResourceTest extends TestCase
{
    public function test_it_converts_estimated_minutes_into_finish_time(): void
    {
        Carbon::setTestNow('2026-04-20 15:00:00');

        $data = MachineResource::normalizeFormData([
            'status' => 'washing',
            'estimated_finish_minutes' => 45,
        ]);

        $this->assertSame('2026-04-20 15:45:00', $data['estimated_finish_time']->format('Y-m-d H:i:s'));

        Carbon::setTestNow();
    }

    public function test_it_clears_estimated_finish_time_when_machine_is_not_processing(): void
    {
        $data = MachineResource::normalizeFormData([
            'status' => 'available',
            'estimated_finish_minutes' => 30,
        ]);

        $this->assertNull($data['estimated_finish_time']);
    }

    public function test_it_marks_processing_machine_as_needing_attention_when_estimate_has_passed(): void
    {
        Carbon::setTestNow('2026-04-22 09:30:00');

        $machine = new Machine([
            'status' => 'washing',
            'estimated_finish_time' => now()->subMinutes(5),
        ]);

        $this->assertTrue($machine->isEstimateOverdue());
        $this->assertSame('Perlu dicek', $machine->estimated_status_label);

        Carbon::setTestNow();
    }
}
