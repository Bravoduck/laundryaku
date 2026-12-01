<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppQuickReply;
use App\Services\WhatsAppInboxService;
use App\Services\WhatsAppInteractionService;
use App\Services\WhatsAppMediaService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WhatsAppInteractionTest extends TestCase
{
    use RefreshDatabase;

    private bool $actionFails = false;

    private string $presence = 'typing';

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_inbox.enabled' => true, 'laundryaku.whatsapp_inbox.realtime_enabled' => false,
            'laundryaku.bridge_token' => 'interactions-qa', 'laundryaku.whatsapp_outbound.url' => 'http://interactions-qa/send-message',
            'laundryaku.whatsapp_outbound.token' => 'interactions-qa']);
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected', 'media_protocol' => 1, 'interaction_protocol' => 1]),
            '*/inbox/message-action' => fn () => Http::response(['status' => 'ok'], $this->actionFails ? 503 : 200),
            '*/send-message' => Http::response(['message_id' => 'SENT-REPLY']),
            '*/send-media' => Http::response(['message_id' => 'SENT-MEDIA']),
            '*/inbox/presence*' => fn () => Http::response(['state' => $this->presence], $this->presence === 'unknown' ? 503 : 200)]);
    }

    private function incoming(string $phone = '081234567890', string $id = 'CUSTOMER-1'): WhatsAppMessage
    {
        $inbox = app(WhatsAppInboxService::class);
        $result = $inbox->ingest(['type' => 'message', 'phone' => $phone, 'provider_id' => $id, 'direction' => 'inbound',
            'body' => 'Bisa diambil sore ini?', 'provider_key' => ['remoteJid' => '6281234567890@s.whatsapp.net', 'id' => $id, 'fromMe' => false]]);

        return WhatsAppMessage::findOrFail($result['message_id']);
    }

    public function test_reply_is_quoted_on_whatsapp_and_cannot_reference_another_conversation(): void
    {
        $user = User::factory()->staff()->create();
        $source = $this->incoming();
        $component = Livewire::actingAs($user)->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)
            ->call('replyTo', $source->id)->assertSet('replyMessageId', $source->id)->set('body', 'Bisa, Kak.')->call('send')->assertHasNoErrors();
        $reply = WhatsAppMessage::latest('id')->first();
        $this->assertSame($source->id, $reply->reply_to_id);
        $this->assertSame($source->provider_id, $reply->quoted['provider_id']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/send-message') && $request['quoted']['provider_id'] === 'CUSTOMER-1');
        $other = $this->incoming('081234567891', 'OTHER-1');
        $this->expectException(ModelNotFoundException::class);
        $component->call('replyTo', $other->id);
    }

    public function test_reply_to_media_keeps_quote_and_switching_chat_clears_the_reference(): void
    {
        $user = User::factory()->staff()->create();
        $source = $this->incoming();
        $other = app(WhatsAppInboxService::class)->open('081234567891');
        $component = Livewire::actingAs($user)->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)->call('replyTo', $source->id);
        $media = app(WhatsAppMediaService::class)->store(UploadedFile::fake()->image('bukti.jpg'), 'gallery');
        $reply = app(WhatsAppInboxService::class)->send($source->conversation->fresh(), $user, 'Bukti', (string) Str::uuid(), $media, $source->id);
        $this->assertSame($source->id, $reply->reply_to_id);
        Http::assertSent(function ($request) {
            if (! str_ends_with($request->url(), '/send-media')) {
                return false;
            }
            $data = json_decode(base64_decode($request->header('X-Media-Data')[0]), true);

            return $data['quoted']['provider_id'] === 'CUSTOMER-1';
        });
        $component->call('selectConversation', $other->id)->assertSet('replyMessageId', null);
    }

    public function test_incoming_reply_and_forward_markers_are_recorded_with_original_target(): void
    {
        $source = $this->incoming();
        app(WhatsAppInboxService::class)->ingest(['type' => 'message', 'phone' => '081234567890', 'provider_id' => 'CUSTOMER-2', 'direction' => 'inbound',
            'body' => 'Ini yang tadi', 'is_forwarded' => true, 'quoted' => ['provider_id' => 'CUSTOMER-1', 'body' => 'Bisa diambil sore ini?', 'name' => 'Pelanggan']]);
        $reply = WhatsAppMessage::latest('id')->first();
        $this->assertSame($source->id, $reply->reply_to_id);
        $this->assertTrue($reply->is_forwarded);
    }

    public function test_reactions_sync_per_participant_and_stale_events_cannot_resurrect_a_removed_reaction(): void
    {
        $source = $this->incoming();
        $user = User::factory()->staff()->create();
        Livewire::actingAs($user)->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)->call('reactTo', $source->id, '👍')->assertHasNoErrors();
        $this->assertSame('👍', $source->fresh()->reactions['outlet']['emoji']);
        $event = ['type' => 'reaction', 'phone' => $source->conversation->phone, 'provider_id' => $source->provider_id, 'actor' => 'customer', 'emoji' => '❤️', 'reaction_at' => 100];
        $inbox = app(WhatsAppInboxService::class);
        $inbox->ingest($event);
        $inbox->ingest([...$event, 'emoji' => '', 'reaction_at' => 200]);
        $inbox->ingest($event);
        $this->assertSame('', $source->fresh()->reactions['customer']['emoji']);
        $this->assertSame('👍', $source->fresh()->reactions['outlet']['emoji']);
        $this->assertDatabaseCount('whatsapp_messages', 1);
    }

    public function test_early_reaction_is_applied_after_provider_send_id_is_known(): void
    {
        app(WhatsAppInboxService::class)->ingest(['type' => 'reaction', 'phone' => '081234567890', 'provider_id' => 'EARLY', 'actor' => 'customer', 'emoji' => '👍', 'reaction_at' => 100]);
        $source = $this->incoming(id: 'EARLY');
        $this->assertSame('👍', $source->fresh()->reactions['customer']['emoji']);
    }

    public function test_revoked_staff_cannot_delete_even_by_calling_livewire_directly_but_owner_can(): void
    {
        $source = $this->incoming();
        $staff = User::factory()->staff()->create(['staff_permissions' => ['whatsapp.delete' => false]]);
        Livewire::actingAs($staff)->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)
            ->assertDontSee('wa-menu-delete', false)->call('requestDeleteMessage', $source->id)->assertForbidden();
        $this->assertNull($source->fresh()->deleted_at);
        Livewire::actingAs($staff)->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)->call('deleteMessage')->assertForbidden();
        $owner = User::factory()->owner()->create();
        Livewire::actingAs($owner)->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)
            ->call('requestDeleteMessage', $source->id)->call('deleteMessage')->assertHasNoErrors()->assertSee('Pesan dihapus');
        $this->assertSame($owner->id, $source->fresh()->deleted_by);
        $this->assertSame('Pesan dihapus', $source->conversation->fresh()->last_message_preview);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/inbox/message-action'));
    }

    public function test_failed_pin_does_not_claim_success_and_successful_pin_can_be_removed(): void
    {
        $source = $this->incoming();
        $user = User::factory()->staff()->create();
        $component = Livewire::actingAs($user)->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id);
        $this->actionFails = true;
        $component->call('pinMessage', $source->id)->assertHasErrors('messageAction');
        $this->assertNull($source->fresh()->pinned_until);
        $this->actionFails = false;
        $component->call('pinMessage', $source->id)->assertHasNoErrors();
        $this->assertTrue($source->fresh()->pinned_until->isFuture());
        $component->call('pinMessage', $source->id);
        $this->assertNull($source->fresh()->pinned_until);
    }

    public function test_forwarding_preserves_attachment_and_sets_native_forward_marker(): void
    {
        $source = $this->incoming();
        $media = app(WhatsAppMediaService::class)->store(UploadedFile::fake()->image('bukti.jpg'), 'gallery');
        $source->update(['kind' => 'image', 'media' => $media]);
        $target = app(WhatsAppInboxService::class)->open('081234567891');
        Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)
            ->call('prepareForward', $source->id)->set('forwardConversationId', $target->id)->call('forwardMessage')->assertHasNoErrors();
        $forward = $target->messages()->first();
        $this->assertTrue($forward->is_forwarded);
        $this->assertSame($media['id'], $forward->media['id']);
        Storage::disk('local')->assertExists($media['path']);
        Http::assertSent(function ($request) {
            if (! str_ends_with($request->url(), '/send-media')) {
                return false;
            }
            $data = json_decode(base64_decode($request->header('X-Media-Data')[0]), true);

            return $data['number'] === '6281234567891' && $data['is_forwarded'] === true;
        });
    }

    public function test_forward_cannot_take_chat_from_another_staff_member(): void
    {
        $source = $this->incoming();
        $target = app(WhatsAppInboxService::class)->open('081234567891');
        app(WhatsAppInboxService::class)->claim($target, User::factory()->staff()->create());
        Livewire::actingAs(User::factory()->owner()->create())->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)
            ->call('prepareForward', $source->id)->set('forwardConversationId', $target->id)->call('forwardMessage')->assertHasErrors('forwardPhone');
        $this->assertSame(0, $target->messages()->count());
    }

    public function test_quick_replies_can_be_added_edited_used_and_deleted_by_outlet_team(): void
    {
        $source = $this->incoming();
        $component = Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id)
            ->call('manageQuickReplies')->set('quickReplyTitle', 'Jam buka')->set('quickReplyShortcut', '/jam_buka')->set('quickReplyBody', 'Kami buka pukul 08.00–20.00.')
            ->call('saveQuickReply')->assertHasNoErrors();
        $reply = WhatsAppQuickReply::where('shortcut', 'jam_buka')->firstOrFail();
        $component->call('editQuickReply', $reply->id)->set('quickReplyBody', 'Kami buka setiap hari.')->call('saveQuickReply')->assertHasNoErrors();
        $component->set('body', '/jam')->call('useQuickReply', $reply->id)->assertSet('body', 'Kami buka setiap hari.');
        $component->call('deleteQuickReply', $reply->id);
        $this->assertDatabaseMissing('whatsapp_quick_replies', ['id' => $reply->id]);
    }

    public function test_search_covers_older_than_one_thousand_messages_and_only_selected_chat(): void
    {
        $source = $this->incoming();
        $source->update(['body' => 'referensi-arsip-unik']);
        $other = $this->incoming('081234567891', 'OTHER');
        $other->update(['body' => 'referensi-arsip-unik']);
        $rows = [];
        for ($i = 0; $i < 1050; $i++) {
            $rows[] = ['conversation_id' => $source->conversation_id, 'body' => 'Pesan berikutnya '.$i, 'direction' => 'inbound', 'source' => 'customer', 'kind' => 'text', 'status' => 'received', 'sent_at' => now()];
        }
        DB::table('whatsapp_messages')->insert($rows);
        $component = Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id);
        $results = $component->instance()->findMessages('referensi-arsip-unik');
        $this->assertSame([$source->id], array_column($results, 'id'));
        $component->call('jumpToMessage', $source->id)->assertSee('referensi-arsip-unik')->call('returnToLatest')->assertSet('messageAnchorId', null);
    }

    public function test_presence_returns_actual_gateway_state_and_clears_when_gateway_is_unavailable(): void
    {
        $source = $this->incoming();
        $component = Livewire::actingAs(User::factory()->staff()->create())->test(WhatsAppInbox::class)->call('selectConversation', $source->conversation_id);
        $this->assertSame(['id' => $source->conversation_id, 'state' => 'typing'], $component->instance()->contactPresence());
        $this->presence = 'unknown';
        $this->assertSame('unknown', $component->instance()->contactPresence()['state']);
    }

    public function test_deleting_a_message_during_dispatch_never_restores_its_preview_or_allows_retry(): void
    {
        $owner = User::factory()->owner()->create();
        $inbox = app(WhatsAppInboxService::class);
        $conversation = $inbox->open('081234567890');
        $inbox->claim($conversation, $owner);
        // Model the owner deleting an in-flight message before the provider response arrives.
        Http::swap(new Factory);
        Http::fake(['*/send-message' => function () use ($owner) {
            $pending = WhatsAppMessage::latest('id')->firstOrFail();
            app(WhatsAppInteractionService::class)->delete($pending, $owner);

            return Http::response(['message_id' => 'SENT-THEN-DELETED']);
        }]);
        $message = $inbox->send($conversation, $owner, 'Pesan yang sudah dihapus', (string) Str::uuid());
        $this->assertNotNull($message->deleted_at);
        $this->assertSame('Pesan dihapus', $conversation->fresh()->last_message_preview);
        $message->update(['status' => 'failed']);
        $this->expectException(HttpException::class);
        $inbox->retry($message, $owner);
    }
}
