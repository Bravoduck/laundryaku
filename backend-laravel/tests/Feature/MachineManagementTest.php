<?php

namespace Tests\Feature;

use App\Filament\Resources\MachineResource;
use App\Filament\Resources\MachineResource\Pages\CreateMachine;
use App\Filament\Resources\MachineResource\Pages\EditMachine;
use App\Filament\Resources\MachineResource\Pages\ListMachines;
use App\Filament\Resources\OrderResource;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderMachineAssignment;
use App\Models\User;
use App\Services\DashboardInsightService;
use App\Services\LaundryMachineWorkflowService;
use App\Services\OrderQueueService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MachineManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->owner()->create());
    }

    private function machine(array $attributes = []): Machine
    {
        return Machine::create(array_merge([
            'name' => 'Mesin uji', 'type' => 'cuci', 'capacity_kg' => 10,
            'status' => 'available', 'is_active' => true,
        ], $attributes));
    }

    private function order(): Order
    {
        return Order::create(app(OrderQueueService::class)->prepareOrderData([
            'order_number' => Order::generateUniqueOrderNumber(),
            'customer_name' => 'Penguji mesin', 'customer_phone' => '081234567890',
            'status' => 'pending',
        ]));
    }

    private function assignment(Machine $machine, string $status): OrderMachineAssignment
    {
        return OrderMachineAssignment::create([
            'order_id' => $this->order()->id,
            'machine_id' => $machine->id,
            'process_type' => $machine->type === 'cuci' ? 'washing' : 'drying',
            'status' => $status,
            'started_at' => now()->subHour(),
            'estimated_finish_at' => now()->subMinutes(15),
            'finished_at' => $status === 'active' ? null : now()->subMinutes(15),
        ]);
    }

    public static function idleStates(): array
    {
        return [
            'washer available' => ['cuci', 'available', true],
            'dryer available' => ['pengering', 'available', true],
            'maintenance' => ['cuci', 'maintenance', true],
            'offline' => ['pengering', 'offline', true],
            'inactive' => ['cuci', 'available', false],
        ];
    }

    #[DataProvider('idleStates')]
    public function test_idle_machine_can_be_edited_and_deleted(string $type, string $status, bool $active): void
    {
        $machine = $this->machine(['type' => $type, 'status' => $status, 'is_active' => $active]);
        Livewire::test(EditMachine::class, ['record' => $machine->id])
            ->assertFormFieldIsEnabled('name')
            ->assertFormFieldIsEnabled('capacity_kg')
            ->assertActionEnabled('delete')
            ->fillForm(['name' => 'Mesin diperbarui', 'capacity_kg' => 12])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Mesin diperbarui', $machine->fresh()->name);
        $this->assertSame(12, (int) $machine->fresh()->capacity_kg);

        Livewire::test(EditMachine::class, ['record' => $machine->id])
            ->callAction('delete')
            ->assertHasNoActionErrors()
            ->assertRedirect(MachineResource::getUrl('index'));
        $this->assertSoftDeleted($machine);
        $this->assertNull(Machine::find($machine->id));
        $this->get(MachineResource::getUrl('edit', ['record' => $machine]))->assertNotFound();
    }

    public static function pastAssignments(): array
    {
        return [
            'finished washer' => ['cuci', 'finished'],
            'finished dryer' => ['pengering', 'finished'],
            'cancelled washer' => ['cuci', 'cancelled'],
            'cancelled dryer' => ['pengering', 'cancelled'],
        ];
    }

    #[DataProvider('pastAssignments')]
    public function test_past_assignments_do_not_block_edit_or_delete_and_history_is_preserved(string $type, string $status): void
    {
        $machine = $this->machine(['type' => $type]);
        $assignment = $this->assignment($machine, $status);
        $originalOrder = $assignment->order->getAttributes();
        $originalAssignment = $assignment->fresh()->getAttributes();
        Livewire::test(EditMachine::class, ['record' => $machine->id])
            ->assertActionEnabled('delete')
            ->fillForm([
                'name' => 'Mesin bekas proses', 'type' => $type === 'cuci' ? 'pengering' : 'cuci',
                'capacity_kg' => 15, 'status' => 'offline', 'is_active' => false,
            ])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('offline', $machine->fresh()->status);
        $this->assertFalse($machine->fresh()->is_active);
        $this->assertNotSame($type, $machine->fresh()->type);

        Livewire::test(EditMachine::class, ['record' => $machine->id])
            ->callAction('delete')->assertHasNoActionErrors();
        $this->assertSoftDeleted($machine);
        $this->assertSame($originalOrder, $assignment->order->fresh()->getAttributes());
        $this->assertSame($originalAssignment, $assignment->fresh()->getAttributes());
        $this->assertSame($machine->id, $assignment->fresh()->machine->id);
        $this->assertTrue($assignment->fresh()->machine->trashed());
        $this->get(OrderResource::getUrl('edit', ['record' => $assignment->order]))->assertOk();
    }

    public static function usageSignals(): array
    {
        return [
            'washing status' => ['washing'],
            'drying status' => ['drying'],
            'current order even if status is available' => ['current_order'],
            'active assignment even if status is available' => ['assignment'],
        ];
    }

    #[DataProvider('usageSignals')]
    public function test_each_usage_signal_blocks_all_edits_and_deletion(string $signal): void
    {
        $machine = $this->machine();
        if ($signal === 'current_order') {
            $machine->update(['current_order_id' => $this->order()->id]);
        } elseif ($signal === 'assignment') {
            $this->assignment($machine, 'active');
        } else {
            $machine->update(['status' => $signal]);
        }
        $original = $machine->fresh()->getAttributes();
        $this->assertTrue($machine->fresh()->isInUse());
        $editor = Livewire::test(EditMachine::class, ['record' => $machine->id])
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsDisabled('capacity_kg')
            ->assertFormFieldIsDisabled('type')
            ->assertFormFieldIsDisabled('status')
            ->assertFormFieldIsDisabled('is_active')
            ->assertActionDisabled('delete')
            ->assertActionHidden('save');
        $editor->set('data.name', 'Perubahan terlarang')
            ->call('save')->assertHasFormErrors(['name']);
        $this->assertSame($original, $machine->fresh()->getAttributes());

        try {
            $machine->delete();
            $this->fail('Mesin terpakai harus menolak penghapusan.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('sedang digunakan', $exception->getMessage());
        }
        $this->assertNotSoftDeleted($machine);
    }

    public function test_finishing_process_allows_edit_and_delete_before_order_is_completed(): void
    {
        $machine = $this->machine();
        $order = $this->order();
        $workflow = app(LaundryMachineWorkflowService::class);
        $assignment = $workflow->startWashing($order, $machine, 45);
        $workflow->finishActiveProcessForMachine($machine);
        $this->assertFalse($machine->fresh()->isInUse());
        $this->assertNotSame('completed', $order->fresh()->status);
        Livewire::test(EditMachine::class, ['record' => $machine->id])
            ->fillForm(['name' => 'Mesin selesai proses'])
            ->call('save')->assertHasNoFormErrors();
        Livewire::test(EditMachine::class, ['record' => $machine->id])
            ->callAction('delete')->assertHasNoActionErrors();
        $this->assertSoftDeleted($machine);
        $this->assertSame('finished', $assignment->fresh()->status);
        $this->assertSame('Mesin selesai proses', $assignment->fresh()->machine->name);
    }

    public function test_stale_model_cannot_delete_machine_that_has_started_processing(): void
    {
        $machine = $this->machine()->load('activeAssignment');
        $order = $this->order();
        app(LaundryMachineWorkflowService::class)->startWashing($order, $machine, 45);
        $this->assertFalse($machine->isInUse());
        try {
            $machine->delete();
            $this->fail('Penghapusan harus mengecek data mesin terbaru.');
        } catch (\LogicException) {
            $this->assertNotSoftDeleted($machine);
            $this->assertSame($order->id, $machine->fresh()->current_order_id);
            $this->assertSame('active', $machine->fresh()->activeAssignment->status);
        }
    }

    public function test_open_delete_confirmation_cannot_delete_machine_started_by_another_user(): void
    {
        $machine = $this->machine();
        $editor = Livewire::test(EditMachine::class, ['record' => $machine->id])->mountAction('delete');
        app(LaundryMachineWorkflowService::class)->startWashing($this->order(), $machine, 45);
        $editor->callMountedAction()->assertHasNoActionErrors();
        $this->assertNotSoftDeleted($machine);
        $this->assertSame('washing', $machine->fresh()->status);
        $this->assertDatabaseCount('order_machine_assignments', 1);
    }

    public function test_deleted_machine_is_excluded_from_catalogue_order_choices_and_cached_availability(): void
    {
        $machine = $this->machine();
        $otherMachine = $this->machine(['name' => 'Mesin tersisa']);
        $insights = app(DashboardInsightService::class);
        $this->assertSame(2, $insights->getBusinessSnapshot()['available_machines']);
        $machine->delete();
        $this->assertSame(1, $insights->getBusinessSnapshot()['available_machines']);
        $this->assertSame(1, app(OrderQueueService::class)->getQueueSnapshot()['available_machines']);
        Livewire::test(ListMachines::class)
            ->assertCanNotSeeTableRecords([$machine])
            ->assertCanSeeTableRecords([$otherMachine]);
        $options = (new \ReflectionMethod(OrderResource::class, 'getAvailableMachineOptions'))->invoke(null, 'cuci');
        $this->assertArrayNotHasKey($machine->id, $options);
        $this->assertArrayHasKey($otherMachine->id, $options);

        $this->expectException(ModelNotFoundException::class);
        app(LaundryMachineWorkflowService::class)->startWashing($this->order(), $machine, 45);
    }

    public function test_new_machine_can_use_deleted_machine_name(): void
    {
        $machine = $this->machine();
        $machine->delete();
        Livewire::test(CreateMachine::class)
            ->fillForm(['name' => $machine->name, 'type' => 'cuci', 'capacity_kg' => 10,
                'status' => 'available', 'is_active' => true])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(1, Machine::where('name', $machine->name)->count());
        $this->assertSame(2, Machine::withTrashed()->where('name', $machine->name)->count());
    }

    public function test_staff_can_edit_idle_machine_but_cannot_delete_it(): void
    {
        $machine = $this->machine();
        $this->actingAs(User::factory()->staff()->create());
        Livewire::test(EditMachine::class, ['record' => $machine->id])
            ->assertActionHidden('delete')
            ->fillForm(['name' => 'Mesin diedit staf'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Mesin diedit staf', $machine->fresh()->name);
        $this->assertNotSoftDeleted($machine);
    }
}
