<?php

namespace Tests\Feature;

use App\Filament\Resources\MachineResource\Pages\ListMachines;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OutletSettingResource\Pages\ListOutletSettings;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderMachineAssignment;
use App\Models\OutletSetting;
use App\Models\User;
use App\Services\DashboardInsightService;
use App\Services\PaymentStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AdminFreshnessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->owner()->create());
        // Exercise real cache behavior with the test database and array cache.
        $this->app->instance('env', 'local');
    }

    private function order(): Order
    {
        return Order::query()->create([
            'order_number' => Order::generateUniqueOrderNumber(),
            'customer_name' => 'Penguji UX',
            'customer_phone' => '081234567890',
            'status' => 'pending',
            'total_amount' => 12000,
        ]);
    }

    public function test_new_and_updated_orders_immediately_refresh_cached_dashboard_totals(): void
    {
        $insights = app(DashboardInsightService::class);
        $this->assertSame(0, $insights->getBusinessSnapshot()['active_orders']);
        $this->assertSame(0, $insights->getOperationsSnapshot()['waiting']);

        $order = $this->order();
        $this->assertSame(1, $insights->getBusinessSnapshot()['active_orders']);
        $this->assertSame(1, $insights->getOperationsSnapshot()['waiting']);

        $order->update(['status' => 'ready', 'total_amount' => 15000]);
        $this->assertSame(0, $insights->getOperationsSnapshot()['waiting']);
        $this->assertSame(1, $insights->getOperationsSnapshot()['ready']);
        $this->assertSame(15000.0, $insights->getBusinessSnapshot()['orders_today_value']);

        $order->delete();
        $this->assertSame(0, $insights->getBusinessSnapshot()['active_orders']);
        $this->assertSame(0, $insights->getOperationsSnapshot()['ready']);
    }

    public function test_payment_changes_clear_cached_unpaid_count_even_with_query_builder_updates(): void
    {
        $order = $this->order();
        $insights = app(DashboardInsightService::class);
        $payments = app(PaymentStatusService::class);
        $this->assertSame(1, $insights->getOperationsSnapshot()['unpaid_active']);

        $payments->markPaid($order, auth()->user(), 'Cash');
        $this->assertSame(0, $insights->getOperationsSnapshot()['unpaid_active']);

        $payments->correct($order, auth()->user(), Order::PAYMENT_UNPAID, 'Koreksi pengujian');
        $this->assertSame(1, $insights->getOperationsSnapshot()['unpaid_active']);
    }

    public function test_machine_and_assignment_changes_clear_cached_estimates(): void
    {
        $order = $this->order();
        $machine = Machine::query()->create([
            'name' => 'Mesin UX', 'type' => 'cuci', 'capacity_kg' => 10,
            'status' => 'available', 'is_active' => true,
        ]);
        $insights = app(DashboardInsightService::class);
        $this->assertSame(1, $insights->getBusinessSnapshot()['available_machines']);
        $this->assertSame(0, $insights->getBusinessSnapshot()['overdue_machines']);

        $machine->update(['status' => 'washing', 'estimated_finish_time' => now()->addHour()]);
        $this->assertSame(0, $insights->getBusinessSnapshot()['available_machines']);
        $assignment = OrderMachineAssignment::query()->create([
            'order_id' => $order->id, 'machine_id' => $machine->id,
            'process_type' => 'washing', 'status' => 'active',
            'started_at' => now()->subHour(), 'estimated_finish_at' => now()->subMinute(),
        ]);
        $this->assertSame(1, $insights->getBusinessSnapshot()['overdue_machines']);
        $assignment->update(['estimated_finish_at' => now()->addHour()]);
        $this->assertSame(0, $insights->getBusinessSnapshot()['overdue_machines']);
    }

    public function test_cached_dashboard_reuses_queries_and_expires_time_sensitive_estimates(): void
    {
        Machine::query()->create([
            'name' => 'Mesin timer', 'type' => 'cuci', 'capacity_kg' => 10,
            'status' => 'washing', 'is_active' => true,
            'estimated_finish_time' => now()->addSeconds(5),
        ]);
        $insights = app(DashboardInsightService::class);
        $this->assertSame(0, $insights->getBusinessSnapshot()['overdue_machines']);
        $this->assertTrue(Cache::has('dashboard.business_snapshot.'.now()->toDateString()));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $insights->getBusinessSnapshot();
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        $this->travel(16)->seconds();
        $this->assertSame(1, $insights->getBusinessSnapshot()['overdue_machines']);
    }

    public function test_operational_tables_poll_when_visible_and_pause_during_action_forms(): void
    {
        $order = $this->order();
        $orders = Livewire::test(ListOrders::class);
        $this->assertSame('30s.visible', $orders->instance()->getTable()->getPollingInterval());
        $orders->mountTableAction('mark_paid', $order);
        $this->assertNull($orders->instance()->getTable()->getPollingInterval());
        $orders->unmountTableAction();
        $this->assertSame('30s.visible', $orders->instance()->getTable()->getPollingInterval());

        $machines = Livewire::test(ListMachines::class);
        $this->assertSame('30s.visible', $machines->instance()->getTable()->getPollingInterval());

    }

    public function test_outlet_summary_refresh_preserves_unsaved_form_changes(): void
    {
        $outlet = OutletSetting::current();
        $outlets = Livewire::test(ListOutletSettings::class)
            ->assertSeeHtml('wire:poll.60s.visible')
            ->set('data.business_name', 'Perubahan belum disimpan')
            ->call('$refresh')
            ->assertFormSet(['business_name' => 'Perubahan belum disimpan']);
        $this->assertSame($outlet->business_name, $outlet->fresh()->business_name);
    }
}
