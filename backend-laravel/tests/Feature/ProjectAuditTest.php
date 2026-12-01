<?php

namespace Tests\Feature;

use App\Filament\Resources\AdditionalFeeResource\Pages\CreateAdditionalFee;
use App\Filament\Resources\AdditionalFeeResource\Pages\EditAdditionalFee;
use App\Filament\Resources\KnowledgeBaseResource\Pages\CreateKnowledgeBase;
use App\Filament\Resources\KnowledgeBaseResource\Pages\EditKnowledgeBase;
use App\Filament\Resources\MachineResource\Pages\EditMachine;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OutletSettingResource\Pages\EditOutletSetting;
use App\Filament\Resources\PromoResource\Pages\CreatePromo;
use App\Filament\Resources\PromoResource\Pages\EditPromo;
use App\Filament\Resources\ServiceResource\Pages\CreateService;
use App\Filament\Resources\ServiceResource\Pages\EditService;
use App\Models\AdditionalFee;
use App\Models\KnowledgeBase;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OutletSetting;
use App\Models\Promo;
use App\Models\Service;
use App\Models\User;
use App\Services\CustomerAnswerService;
use App\Services\KnowledgeBaseSyncService;
use App\Services\LaundryChatbotService;
use App\Services\LaundryMachineWorkflowService;
use App\Services\OrderQueueService;
use App\Services\PaymentStatusService;
use App\Services\WhatsAppOutboundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class ProjectAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->owner()->create());
        $outbound = Mockery::mock(WhatsAppOutboundService::class);
        $outbound->shouldReceive('sendReadyNotification')->andReturn(false);
        $this->app->instance(WhatsAppOutboundService::class, $outbound);
    }

    private function order(array $extra = []): Order
    {
        return Order::create(app(OrderQueueService::class)->prepareOrderData(array_merge([
            'order_number' => Order::generateUniqueOrderNumber(), 'customer_name' => 'Penguji',
            'customer_phone' => '081234567890', 'status' => 'pending',
        ], $extra)));
    }

    private function machine(string $type = 'cuci'): Machine
    {
        return Machine::create(['name' => 'Mesin pengujian', 'type' => $type, 'capacity_kg' => 10,
            'status' => 'available', 'is_active' => true]);
    }

    public function test_full_machine_workflow_releases_machines_and_updates_customer_status(): void
    {
        $order = $this->order();
        $wash = $this->machine();
        $dry = $this->machine('pengering');
        $workflow = app(LaundryMachineWorkflowService::class);
        $workflow->startWashing($order, $wash, 45);
        $this->assertSame('washing', $order->fresh()->status);
        $this->assertSame($order->id, $wash->fresh()->current_order_id);
        $workflow->finishActiveProcessForMachine($wash);
        $this->assertSame('available', $wash->fresh()->status);
        $this->assertNull($wash->fresh()->current_order_id);
        $workflow->startDrying($order, $dry, 35);
        $workflow->finishActiveProcessForOrder($order, 'drying');
        $this->assertSame('ironing', $order->fresh()->status);
        $this->assertSame('available', $dry->fresh()->status);
        $workflow->markReady($order);
        $reply = app(LaundryChatbotService::class)->getReply($order->order_number, ['sender' => '6281234567890@s.whatsapp.net']);
        $this->assertStringContainsString('siap diambil', $reply['answer']);
        $this->assertSame(0.0, (float) $reply['score']);
        app(PaymentStatusService::class)->markPaid($order, auth()->user(), 'Cash');
        $workflow->completeOrder($order);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->completed_at);
        $this->assertDatabaseCount('order_machine_assignments', 2);
    }

    public function test_invalid_or_stale_operational_transitions_do_not_skip_stages(): void
    {
        $workflow = app(LaundryMachineWorkflowService::class);
        $order = $this->order();
        foreach (['moveToIroning', 'markReady', 'completeOrder'] as $method) {
            try {
                $workflow->$method($order);
                $this->fail('Transisi seharusnya ditolak: '.$method);
            } catch (\RuntimeException) {
                $this->assertSame('pending', $order->fresh()->status);
            }
        }
        $wash = $this->machine();
        $workflow->startWashing($order, $wash, 45);
        try {
            $workflow->startWashing($this->order(), $wash, 45);
            $this->fail('Mesin tidak boleh dipakai dua order.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('order_machine_assignments', 1);
        }
    }

    public function test_ironing_only_service_can_skip_washing_without_skipping_ready_stage(): void
    {
        $service = Service::create(['name' => 'Setrika Saja', 'category' => 'Setrika', 'price_per_kg' => 5000, 'is_active' => true]);
        $order = $this->order(['service_id' => $service->id]);
        $workflow = app(LaundryMachineWorkflowService::class);
        $this->assertFalse($workflow->canStartWashing($order));
        $this->assertTrue($workflow->canMoveToIroning($order));
        $workflow->moveToIroning($order);
        $workflow->markReady($order);
        $this->assertSame('ready', $order->fresh()->status);
        $this->assertDatabaseCount('order_machine_assignments', 0);
    }

    public function test_loaded_operational_rows_do_not_query_assignments_per_action(): void
    {
        $order = $this->order()->load(['service', 'activeMachineAssignment.machine', 'latestMachineAssignment.machine']);
        $machine = $this->machine()->load('activeAssignment');
        $workflow = app(LaundryMachineWorkflowService::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $workflow->getOperationalStageLabel($order);
        $workflow->getOperationalStageColor($order);
        $workflow->canStartWashing($order);
        $workflow->canMoveToIroning($order);
        $workflow->canMarkReady($order);
        $workflow->canFinishMachineProcess($machine);
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_stale_machine_form_cannot_free_an_occupied_machine(): void
    {
        $machine = $this->machine();
        $editor = Livewire::test(EditMachine::class, ['record' => $machine->id]);
        $order = $this->order();
        app(LaundryMachineWorkflowService::class)->startWashing($order, $machine, 45);
        $editor->fillForm(['name' => 'Nama baru', 'status' => 'available', 'type' => 'pengering', 'is_active' => false])
            ->call('save')->assertHasFormErrors(['name']);
        $fresh = $machine->fresh();
        $this->assertSame('Mesin pengujian', $fresh->name);
        $this->assertSame('washing', $fresh->status);
        $this->assertSame('cuci', $fresh->type);
        $this->assertTrue($fresh->is_active);
        $this->assertSame($order->id, $fresh->current_order_id);
        $this->assertNotNull($fresh->estimated_finish_time);
    }

    public function test_stale_processing_machine_form_cannot_restart_finished_assignment(): void
    {
        $machine = $this->machine();
        app(LaundryMachineWorkflowService::class)->startWashing($this->order(), $machine, 45);
        $editor = Livewire::test(EditMachine::class, ['record' => $machine->id]);
        app(LaundryMachineWorkflowService::class)->finishActiveProcessForMachine($machine);
        $editor->call('save')->assertHasFormErrors(['status']);
        $this->assertSame('available', $machine->fresh()->status);
    }

    public function test_machine_with_active_assignment_cannot_be_deleted(): void
    {
        $machine = $this->machine();
        app(LaundryMachineWorkflowService::class)->startWashing($this->order(), $machine, 45);
        $this->expectException(\LogicException::class);
        $machine->fresh()->delete();
    }

    public function test_legacy_manual_machine_can_finish_without_changing_an_order(): void
    {
        $machine = $this->machine();
        $machine->update(['status' => 'washing', 'estimated_finish_time' => now()->addMinutes(15)]);
        $workflow = app(LaundryMachineWorkflowService::class);
        $this->assertTrue($workflow->canFinishMachineProcess($machine));
        $workflow->finishUnassignedProcess($machine);
        $this->assertSame('available', $machine->fresh()->status);
        $this->assertNull($machine->fresh()->estimated_finish_time);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_stale_manual_finish_cannot_release_machine_now_assigned_to_order(): void
    {
        $machine = $this->machine();
        app(LaundryMachineWorkflowService::class)->startWashing($this->order(), $machine, 45);
        $this->expectException(\RuntimeException::class);
        app(LaundryMachineWorkflowService::class)->finishUnassignedProcess($machine);
    }

    public function test_stale_order_edit_keeps_current_operational_status_and_order_id(): void
    {
        $order = $this->order();
        $editor = Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()]);
        app(LaundryMachineWorkflowService::class)->startWashing($order, $this->machine(), 45);
        $editor->fillForm(['customer_name' => 'Nama diperbarui', 'status' => 'pending', 'order_number' => 'ORD-FAKE00', 'change_reason' => 'Koreksi identitas'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('washing', $order->fresh()->status);
        $this->assertSame($order->order_number, $order->fresh()->order_number);
    }

    public function test_outlet_saved_through_dashboard_immediately_changes_public_answers(): void
    {
        $setting = OutletSetting::current();
        // Warm the cache before updating through the real form.
        $answers = app(CustomerAnswerService::class);
        $answers->resolve('location', '', '');
        Livewire::test(EditOutletSetting::class, ['record' => $setting->id])->fillForm([
            'business_name' => 'Outlet Pengujian', 'address' => 'Jalan Pengujian 123',
            'benchmark_location' => 'Samping taman', 'phone_number' => '081299998888',
            'weekly_hours.monday.opens_at' => '09:00', 'weekly_hours.monday.closes_at' => '21:00',
            'weekly_hours.saturday.opens_at' => '10:00', 'weekly_hours.saturday.closes_at' => '17:00',
            'payment_methods' => ['QRIS'], 'bank_account_number' => '999000111222',
        ])->call('save')->assertHasNoFormErrors();
        $this->assertStringContainsString('Jalan Pengujian 123', $answers->resolve('location', '', ''));
        $this->assertStringContainsString('Samping taman', $answers->resolve('location', '', ''));
        $this->assertStringContainsString('21:00', $answers->resolve('hours', '', ''));
        $this->assertStringContainsString('Sabtu: 10:00 - 17:00', $answers->resolve('hours', '', ''));
        $this->assertStringContainsString('081299998888', $answers->resolve('contact', '', ''));
        $payment = $answers->resolve('payment', '', '');
        $this->assertStringContainsString('QRIS', $payment);
        $this->assertStringNotContainsString('999000111222', $payment);
        $this->assertStringNotContainsString('tunai', $payment);
    }

    public function test_master_forms_reject_negative_prices_invalid_discounts_and_date_ranges(): void
    {
        Livewire::test(CreateService::class)->fillForm(['name' => 'Invalid', 'category' => 'Reguler', 'price_per_kg' => -1, 'price_per_item' => -1])
            ->call('create')->assertHasFormErrors(['price_per_kg', 'price_per_item']);
        Livewire::test(CreatePromo::class)->fillForm(['name' => 'Invalid', 'discount_percent' => 101,
            'min_order_weight' => -1, 'min_order_items' => 1.5, 'start_date' => '2026-10-03', 'end_date' => '2026-10-02'])
            ->call('create')->assertHasFormErrors(['discount_percent', 'min_order_weight', 'min_order_items', 'end_date']);
        Livewire::test(CreateAdditionalFee::class)->fillForm(['name' => 'Invalid', 'fee_type' => 'fixed', 'amount' => -1])
            ->call('create')->assertHasFormErrors(['amount']);
        $this->assertDatabaseCount('services', 0);
        $this->assertDatabaseCount('promos', 0);
        $this->assertDatabaseCount('additional_fees', 0);
    }

    public function test_valid_master_updates_are_reflected_in_public_chatbot_sources(): void
    {
        Livewire::test(CreateService::class)->fillForm(['name' => 'Cuci Reguler', 'category' => 'Reguler', 'price_per_kg' => 7000, 'price_per_item' => 0])
            ->call('create')->assertHasNoFormErrors();
        $service = Service::query()->sole();
        Livewire::test(EditService::class, ['record' => $service->id])
            ->fillForm(['price_per_kg' => 8500])->call('save')->assertHasNoFormErrors();
        Livewire::test(CreatePromo::class)->fillForm(['name' => 'Promo baru', 'discount_percent' => 10, 'end_date' => now()->addDays(5)->toDateString()])
            ->call('create')->assertHasNoFormErrors();
        $promo = Promo::query()->sole();
        Livewire::test(EditPromo::class, ['record' => $promo->id])
            ->fillForm(['discount_percent' => 20])->call('save')->assertHasNoFormErrors();
        Livewire::test(CreateAdditionalFee::class)->fillForm(['name' => 'Tambahan baru', 'fee_type' => 'fixed', 'amount' => 1500])
            ->call('create')->assertHasNoFormErrors();
        $fee = AdditionalFee::query()->sole();
        Livewire::test(EditAdditionalFee::class, ['record' => $fee->id])
            ->fillForm(['amount' => 2500])->call('save')->assertHasNoFormErrors();
        $answers = app(CustomerAnswerService::class);
        $this->assertStringContainsString('Rp 8.500/kg', $answers->resolve('prices', 'harga reguler', ''));
        $this->assertStringContainsString('20%', $answers->resolve('promos', '', ''));
        $this->assertStringContainsString('Rp 2.500', $answers->resolve('fees', '', ''));
        foreach ([$service, $promo, $fee] as $record) {
            $record->update(['is_active' => false]);
        }
        $this->assertStringNotContainsString('Cuci Reguler', $answers->resolve('prices', '', ''));
        $this->assertStringNotContainsString('Promo baru', $answers->resolve('promos', '', ''));
        $this->assertStringNotContainsString('Tambahan baru', $answers->resolve('fees', '', ''));
    }

    public function test_knowledge_form_preserves_aliases_and_visibility_in_sync_payload(): void
    {
        Livewire::test(CreateKnowledgeBase::class)->fillForm([
            'question' => 'Bagaimana menghubungi petugas laundry?', 'answer' => 'Kontak dari data outlet.',
            'category' => 'lokasi', 'canonical_key' => 'contact-audit', 'aliases' => ['nomor admin', 'bicara manusia'],
            'response_key' => 'contact', 'is_public' => true, 'is_active' => true, 'needs_review' => false,
        ])->call('create')->assertHasNoFormErrors();
        $faq = KnowledgeBase::query()->sole();
        $sync = app(KnowledgeBaseSyncService::class);
        $this->assertSame(['nomor admin', 'bicara manusia'], $sync->buildActiveSnapshot()[0]['aliases']);
        Livewire::test(EditKnowledgeBase::class, ['record' => $faq->id])
            ->fillForm(['needs_review' => true])->call('save')->assertHasNoFormErrors();
        $this->assertSame([], $sync->buildActiveSnapshot());
    }

    public function test_staff_can_create_order_with_correct_price_and_fee_snapshots(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $service = Service::create(['name' => 'Cuci Reguler', 'category' => 'Reguler', 'price_per_kg' => 7000, 'price_per_item' => 0, 'is_active' => true]);
        Livewire::test(CreateOrder::class)->fillForm(['customer_name' => 'Penguji', 'customer_phone' => '081234567890',
            'service_id' => $service->id, 'weight_kg' => 3, 'item_quantity' => 0])->call('create')->assertHasNoFormErrors();
        $order = Order::query()->sole();
        $this->assertSame(21000.0, (float) $order->total_amount);
        $this->assertSame('6281234567890', $order->customer_phone);
        $this->assertSame('unpaid', $order->payment_status);
    }

    public function test_animal_context_does_not_whitelist_insults_elsewhere_in_message(): void
    {
        foreach (['anjing kamu laundry bau', 'selimut bau, dasar anjing', 'bulu anjing, anjing lu', 'gooblook', 'g.o.b.l.o.k', 'k0nt0l', 'g*bl*k', 'k*nt*l'] as $message) {
            $this->assertSame('moderation', app(LaundryChatbotService::class)->getReply($message)['response_type'], $message);
        }
    }

    public function test_note_edits_preserve_agreed_prices_after_master_price_change(): void
    {
        $service = Service::create(['name' => 'Cuci Reguler', 'category' => 'Reguler', 'price_per_kg' => 7000, 'price_per_item' => 0, 'is_active' => true]);
        $order = $this->order(['service_id' => $service->id, 'weight_kg' => 3, 'subtotal' => 21000, 'total_amount' => 21000]);
        $service->update(['price_per_kg' => 9000]);
        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])->fillForm(['notes' => 'Catatan baru', 'change_reason' => 'Koreksi instruksi pelanggan'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(21000.0, (float) $order->fresh()->total_amount);
        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])->fillForm(['weight_kg' => 4, 'change_reason' => 'Koreksi timbang'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(28000.0, (float) $order->fresh()->total_amount);
    }

    public function test_paid_order_bill_cannot_change_without_payment_correction(): void
    {
        $service = Service::create(['name' => 'Cuci Reguler', 'category' => 'Reguler', 'price_per_kg' => 7000, 'price_per_item' => 0, 'is_active' => true]);
        $order = $this->order(['service_id' => $service->id, 'weight_kg' => 3, 'subtotal' => 21000, 'total_amount' => 21000]);
        app(PaymentStatusService::class)->markPaid($order, auth()->user(), 'Cash');
        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])->fillForm(['weight_kg' => 4, 'change_reason' => 'Koreksi timbang'])
            ->call('save')->assertHasFormErrors(['service_id']);
        $this->assertSame(21000.0, (float) $order->fresh()->total_amount);
        $this->assertSame(3.0, (float) $order->fresh()->weight_kg);
    }

    public function test_legacy_fee_snapshot_can_be_saved_and_edited_again(): void
    {
        $order = $this->order(['additional_fee_total' => 2000, 'total_amount' => 2000]);
        foreach (['Catatan pertama', 'Catatan kedua'] as $note) {
            Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])->fillForm(['notes' => $note, 'change_reason' => 'Koreksi catatan owner'])
                ->call('save')->assertHasNoFormErrors();
        }
        $this->assertSame(2000.0, (float) $order->fresh()->total_amount);
        $this->assertSame(2000.0, (float) $order->fresh()->additional_fee_total);
        $this->assertCount(1, $order->fresh()->additionalFees);
    }

    public function test_expired_promo_is_not_applied_to_new_orders(): void
    {
        $service = Service::create(['name' => 'Cuci Reguler', 'category' => 'Reguler', 'price_per_kg' => 7000, 'price_per_item' => 0, 'is_active' => true]);
        $promo = Promo::create(['name' => 'Promo kedaluwarsa', 'discount_percent' => 50, 'is_active' => true, 'end_date' => now()->subDay()]);
        $data = OrderResource::normalizeFormData(['service_id' => $service->id, 'weight_kg' => 3, 'promo_id' => $promo->id]);
        $this->assertSame(0.0, (float) $data['discount_amount']);
        $this->assertSame(21000.0, (float) $data['total_amount']);
    }

    public function test_resource_routes_follow_owner_and_staff_read_access(): void
    {
        $owner = auth()->user();
        $staff = User::factory()->staff()->create();
        foreach ([$owner, $staff] as $user) {
            $this->actingAs($user);
            foreach (['/admin', '/admin/orders', '/admin/machines'] as $url) {
                $this->get($url)->assertOk();
            }
            $this->get('/admin/orders/create')->assertOk();
            foreach (['services', 'additional-fees', 'promos', 'knowledge-bases'] as $resource) {
                foreach (['', '/create'] as $suffix) {
                    $response = $this->get('/admin/'.$resource.$suffix);
                    ($user->isOwner() || ($resource !== 'knowledge-bases' && $suffix === ''))
                        ? $response->assertOk()
                        : $response->assertForbidden();
                }
            }
            $this->get('/admin/outlet-settings')->assertOk();
            foreach (['chatbot-lab', 'machines/create'] as $resource) {
                $response = $this->get('/admin/'.$resource);
                $user->isOwner() ? $response->assertOk() : $response->assertForbidden();
            }
        }
    }
}
