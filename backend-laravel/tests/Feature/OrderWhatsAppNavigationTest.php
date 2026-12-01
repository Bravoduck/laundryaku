<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\Order;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class OrderWhatsAppNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_inbox.enabled' => true,
            'laundryaku.whatsapp_inbox.realtime_enabled' => false,
            'laundryaku.whatsapp_outbound.token' => 'qa-outbound']);
        Http::fake(['*/inbox/status' => Http::response(['state' => 'online'])]);
    }

    public function test_order_number_links_open_the_internal_inbox_in_the_same_tab(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $component = Livewire::test(ListOrders::class);
        $column = $component->instance()->getTable()->getColumn('customer_phone');
        foreach (['081234567890', '+62 812-3456-7890', '81234567890', '6281234567890@s.whatsapp.net'] as $phone) {
            $column->record(new Order(['customer_phone' => $phone]));
            $this->assertSame(WhatsAppInbox::getUrl(['phone' => '6281234567890']), $column->getUrl());
            $this->assertFalse($column->shouldOpenUrlInNewTab());
        }
        foreach (['', '123', '120363000@g.us'] as $phone) {
            $column->record(new Order(['customer_phone' => $phone]));
            $this->assertNull($column->getUrl());
        }
        config(['laundryaku.whatsapp_inbox.enabled' => false]);
        $column->record(new Order(['customer_phone' => '081234567890']));
        $this->assertNull($column->getUrl());
        $this->assertDatabaseCount('whatsapp_conversations', 0);
    }

    public function test_owner_and_staff_links_select_existing_chat_and_preserve_contact_history(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890', 'Kontak keluarga');
        $conversation->update(['is_closed' => true, 'needs_admin' => true]);
        $conversation->messages()->create(['direction' => 'inbound', 'source' => 'customer',
            'body' => 'Riwayat pelanggan terpilih', 'status' => 'received', 'sent_at' => now()]);
        app(WhatsAppInboxService::class)->open('081234567899', 'Pelanggan lain');

        foreach ([User::factory()->owner()->create(), User::factory()->staff()->create()] as $user) {
            Livewire::actingAs($user)->withQueryParams(['phone' => '6281234567890'])
                ->test(WhatsAppInbox::class)->assertSet('selectedId', $conversation->id)
                ->assertSee('Kontak keluarga')->assertSee('Riwayat pelanggan terpilih')->assertSet('body', '');
        }
        $this->assertDatabaseCount('whatsapp_conversations', 2);
        $this->assertDatabaseCount('whatsapp_messages', 1);
        $this->assertTrue($conversation->fresh()->is_closed);
        $this->assertTrue($conversation->fresh()->needs_admin);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/send-message'));
    }

    public function test_new_number_creates_one_chat_and_reload_reuses_it_even_when_offline(): void
    {
        Http::fake(['*/inbox/status' => Http::response(['state' => 'offline'])]);
        $this->actingAs(User::factory()->staff()->create());
        foreach (['081234567890', '+62 812-3456-7890', '81234567890'] as $phone) {
            $component = Livewire::withQueryParams(['phone' => $phone])->test(WhatsAppInbox::class);
            $conversation = WhatsAppConversation::query()->sole();
            $component->assertSet('selectedId', $conversation->id)->assertSee('+6281234567890');
            $this->assertSame('6281234567890', $conversation->phone);
            $this->assertNull($conversation->custom_name);
        }
        $this->assertDatabaseCount('whatsapp_messages', 0);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/send-message'));
    }

    public function test_invalid_phone_parameters_leave_the_inbox_usable_without_creating_contacts(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        foreach (['', 'invalid', '123', str_repeat('1', 31), ['6281234567890']] as $phone) {
            Livewire::withQueryParams(['phone' => $phone])->test(WhatsAppInbox::class)
                ->assertSet('selectedId', null)->assertNotified('Nomor WhatsApp tidak valid');
        }
        Livewire::withQueryParams([])->test(WhatsAppInbox::class)->assertSet('selectedId', null);
        $this->assertDatabaseCount('whatsapp_conversations', 0);
    }

    public function test_internal_links_require_login_and_inbox_permissions(): void
    {
        $url = WhatsAppInbox::getUrl(['phone' => '6281234567890']);
        $this->get($url)->assertRedirect('/admin/login');
        $user = User::factory()->staff()->create();
        $user->role = 'guest';
        $this->actingAs($user)->get($url)->assertForbidden();
        config(['laundryaku.whatsapp_inbox.enabled' => false]);
        $this->actingAs(User::factory()->owner()->create())->get($url)->assertForbidden();
        $this->assertDatabaseCount('whatsapp_conversations', 0);
    }

    public function test_chat_opened_from_order_sends_to_the_selected_number_via_internal_gateway(): void
    {
        Http::fake(['*/inbox/status' => Http::response(['state' => 'online']),
            '*/send-message' => Http::response(['status' => 'sent', 'message_id' => 'ORDER-CHAT-SENT'])]);
        $other = app(WhatsAppInboxService::class)->open('081234567899');
        Livewire::actingAs(User::factory()->staff()->create())->withQueryParams(['phone' => '6281234567890'])
            ->test(WhatsAppInbox::class)->call('claim')->set('body', 'Halo, pesanan Anda sudah siap.')
            ->call('send')->assertHasNoErrors();

        $message = WhatsAppMessage::query()->sole();
        $this->assertSame('6281234567890', $message->conversation->phone);
        $this->assertSame('sent', $message->status);
        $this->assertSame(0, $other->messages()->count());
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/send-message')
            && $request['number'] === '6281234567890'
            && $request['text'] === 'Halo, pesanan Anda sudah siap.');
    }
}
