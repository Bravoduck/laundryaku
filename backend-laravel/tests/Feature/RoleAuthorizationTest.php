<?php

namespace Tests\Feature;

use App\Models\AdditionalFee;
use App\Models\Machine;
use App\Models\Order;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_and_staff_can_access_admin_panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertTrue(User::factory()->owner()->make()->canAccessPanel(Filament::getCurrentPanel()));
        $this->assertTrue(User::factory()->staff()->make()->canAccessPanel(Filament::getCurrentPanel()));
        $this->assertFalse((new User(['role' => 'guest']))->canAccessPanel(Filament::getCurrentPanel()));
    }

    public function test_staff_can_read_orders_and_operate_machines_and_read_master_data(): void
    {
        $staff = User::factory()->staff()->create();
        $order = new Order;
        $machine = new Machine;

        $this->assertTrue($staff->can('viewAny', Order::class));
        $this->assertTrue($staff->can('view', $order));
        $this->assertTrue($staff->can('create', Order::class));
        $this->assertFalse($staff->can('update', $order));
        $this->assertTrue($staff->can('update', $machine));
        $this->assertFalse($staff->can('markPaid', $order));
        $this->assertFalse($staff->can('correctPayment', $order));
        $this->assertFalse($staff->can('delete', $order));
        $this->assertTrue($staff->can('viewAny', AdditionalFee::class));
        $this->assertFalse($staff->can('create', AdditionalFee::class));
        $this->assertFalse($staff->can('update', new AdditionalFee));
        $this->assertFalse($staff->can('delete', new AdditionalFee));

        $this->actingAs($staff)->get('/admin/orders')->assertOk();
        $this->actingAs($staff)->get('/admin/additional-fees')->assertOk();
    }

    public function test_owner_can_manage_master_data_and_correct_payments(): void
    {
        $owner = User::factory()->owner()->create();
        $order = new Order;

        $this->assertTrue($owner->can('viewAny', AdditionalFee::class));
        $this->assertTrue($owner->can('create', AdditionalFee::class));
        $this->assertTrue($owner->can('correctPayment', $order));
        $this->assertTrue($owner->can('create', Order::class));
        $this->assertTrue($owner->can('update', $order));
        $this->assertTrue($owner->can('delete', $order));
    }
}
