<?php

namespace Tests\Feature;

use App\Filament\Resources\MachineResource\Pages\ListMachines;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderAdditionalFee;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Services\DashboardInsightService;
use App\Services\LaundryMachineWorkflowService;
use App\Services\OrderDeletionService;
use App\Services\PaymentStatusService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderAccessTest extends TestCase
{
    use RefreshDatabase;

    private function order(array $attributes = []): Order
    {
        return Order::create(array_merge([
            'order_number' => Order::generateUniqueOrderNumber(),
            'customer_name' => 'Pelanggan Uji', 'customer_phone' => '6281234567890',
            'status' => 'pending', 'total_amount' => 16000, 'subtotal' => 16000,
            'queue_date' => now()->toDateString(), 'queued_at' => now(), 'queue_number' => 1,
        ], $attributes));
    }

    public function test_staff_can_read_search_filter_and_open_order_details(): void
    {
        $order = $this->order(['notes' => 'Catatan pelanggan']);
        $other = $this->order(['status' => 'completed']);
        $this->actingAs(User::factory()->staff()->create());

        $url = OrderResource::getUrl('view', ['record' => $order]);
        $this->assertSame($url, OrderResource::getOrderDetailsUrl($order));
        $this->get('/admin/orders')->assertOk()->assertSee($url, false)->assertSee('Tambah Order Laundry');
        $this->get($url)->assertOk()->assertSee('Detail Order Laundry')->assertSee('Catatan pelanggan');
        Livewire::test(ListOrders::class)->assertActionVisible('create')
            ->searchTable($order->order_number)->assertCanSeeTableRecords([$order])->assertCanNotSeeTableRecords([$other])
            ->searchTable('')->filterTable('status', 'completed')
            ->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$order]);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionHidden('edit')->assertActionHidden('delete')->assertSee('Catatan pelanggan');
    }

    public function test_staff_cannot_edit_using_direct_routes_or_livewire(): void
    {
        $order = $this->order();
        $this->actingAs(User::factory()->staff()->create());
        $this->get(OrderResource::getUrl('create'))->assertOk();
        $this->get(OrderResource::getUrl('edit', ['record' => $order]))->assertForbidden();
        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])->assertForbidden();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_staff_can_create_order_with_server_calculated_price_and_queue(): void
    {
        $service = Service::create([
            'name' => 'Cuci Kering Kiloan', 'category' => 'kiloan', 'price_per_kg' => 8000,
            'price_per_item' => 0, 'is_active' => true,
        ]);
        $this->actingAs(User::factory()->staff()->create());
        Livewire::test(CreateOrder::class)->fillForm([
            'customer_name' => 'Pelanggan Baru', 'customer_phone' => '081234567890',
            'service_id' => $service->id, 'weight_kg' => 2, 'item_quantity' => 0,
            'subtotal' => 1, 'total_amount' => 1,
        ])->call('create')->assertHasNoFormErrors()->assertRedirect(OrderResource::getUrl('index'));

        $order = Order::query()->sole();
        $this->assertSame('Pelanggan Baru', $order->customer_name);
        $this->assertSame('6281234567890', $order->customer_phone);
        $this->assertSame(16000.0, (float) $order->subtotal);
        $this->assertSame(16000.0, (float) $order->total_amount);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame('pending', $order->status);
        $this->assertNotEmpty($order->order_number);
        $this->assertGreaterThan(0, $order->queue_number);
        $this->assertNotNull($order->queued_at);
        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk();
        $this->get(OrderResource::getUrl('edit', ['record' => $order]))->assertForbidden();
    }

    public static function writeActions(): array
    {
        return array_map(fn (string $action): array => [$action], [
            'delete', 'mark_paid', 'correct_payment', 'cancel_order', 'reopen_order',
        ]);
    }

    #[DataProvider('writeActions')]
    public function test_staff_cannot_invoke_any_order_write_action(string $action): void
    {
        $order = $this->order();
        $original = $order->fresh()->getAttributes();
        $this->actingAs(User::factory()->staff()->create());
        Livewire::test(ListOrders::class)->assertTableActionHidden($action, $order)
            ->call('mountTableAction', $action, (string) $order->id)->call('callMountedTableAction');
        $this->assertSame($original, $order->fresh()->getAttributes());
        $this->assertDatabaseCount('payment_status_audits', 0);
        $this->assertDatabaseCount('order_machine_assignments', 0);
    }

    public function test_staff_is_rejected_by_payment_and_delete_services_before_any_write(): void
    {
        $order = $this->order();
        $staff = User::factory()->staff()->create();
        foreach ([
            fn () => app(PaymentStatusService::class)->markPaid($order, $staff, 'Cash'),
            fn () => app(OrderDeletionService::class)->delete($order, $staff),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Staff must be rejected before writing order data.');
            } catch (AuthorizationException) {
                $this->assertDatabaseHas('orders', ['id' => $order->id, 'payment_status' => 'unpaid']);
            }
        }
        $this->assertDatabaseCount('payment_status_audits', 0);
    }

    public static function deleteLocations(): array
    {
        return [['list'], ['edit'], ['view']];
    }

    #[DataProvider('deleteLocations')]
    public function test_owner_can_delete_from_list_edit_and_detail(string $location): void
    {
        $order = $this->order(['status' => 'completed']);
        $other = $this->order();
        $this->actingAs(User::factory()->owner()->create());
        if ($location === 'list') {
            Livewire::test(ListOrders::class)->assertTableActionVisible('delete', $order)
                ->callTableAction('delete', $order)->assertNotified('Order berhasil dihapus');
        } else {
            Livewire::test($location === 'edit' ? EditOrder::class : ViewOrder::class, ['record' => $order->getRouteKey()])
                ->callAction('delete')->assertRedirect(OrderResource::getUrl('index'))->assertNotified('Order berhasil dihapus');
        }
        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('orders', ['id' => $other->id]);
        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertNotFound();
    }

    public function test_deleting_active_paid_order_releases_machine_removes_children_and_refreshes_dashboard(): void
    {
        $owner = User::factory()->owner()->create();
        $order = $this->order();
        $other = $this->order();
        $machine = Machine::create(['name' => 'Mesin Uji', 'type' => 'cuci', 'capacity_kg' => 10,
            'status' => 'available', 'is_active' => true]);
        $assignment = app(LaundryMachineWorkflowService::class)->startWashing($order, $machine, 30);
        app(PaymentStatusService::class)->markPaid($order, $owner, 'Cash');
        OrderItem::create(['order_id' => $order->id, 'item_name' => 'Baju', 'quantity' => 1, 'unit_price' => 16000, 'line_total' => 16000]);
        OrderAdditionalFee::create(['order_id' => $order->id, 'fee_name' => 'Jemput', 'fee_type' => 'fixed', 'unit_amount' => 2000, 'calculated_total' => 2000]);
        $insights = app(DashboardInsightService::class);
        $insights->getBusinessSnapshot();
        $insights->getOperationsSnapshot();

        app(OrderDeletionService::class)->delete($order, $owner);

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('order_machine_assignments', ['id' => $assignment->id]);
        $this->assertDatabaseMissing('order_items', ['order_id' => $order->id]);
        $this->assertDatabaseMissing('order_additional_fees', ['order_id' => $order->id]);
        $this->assertDatabaseMissing('payment_status_audits', ['order_id' => $order->id]);
        $this->assertSame('available', $machine->fresh()->status);
        $this->assertNull($machine->fresh()->current_order_id);
        $this->assertNull($machine->fresh()->estimated_finish_time);
        $this->assertDatabaseHas('orders', ['id' => $other->id]);
        $this->assertSame(0, $insights->getOperationsSnapshot()['processing']);
        $this->assertSame(16000.0, $insights->getBusinessSnapshot()['orders_today_value']);
    }

    public function test_staff_can_finish_an_order_machine_without_full_edit_access(): void
    {
        $order = $this->order();
        $machine = Machine::create(['name' => 'Mesin Uji', 'type' => 'cuci', 'capacity_kg' => 10,
            'status' => 'available', 'is_active' => true]);
        $assignment = app(LaundryMachineWorkflowService::class)->startWashing($order, $machine, 30);
        $this->actingAs(User::factory()->staff()->create());
        Livewire::test(ListMachines::class)->assertTableActionVisible('finish_process', $machine)
            ->call('mountTableAction', 'finish_process', (string) $machine->id)->call('callMountedTableAction');
        $this->assertSame('finished', $assignment->fresh()->status);
        $this->assertSame('washing', $order->fresh()->status);
        $this->assertFalse(auth()->user()->can('update', $order));
    }

    public function test_guest_and_unrecognized_roles_cannot_read_or_delete_orders(): void
    {
        $order = $this->order();
        $url = OrderResource::getUrl('view', ['record' => $order]);
        $this->get($url)->assertRedirect('/admin/login');
        $user = User::factory()->staff()->create();
        $user->role = 'guest';
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->assertFalse($user->can('delete', $order));
    }
}
