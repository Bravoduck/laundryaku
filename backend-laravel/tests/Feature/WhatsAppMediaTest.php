<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppHandoffService;
use App\Services\WhatsAppInboxService;
use App\Services\WhatsAppMediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['laundryaku.whatsapp_inbox.enabled' => true, 'laundryaku.whatsapp_inbox.realtime_enabled' => false,
            'laundryaku.whatsapp_outbound.url' => 'http://media-qa/send-message', 'laundryaku.whatsapp_outbound.token' => 'qa-media']);
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(['*/inbox/status' => Http::response(['state' => 'connected']),
            '*/send-media' => Http::response(['status' => 'sent', 'message_id' => 'MEDIA-SENT'])]);
    }

    public function test_original_photo_bytes_are_sent_once_with_caption_and_private_storage(): void
    {
        $user = User::factory()->staff()->create();
        $inbox = app(WhatsAppInboxService::class);
        $conversation = $inbox->open('081234567890');
        $inbox->claim($conversation, $user);
        $file = UploadedFile::fake()->image('bukti.jpg', 1600, 1200);
        $media = app(WhatsAppMediaService::class)->store($file, 'gallery');
        $this->assertSame('original', $media['quality']);
        $this->assertSame(hash_file('sha256', $file->getRealPath()), hash_file('sha256', Storage::disk('local')->path($media['path'])));
        $id = (string) Str::uuid();
        $message = $inbox->send($conversation, $user, 'Bukti pembayaran', $id, $media);
        $this->assertSame('sent', $message->status);
        $this->assertSame('image', $message->kind);
        $this->assertSame($message->id, $inbox->send($conversation, $user, 'Bukti pembayaran', $id, $media)->id);
        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($file) {
            $metadata = json_decode(base64_decode($request->header('X-Media-Data')[0]), true);

            return str_ends_with($request->url(), '/send-media') && ! isset($metadata['media']['path'])
                && $metadata['caption'] === 'Bukti pembayaran' && $metadata['media']['size'] === $file->getSize();
        });
    }

    public function test_old_avatar_endpoint_does_not_cache_a_missing_photo_and_recovers_at_full_resolution(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        $photo = UploadedFile::fake()->image('profile.jpg', 800, 800);
        $bytes = file_get_contents($photo->getRealPath());
        Http::fake(['*/inbox/avatar*' => Http::sequence()
            ->push(['status' => 'not_found'], 404)
            ->push('', 202)
            ->push($bytes, 200, ['Content-Type' => 'image/jpeg'])]);
        $this->actingAs(User::factory()->owner()->create());
        $url = route('whatsapp.avatar', $conversation);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($url)->assertOk()->assertContent($bytes);
        $this->get($url)->assertOk()->assertContent($bytes);
        Http::assertSentCount(3);
    }

    public function test_contact_label_does_not_replace_the_profile_photo_url_in_list_header_or_details(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $conversation = $inbox->open('081234567890', 'Pelanggan dengan penanda');
        $this->actingAs(User::factory()->owner()->create());
        $url = route('whatsapp.avatar', $conversation);

        $this->get('/admin/whatsapp')->assertOk()->assertSee($url, false);
        Livewire::actingAs(auth()->user())->test(WhatsAppInbox::class)
            ->call('selectConversation', $conversation->id)
            ->assertSee($url, false)->assertSee('Pelanggan dengan penanda');
    }

    public function test_audio_attachment_needs_no_text_and_is_flagged_as_voice_only_when_recorded(): void
    {
        $user = User::factory()->staff()->create();
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        $file = UploadedFile::fake()->create('suara.ogg', 20, 'audio/ogg');
        Livewire::actingAs($user)->test(WhatsAppInbox::class)->call('selectConversation', $conversation->id)->call('claim')
            ->call('prepareAttachment', 'voice', $conversation->id)->set('attachment', $file)->call('send')
            ->assertHasNoErrors()->assertSet('attachment', null)->assertDispatched('wa-message-sent');
        $message = WhatsAppMessage::first();
        $this->assertSame('audio', $message->kind);
        $this->assertTrue($message->media['voice']);
        $this->assertSame('Pesan suara', $conversation->fresh()->last_message_preview);
    }

    public function test_switching_chat_discards_attachment_and_stale_upload_cannot_send_to_another_customer(): void
    {
        $user = User::factory()->staff()->create();
        $inbox = app(WhatsAppInboxService::class);
        $first = $inbox->open('081234567890');
        $second = $inbox->open('081234567891');
        $inbox->claim($first, $user);
        $inbox->claim($second, $user);
        $component = Livewire::actingAs($user)->test(WhatsAppInbox::class)->call('selectConversation', $first->id)
            ->call('prepareAttachment', 'document', $first->id)->set('attachment', UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf'));
        $component->call('selectConversation', $second->id)->assertSet('attachment', null)
            ->set('attachment', UploadedFile::fake()->create('terlambat.pdf', 10, 'application/pdf'))
            ->call('send')->assertHasErrors('attachment');
        $this->assertDatabaseCount('whatsapp_messages', 0);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/send-media'));
    }

    public function test_download_requires_staff_or_owner_and_returns_ranges_without_public_urls(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        $media = app(WhatsAppMediaService::class)->store(UploadedFile::fake()->image('foto.png'), 'gallery');
        $message = $conversation->messages()->create(['direction' => 'inbound', 'source' => 'customer', 'kind' => 'image',
            'body' => 'Foto', 'status' => 'received', 'sent_at' => now(), 'media' => $media]);
        $url = route('whatsapp.media', $message);
        $this->get($url)->assertRedirect();
        $unauthorized = User::factory()->staff()->create();
        $unauthorized->role = 'customer';
        $this->actingAs($unauthorized)->get($url)->assertForbidden();
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner)->get($url, ['Range' => 'bytes=0-9'])->assertStatus(206)
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        config(['laundryaku.whatsapp_inbox.enabled' => false]);
        $this->get($url)->assertForbidden();
    }

    public function test_active_document_content_is_downloaded_and_never_executed_inline(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        $media = app(WhatsAppMediaService::class)->store(UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>'), 'document');
        $message = $conversation->messages()->create(['direction' => 'outbound', 'source' => 'staff', 'kind' => 'document',
            'body' => '', 'status' => 'sent', 'sent_at' => now(), 'media' => $media]);
        $response = $this->actingAs(User::factory()->staff()->create())->get(route('whatsapp.media', $message));
        $response->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
    }

    public function test_incoming_file_is_downloaded_privately_and_cached_without_leaving_partial_files(): void
    {
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        $id = (string) Str::uuid();
        $bytes = 'original incoming audio bytes';
        Storage::disk('local')->makeDirectory('whatsapp-media');
        Http::fake(function ($request, $options) use ($bytes) {
            file_put_contents($options['sink'], $bytes);

            return Http::response($bytes, 200);
        });
        $message = $conversation->messages()->create(['direction' => 'inbound', 'source' => 'customer', 'kind' => 'audio',
            'body' => 'Pesan suara', 'status' => 'received', 'sent_at' => now(),
            'media' => ['id' => $id, 'mime' => 'audio/ogg', 'name' => 'suara.ogg', 'state' => 'ready']]);
        $service = app(WhatsAppMediaService::class);
        $path = $service->localPath($message);
        $this->assertSame($bytes, file_get_contents($path));
        $this->assertSame($path, $service->localPath($message));
        $this->assertCount(1, Storage::disk('local')->files('whatsapp-media'));
        Http::assertSentCount(1);
    }

    public function test_media_enrichment_preserves_unread_and_handoff_timers_and_does_not_reply_twice(): void
    {
        $inbox = app(WhatsAppInboxService::class);
        $conversation = $inbox->open('081234567890');
        $inbox->claim($conversation, User::factory()->staff()->create());
        $media = ['id' => (string) Str::uuid(), 'kind' => 'audio', 'mime' => 'audio/ogg', 'name' => 'suara.ogg', 'state' => 'pending'];
        $event = ['type' => 'message', 'phone' => $conversation->phone, 'provider_id' => 'VOICE-1',
            'direction' => 'inbound', 'source' => 'customer', 'kind' => 'audio', 'body' => 'Pesan suara', 'media' => $media];
        $inbox->ingest($event);
        $deadline = $conversation->fresh()->human_expires_at;
        $this->travel(30)->seconds();
        $event['media']['state'] = 'ready';
        $this->assertFalse($inbox->ingest($event)['should_reply']);
        $this->assertDatabaseCount('whatsapp_messages', 1);
        $this->assertSame('ready', WhatsAppMessage::first()->media['state']);
        $this->assertTrue($deadline->equalTo($conversation->fresh()->human_expires_at));
    }

    public function test_bridge_cannot_supply_a_local_path_or_a_non_uuid_media_identifier(): void
    {
        config(['laundryaku.bridge_token' => 'bridge']);
        $data = ['type' => 'message', 'phone' => '6281234567890', 'provider_id' => 'BAD', 'direction' => 'inbound', 'body' => 'Foto',
            'media' => ['id' => '../secret', 'path' => 'private/file', 'kind' => 'image', 'mime' => 'image/jpeg', 'name' => 'a.jpg', 'state' => 'ready']];
        $this->withToken('bridge')->postJson('/api/whatsapp/inbox/events', $data)->assertUnprocessable();
        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_media_upload_in_flight_keeps_assignment_until_delivery_settles(): void
    {
        $user = User::factory()->staff()->create();
        $conversation = app(WhatsAppInboxService::class)->open('081234567890');
        app(WhatsAppInboxService::class)->claim($conversation, $user);
        $conversation->update(['human_expires_at' => now()->subSecond()]);
        $conversation->messages()->create(['direction' => 'outbound', 'source' => 'staff', 'kind' => 'video',
            'body' => '', 'status' => 'pending', 'sent_at' => now(), 'created_at' => now()->subSeconds(60),
            'media' => ['id' => (string) Str::uuid(), 'state' => 'ready']]);
        $this->assertFalse(app(WhatsAppHandoffService::class)->expireLocked($conversation));
        $this->assertSame($user->id, $conversation->fresh()->assigned_user_id);
        $this->travel(121)->seconds();
        $this->assertTrue(app(WhatsAppHandoffService::class)->expireLocked($conversation->fresh()));
    }
}
