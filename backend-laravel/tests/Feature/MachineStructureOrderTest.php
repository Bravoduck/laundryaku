<?php

namespace Tests\Feature;

use App\Filament\Resources\MachineResource\Pages\ListMachines;
use App\Filament\Widgets\MachineWatchWidget;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MachineStructureOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_and_machine_list_share_natural_order_for_owner_and_staff(): void
    {
        $machines = collect();
        foreach (['Mesin Pengering 2', 'Mesin Cuci 10', 'Mesin Cuci 3', 'Mesin Pengering 10', 'Mesin Cuci 2', 'Mesin Cuci 1', 'Mesin Pengering 1'] as $index => $name) {
            $machines->push(Machine::create([
                'name' => $name, 'type' => str_contains($name, 'Cuci') ? 'cuci' : 'pengering',
                'capacity_kg' => 10, 'status' => $index === 0 ? 'maintenance' : ($index === 1 ? 'washing' : 'available'),
                'is_active' => true,
            ]));
        }
        $hidden = Machine::create(['name' => 'Mesin Cuci 0', 'type' => 'cuci', 'capacity_kg' => 10, 'status' => 'offline', 'is_active' => false]);
        $expected = $machines->sort(fn ($a, $b) => ($a->type <=> $b->type) ?: strnatcasecmp($a->name, $b->name));
        foreach (['owner', 'staff'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            Livewire::test(MachineWatchWidget::class)->assertCanSeeTableRecords($expected, inOrder: true)
                ->assertCanNotSeeTableRecords([$hidden]);
            Livewire::test(ListMachines::class)->assertCanSeeTableRecords(collect([$hidden])->merge($expected), inOrder: true);
        }
        $machines[0]->update(['status' => 'available']);
        $machines[5]->update(['status' => 'washing', 'estimated_finish_time' => now()->subMinutes(5)]);
        Livewire::test(MachineWatchWidget::class)->assertCanSeeTableRecords($expected, inOrder: true);
    }

    public function test_more_than_ten_active_machines_remain_accessible_by_pagination_and_search(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $machines = collect();
        for ($number = 1; $number <= 12; $number++) {
            $machines->push(Machine::create(['name' => 'Mesin Cuci '.$number, 'type' => 'cuci', 'capacity_kg' => 10, 'status' => 'available', 'is_active' => true]));
        }
        Livewire::test(MachineWatchWidget::class)->assertCanSeeTableRecords($machines->take(10), inOrder: true)
            ->call('gotoPage', 2)->assertCanSeeTableRecords($machines->slice(10), inOrder: true)
            ->searchTable('Mesin Cuci 12')->assertCanSeeTableRecords([$machines->last()]);
    }
}
