<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderQueueService;
use App\Services\WhatsAppInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrderIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_inbox.enabled' => true, 'laundryaku.whatsapp_inbox.realtime_enabled' => false]);
    }

    private function order(string $number, array $overrides = []): Order
    {
        return Order::query()->create(array_merge([
            'order_number' => $number,
            'customer_name' => 'Pelanggan',
            'customer_phone' => '6281234567890',
            'status' => 'ready',
            'queue_date' => '2026-10-08',
            'queue_number' => 1,
            'queued_at' => '2026-10-08 09:00:00',
        ], $overrides));
    }

    public function test_admin_links_and_record_binding_use_order_id(): void
    {
        $order = $this->order('ORD-ABC123');
        $url = OrderResource::getUrl('edit', ['record' => $order]);

        $this->assertStringEndsWith('/admin/orders/ORD-ABC123/edit', $url);
        $this->assertSame($order->id, OrderResource::resolveRecordRouteBinding($order->order_number)?->id);
        $this->assertNull(OrderResource::resolveRecordRouteBinding((string) $order->id));

        foreach ([User::factory()->owner()->create(), User::factory()->staff()->create()] as $user) {
            $response = $this->actingAs($user)->get($url);
            $user->isOwner() ? $response->assertOk()->assertSee('ORD-ABC123') : $response->assertForbidden();
            $detailsUrl = OrderResource::getOrderDetailsUrl($order);
            $this->get($detailsUrl)->assertOk()->assertSee('ORD-ABC123');
            $this->get('/admin/orders/'.$order->id.'/edit')->assertNotFound();
            $this->get('/admin/orders/ORD-ABSENT/edit')->assertNotFound();
            $this->get('/admin/orders')->assertOk()->assertSee($detailsUrl, false);
        }
    }

    public function test_order_id_routes_still_require_admin_access(): void
    {
        $order = $this->order('ORD-ABC123');
        $url = OrderResource::getUrl('edit', ['record' => $order]);
        $this->get($url)->assertRedirect('/admin/login');
        $user = User::factory()->staff()->create();
        $user->role = 'guest';
        $this->actingAs($user)->get($url)->assertForbidden();
    }

    public function test_editing_one_of_two_orders_on_the_same_phone_keeps_the_other_order_untouched(): void
    {
        $first = $this->order('ORD-ABC123', ['notes' => 'Order pertama']);
        $second = $this->order('ORD-DEF456', ['notes' => 'Order kedua']);
        Livewire::actingAs(User::factory()->owner()->create())->test(EditOrder::class, ['record' => $first->getRouteKey()])
            ->assertFormSet(['order_number' => $first->order_number])
            ->fillForm(['notes' => 'Catatan diperbarui', 'order_number' => $second->order_number, 'change_reason' => 'Koreksi catatan pelanggan'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('Catatan diperbarui', $first->fresh()->notes);
        $this->assertSame('ORD-ABC123', $first->fresh()->order_number);
        $this->assertSame('Order kedua', $second->fresh()->notes);
    }

    public function test_order_id_search_does_not_match_an_unrelated_queue_number(): void
    {
        $wanted = $this->order('ORD-ABC123');
        $unrelated = $this->order('ORD-DEF456', ['queue_number' => 123]);

        Livewire::actingAs(User::factory()->staff()->create())->test(ListOrders::class)
            ->searchTable('ORD-ABC123')->assertCanSeeTableRecords([$wanted])->assertCanNotSeeTableRecords([$unrelated]);
    }

    public function test_full_queue_label_search_also_checks_the_date(): void
    {
        $wanted = $this->order('ORD-ABC123');
        $otherDay = $this->order('ORD-DEF456', ['queue_date' => '2026-10-07']);

        Livewire::actingAs(User::factory()->staff()->create())->test(ListOrders::class)
            ->searchTable('20261008-001')->assertCanSeeTableRecords([$wanted])->assertCanNotSeeTableRecords([$otherDay]);
    }

    public function test_legacy_phone_formats_have_the_same_order_identity_in_inbox_and_customer_lookup(): void
    {
        $queue = app(OrderQueueService::class);
        foreach (['6281234567890', '+6281234567890', '081234567890', '81234567890'] as $index => $phone) {
            $order = $this->order('ORD-PHN00'.$index, ['customer_phone' => $phone]);
            $lookup = $queue->lookupCustomerStatusData(strtolower($order->order_number), sender: '6281234567890@s.whatsapp.net');
            $this->assertTrue($lookup['found']);
            $this->assertSame($order->order_number, $lookup['data']['order_number']);
        }

        $this->assertCount(4, app(WhatsAppInboxService::class)->orders('+62 812-3456-7890'));
        $this->assertCount(4, $queue->lookupCustomerStatusData(sender: '6281234567890')['data']['orders']);
        $this->assertSame('', $queue->normalizePhone('08'));
        $this->assertSame('', $queue->normalizePhone('8'));
        $this->assertFalse($queue->lookupCustomerStatusData('ORD-PHN000', sender: '08')['found']);
    }

    public function test_api_uses_exact_order_id_and_checks_the_senders_phone(): void
    {
        $wanted = $this->order('ORD-ABC123');
        $foreign = $this->order('ORD-DEF456', ['customer_phone' => '6281234567899']);
        $this->withToken('test-bridge')->postJson('/api/orders/queue-status', [
            'order_number' => ' ord-abc123 ', 'sender' => '6281234567890@s.whatsapp.net',
        ])->assertOk()->assertJsonPath('data.order_number', $wanted->order_number)
            ->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.customer_phone');

        foreach ([$foreign->order_number, (string) $wanted->id, 'ORD-ABSENT'] as $number) {
            $this->postJson('/api/orders/queue-status', [
                'order_number' => $number, 'sender' => '6281234567890@s.whatsapp.net',
            ])->assertOk()->assertJsonPath('found', false)->assertJsonPath('data', null);
        }
    }

    public function test_recent_orders_are_bounded_and_stably_sorted_even_when_created_at_is_equal(): void
    {
        $orders = collect();
        for ($index = 0; $index < 7; $index++) {
            $orders->push($this->order('ORD-REC00'.$index, ['created_at' => '2026-10-08 09:00:00']));
        }
        $recent = app(WhatsAppInboxService::class)->orders('6281234567890');
        $this->assertSame($orders->reverse()->take(5)->pluck('order_number')->all(), $recent->pluck('order_number')->all());
        $lookup = app(OrderQueueService::class)->lookupCustomerStatusData($orders->first()->order_number, sender: '6281234567890');
        $this->assertTrue($lookup['found']);
        $this->assertSame($orders->first()->order_number, $lookup['data']['order_number']);
    }

    public function test_whatsapp_detail_links_and_quick_replies_select_the_exact_order_id(): void
    {
        $first = $this->order('ORD-ABC123');
        $second = $this->order('ORD-DEF456', ['status' => 'completed']);
        $foreign = $this->order('ORD-FRN999', ['customer_phone' => '6281234567899']);
        $conversation = app(WhatsAppInboxService::class)->open('6281234567890');
        $component = Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSee(OrderResource::getUrl('view', ['record' => $first]), false)
            ->assertSee(OrderResource::getUrl('view', ['record' => $second]), false)
            ->call('insertReply', 'status', $second->order_number);
        $this->assertStringContainsString('ORD-DEF456', $component->get('body'));
        $this->assertStringNotContainsString('ORD-ABC123', $component->get('body'));

        $component->set('body', '')->call('insertReply', 'ready', $second->order_number)->assertSet('body', '');
        $component->call('insertReply', 'ready', $foreign->order_number)->assertSet('body', '');
        $component->call('insertReply', 'status', (string) $first->id)->assertSet('body', '');
        $component->call('insertReply', 'ready', $first->order_number);
        $this->assertStringContainsString('ORD-ABC123', $component->get('body'));
    }
}
