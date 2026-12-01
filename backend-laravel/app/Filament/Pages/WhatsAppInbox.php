<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppQuickReply;
use App\Services\WhatsAppDeviceService;
use App\Services\WhatsAppHandoffService;
use App\Services\WhatsAppInboxRealtime;
use App\Services\WhatsAppInboxService;
use App\Services\WhatsAppInteractionService;
use App\Services\WhatsAppMediaService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class WhatsAppInbox extends Page
{
    use WithFileUploads;

    public $attachment = null;

    #[Locked]
    public string $attachmentMode = 'document';

    #[Locked]
    public ?int $attachmentConversationId = null;

    #[Locked]
    public bool $composerEnabled = false;

    #[Locked]
    public bool $canSendMedia = false;

    #[Locked]
    public ?float $attachmentDuration = null;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-oval-left-ellipsis';

    protected static ?string $navigationLabel = 'WhatsApp';

    protected static ?string $title = 'WhatsApp';

    protected static ?string $slug = 'whatsapp';

    protected static ?int $navigationSort = -1;

    protected static string $view = 'filament.pages.whatsapp-inbox';

    #[Locked]
    public ?int $selectedId = null;

    #[Locked]
    public string $clientId = '';

    public string $search = '';

    public string $filter = 'all';

    public string $body = '';

    public array $drafts = [];

    public string $phone = '';

    public string $customName = '';

    public string $contactLabel = '';

    #[Locked]
    public ?int $editingContactId = null;

    public int $messageLimit = 60;

    public bool $connectionOpen = false;

    #[Locked]
    public string $loginMethod = 'qr';

    #[Locked]
    public string $loginStep = 'number';

    public string $pairingPhone = '';

    #[Locked]
    public array $connection = ['state' => 'offline', 'phone' => null, 'qr' => null];

    #[Locked]
    public bool $logoutConfirm = false;

    #[Locked]
    public ?string $logoutPhone = null;

    #[Locked]
    public ?int $replyMessageId = null;

    #[Locked]
    public ?int $messageAnchorId = null;

    #[Locked]
    public ?int $deleteMessageId = null;

    public bool $deleteEveryone = false;

    #[Locked]
    public ?int $forwardMessageId = null;

    #[Locked]
    public ?int $forwardSourceId = null;

    #[Locked]
    public string $forwardClientId = '';

    public ?int $forwardConversationId = null;

    public string $forwardPhone = '';

    #[Locked]
    public ?int $quickReplyId = null;

    public string $quickReplyTitle = '';

    public string $quickReplyShortcut = '';

    public string $quickReplyBody = '';

    public static function canAccess(): bool
    {
        return config('laundryaku.whatsapp_inbox.enabled')
            && (auth()->user()?->hasStaffPermission('whatsapp.view') ?? false);
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function mount(): void
    {
        $this->authorizeInbox();
        $this->clientId = (string) Str::uuid();
        $this->openRequestedConversation();
        $this->refreshInbox();
    }

    private function openRequestedConversation(): void
    {
        $phone = request()->query('phone');
        if ($phone === null) {
            return;
        }

        try {
            $data = validator(['phone' => $phone], ['phone' => ['required', 'string', 'max:30']])->validate();
            $conversation = app(WhatsAppInboxService::class)->open($data['phone']);
            $this->selectConversation($conversation->id);
        } catch (ValidationException $exception) {
            Notification::make()->warning()->title('Nomor WhatsApp tidak valid')
                ->body('Percakapan tidak dapat dibuka. Pilih nomor pelanggan yang valid.')->send();
        }
    }

    private function authorizeInbox(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    private function authorizePermission(string $permission): void
    {
        $this->authorizeInbox();
        abort_unless(auth()->user()->hasStaffPermission($permission), 403);
    }

    private function active(): WhatsAppConversation
    {
        $this->authorizeInbox();

        return WhatsAppConversation::query()->findOrFail($this->selectedId);
    }

    public function refreshInbox(bool $force = false): void
    {
        $this->authorizeInbox();
        $withQr = $this->connectionOpen && auth()->user()->hasStaffPermission('whatsapp.device');
        if ($force) {
            Cache::forget('whatsapp-inbox.connection.'.(int) $withQr);
        }
        $this->connection = Cache::remember('whatsapp-inbox.connection.'.(int) $withQr, $withQr ? 1 : 5,
            fn () => app(WhatsAppInboxService::class)->connection($withQr));
    }

    public function refreshConnection(): void
    {
        $this->authorizeInbox();
        if ($this->connectionOpen) {
            $this->refreshInbox();
        }
    }

    public function realtimeSubscription(): ?array
    {
        $this->authorizeInbox();
        $this->skipRender();

        return app(WhatsAppInboxRealtime::class)->subscription(request()->getSchemeAndHttpHost(), (int) auth()->id());
    }

    public function syncInbox(): void
    {
        $this->authorizeInbox();
        // Re-render messages immediately without waiting for a device status request.
    }

    public function selectConversation(int $id): void
    {
        $this->authorizeInbox();
        // A repeated tap or delayed duplicate response must not reset an open panel.
        if ($this->selectedId === $id) {
            return;
        }
        WhatsAppConversation::query()->findOrFail($id);
        if ($this->selectedId) {
            $this->drafts[$this->selectedId] = $this->body;
        }
        $this->selectedId = $id;
        $this->replyMessageId = $this->messageAnchorId = $this->deleteMessageId = $this->forwardMessageId = null;
        $this->discardAttachment();
        $this->body = $this->drafts[$id] ?? '';
        $this->messageLimit = 60;
        $this->clientId = (string) Str::uuid();
        $this->resetValidation();
        $this->dispatch('wa-conversation-opened', inboxId: $this->getId());
    }

    public function backToList(): void
    {
        $this->discardAttachment();
        if ($this->selectedId) {
            $this->drafts[$this->selectedId] = $this->body;
        }
        $this->selectedId = null;
        $this->replyMessageId = $this->messageAnchorId = null;
    }

    public function setFilter(string $filter): void
    {
        $this->authorizeInbox();
        $this->filter = in_array($filter, ['all', 'unread', 'mine', 'needs_admin', 'closed'], true) ? $filter : 'all';
    }

    public function startConversation(): void
    {
        $this->authorizePermission('whatsapp.contacts');
        $this->validate(['phone' => ['required', 'string', 'max:30'], 'customName' => ['nullable', 'string', 'max:100']]);
        $conversation = app(WhatsAppInboxService::class)->open($this->phone, $this->customName);
        $this->selectConversation($conversation->id);
        $this->phone = $this->customName = '';
        $this->filter = 'all';
        $this->dispatch('close-modal', id: 'wa-new-conversation');
    }

    public function editContactLabel(): void
    {
        $this->authorizePermission('whatsapp.contacts');
        $conversation = $this->active();
        $this->editingContactId = $conversation->id;
        $this->contactLabel = $conversation->custom_name ?? '';
        $this->resetValidation('contactLabel');
        $this->dispatch('open-modal', id: 'wa-contact-label');
    }

    public function saveContactLabel(): void
    {
        $this->authorizePermission('whatsapp.contacts');
        $this->validate(['contactLabel' => ['nullable', 'string', 'max:100']]);
        $conversation = WhatsAppConversation::query()->findOrFail($this->editingContactId);
        app(WhatsAppInboxService::class)->setCustomName($conversation, $this->contactLabel);
        $this->editingContactId = null;
        $this->dispatch('close-modal', id: 'wa-contact-label');
        Notification::make()->title('Nama penanda disimpan')->success()->send();
    }

    public function claim(): void
    {
        app(WhatsAppInboxService::class)->claim($this->active(), auth()->user());
        $this->resetValidation();
    }

    public function release(bool $close = false): void
    {
        app(WhatsAppInboxService::class)->release($this->active(), auth()->user(), $close);
        $this->resetValidation();
        if ($close) {
            $this->backToList();
            Notification::make()->title('Percakapan ditandai selesai')->success()->send();
        }
    }

    public function extend(int $minutes): void
    {
        app(WhatsAppInboxService::class)->extend($this->active(), auth()->user(), $minutes);
        $this->resetValidation();
        Notification::make()->title($minutes === 30 ? 'Penanganan khusus aktif selama 30 menit' : 'Waktu penanganan diperpanjang 8 menit')->success()->send();
    }

    public function send(): void
    {
        $conversation = $this->active();
        $media = null;
        if ($this->attachment) {
            $this->validate(['attachment' => ['file', 'max:65536']]);
            if ($this->attachmentConversationId !== $conversation->id) {
                throw ValidationException::withMessages(['attachment' => 'Lampiran milik percakapan lain. Pilih ulang berkas.']);
            }
            if ($conversation->assigned_user_id !== auth()->id()) {
                throw ValidationException::withMessages(['attachment' => 'Ambil alih chat sebelum mengirim lampiran.']);
            }
            $media = app(WhatsAppMediaService::class)->store($this->attachment, $this->attachmentMode, $this->attachmentDuration);
        }
        try {
            $message = app(WhatsAppInboxService::class)->send($conversation, auth()->user(), $this->body, $this->clientId, $media, $this->replyMessageId);
            if ($media && ($message->media['id'] ?? null) !== $media['id']) {
                Storage::disk('local')->delete($media['path']);
            }
        } catch (\Throwable $exception) {
            if ($media) {
                Storage::disk('local')->delete($media['path']);
            }
            throw $exception;
        }
        $this->discardAttachment();
        $this->replyMessageId = $this->messageAnchorId = null;
        if ($message->status === 'sent' || in_array($message->status, ['delivered', 'read'], true)) {
            $this->body = '';
            unset($this->drafts[$conversation->id]);
        } else {
            $this->addError('body', $message->status === 'unknown'
                ? 'Status kirim belum terkonfirmasi. Periksa WhatsApp outlet sebelum mengirim pesan yang sama.'
                : 'Pesan belum terkirim. Setelah koneksi kembali, gunakan Coba lagi pada pesan.');
            $this->body = '';
        }
        $this->clientId = (string) Str::uuid();
        $this->dispatch('wa-message-sent', inboxId: $this->getId());
        Cache::forget('whatsapp-inbox.connection.0');
        $this->refreshInbox();
    }

    public function prepareAttachment(string $mode, int $conversationId, ?float $duration = null): void
    {
        $this->authorizePermission('whatsapp.media');
        $conversation = $this->active();
        abort_unless($conversation->id === $conversationId && $conversation->assigned_user_id === auth()->id(), 403);
        abort_unless(in_array($mode, ['document', 'gallery', 'audio', 'voice', 'sticker']), 422);
        abort_unless($duration === null || ($duration >= 0 && $duration <= 601), 422);
        $this->discardAttachment();
        $this->attachmentMode = $mode;
        $this->attachmentConversationId = $conversation->id;
        $this->attachmentDuration = $mode === 'voice' ? $duration : null;
    }

    public function discardAttachment(): void
    {
        $this->authorizeInbox();
        if ($this->attachment instanceof TemporaryUploadedFile) {
            $this->attachment->delete();
        }
        $this->attachment = null;
        $this->attachmentConversationId = null;
        $this->attachmentDuration = null;
        $this->resetValidation('attachment');
    }

    public function retry(int $messageId): void
    {
        $conversation = $this->active();
        $message = $conversation->messages()->findOrFail($messageId);
        app(WhatsAppInboxService::class)->retry($message, auth()->user());
    }

    public function loadEarlier(): void
    {
        $this->authorizeInbox();
        $this->messageLimit = min(1000, $this->messageLimit + 60);
    }

    public function insertReply(string $type, ?string $orderNumber = null): void
    {
        $conversation = $this->active();
        $orders = app(WhatsAppInboxService::class)->orders($conversation->phone);
        $order = $orderNumber !== null ? $orders->firstWhere('order_number', strtoupper(trim($orderNumber))) : $orders->first();
        if ($orderNumber !== null && $order === null) {
            return;
        }
        $text = match ($type) {
            'greeting' => 'Halo Kak, terima kasih sudah menghubungi Laundryaku. Ada yang bisa kami bantu?',
            'thanks' => 'Terima kasih sudah menggunakan layanan Laundryaku. Semoga harinya menyenangkan!',
            'status' => $order ? 'Halo Kak, status order '.$order->order_number.' saat ini: '.self::statusLabel($order->status).'.' : '',
            'ready' => ($ready = $orderNumber !== null ? ($order?->status === 'ready' ? $order : null) : $orders->firstWhere('status', 'ready')) ? 'Halo Kak, order '.$ready->order_number.' sudah siap diambil di outlet Laundryaku. Silakan tunjukkan Order ID saat pengambilan. Terima kasih.' : '',
            default => '',
        };
        if ($text !== '') {
            $this->body = trim($this->body) === '' ? $text : $this->body."\n".$text;
        }
        $this->dispatch('wa-focus-composer', inboxId: $this->getId());
    }

    private function selectedMessage(int $id): WhatsAppMessage
    {
        return $this->active()->messages()->with('author', 'conversation')->findOrFail($id);
    }

    public function contactPresence(): array
    {
        $conversation = $this->active();
        $this->skipRender();

        return app(WhatsAppInteractionService::class)->presence($conversation);
    }

    public function replyTo(int $id): void
    {
        $this->authorizePermission('whatsapp.reply');
        $message = $this->selectedMessage($id);
        app(WhatsAppInteractionService::class)->available($message);
        if (! $message->conversation->assigned_user_id) {
            app(WhatsAppInboxService::class)->claim($message->conversation, auth()->user());
        } elseif ($message->conversation->assigned_user_id !== auth()->id()) {
            throw ValidationException::withMessages(['messageAction' => 'Chat sedang ditangani petugas lain.']);
        }
        $this->replyMessageId = $id;
        $this->resetValidation('messageAction');
        $this->dispatch('wa-focus-composer', inboxId: $this->getId());
    }

    public function cancelReply(): void
    {
        $this->authorizeInbox();
        $this->replyMessageId = null;
    }

    public function reactTo(int $id, string $emoji): void
    {
        $message = $this->selectedMessage($id);
        $this->resetValidation('messageAction');
        if ($emoji !== '' && ($message->reactions['outlet']['emoji'] ?? '') === $emoji) {
            $emoji = '';
        }
        app(WhatsAppInteractionService::class)->react($message, auth()->user(), $emoji);
    }

    public function pinMessage(int $id): void
    {
        $this->resetValidation('messageAction');
        app(WhatsAppInteractionService::class)->pin($this->selectedMessage($id), auth()->user());
    }

    public function requestDeleteMessage(int $id): void
    {
        $this->authorizePermission('whatsapp.delete');
        $this->selectedMessage($id);
        $this->deleteMessageId = $id;
        $this->deleteEveryone = false;
        $this->resetValidation('messageAction');
        $this->dispatch('open-modal', id: 'wa-delete-message');
    }

    public function deleteMessage(): void
    {
        $this->authorizePermission('whatsapp.delete');
        abort_unless($this->deleteMessageId, 422);
        app(WhatsAppInteractionService::class)->delete($this->selectedMessage($this->deleteMessageId), auth()->user(), $this->deleteEveryone);
        if ($this->replyMessageId === $this->deleteMessageId) {
            $this->replyMessageId = null;
        }
        $this->deleteMessageId = null;
        $this->dispatch('close-modal', id: 'wa-delete-message');
        Notification::make()->success()->title('Pesan dihapus')->send();
    }

    public function prepareForward(int $id): void
    {
        $this->authorizePermission('whatsapp.forward');
        $message = $this->selectedMessage($id);
        app(WhatsAppInteractionService::class)->available($message);
        $this->forwardMessageId = $id;
        $this->forwardSourceId = $this->selectedId;
        $this->forwardClientId = (string) Str::uuid();
        $this->forwardConversationId = null;
        $this->forwardPhone = '';
        $this->resetValidation();
        $this->dispatch('open-modal', id: 'wa-forward-message');
    }

    public function forwardMessage(): void
    {
        $this->authorizePermission('whatsapp.forward');
        abort_unless($this->forwardMessageId && $this->forwardSourceId === $this->selectedId, 409);
        $this->validate(['forwardPhone' => ['nullable', 'string', 'max:30'], 'forwardConversationId' => ['nullable', 'integer']]);
        if (! $this->forwardConversationId && trim($this->forwardPhone) === '') {
            throw ValidationException::withMessages(['forwardPhone' => 'Pilih kontak atau masukkan nomor tujuan.']);
        }
        $source = $this->selectedMessage($this->forwardMessageId);
        app(WhatsAppInteractionService::class)->available($source);
        $inbox = app(WhatsAppInboxService::class);
        $target = $this->forwardConversationId ? WhatsAppConversation::query()->findOrFail($this->forwardConversationId) : $inbox->open($this->forwardPhone);
        if ($target->id === $source->conversation_id) {
            throw ValidationException::withMessages(['forwardPhone' => 'Pilih percakapan tujuan yang berbeda.']);
        }
        if ($target->assigned_user_id && $target->assigned_user_id !== auth()->id()) {
            throw ValidationException::withMessages(['forwardPhone' => 'Percakapan tujuan sedang ditangani petugas lain.']);
        }
        $media = $source->media;
        if ($source->kind !== 'text') {
            $path = app(WhatsAppMediaService::class)->localPath($source);
            if (! $media || ! $path || ($media['state'] ?? '') !== 'ready') {
                throw ValidationException::withMessages(['forwardPhone' => 'Lampiran belum tersedia untuk diteruskan.']);
            }
            $media['path'] = 'whatsapp-media/'.$media['id'].'.bin';
        }
        if (! $target->assigned_user_id) {
            $inbox->claim($target, auth()->user());
        }
        $message = $inbox->send($target->fresh(), auth()->user(), $source->body, $this->forwardClientId, $media, null, true);
        $this->forwardMessageId = null;
        $this->dispatch('close-modal', id: 'wa-forward-message');
        if (in_array($message->status, ['sent', 'delivered', 'read'], true)) {
            Notification::make()->success()->title('Pesan diteruskan ke '.$target->display_name)->send();
        } else {
            Notification::make()->warning()->title('Pesan belum terkonfirmasi')->body('Periksa percakapan tujuan sebelum mengirim ulang.')->send();
        }
    }

    public function findMessages(string $query): array
    {
        $conversation = $this->active();
        $this->skipRender();
        $query = mb_substr(trim($query), 0, 100);
        if ($query === '') {
            return [];
        }
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);

        return $conversation->messages()->whereNull('deleted_at')->where(function ($q) use ($escaped): void {
            $q->where('body', 'like', '%'.$escaped.'%')->orWhere('media->name', 'like', '%'.$escaped.'%');
        })->latest('id')->limit(100)->get()->map(fn ($message) => [
            'id' => $message->id, 'text' => mb_substr($message->summary, 0, 200),
            'time' => $message->sent_at->format('d/m/Y H:i'), 'outbound' => $message->direction === 'outbound',
        ])->all();
    }

    public function jumpToMessage(int $id): void
    {
        $this->selectedMessage($id);
        $this->messageAnchorId = $id;
        $this->messageLimit = 60;
        $this->dispatch('wa-jump-message', inboxId: $this->getId(), messageId: $id);
    }

    public function returnToLatest(): void
    {
        $this->active();
        $this->messageAnchorId = null;
        $this->messageLimit = 60;
        $this->dispatch('wa-message-sent', inboxId: $this->getId());
    }

    public function manageQuickReplies(): void
    {
        $this->editQuickReply();
        $this->dispatch('open-modal', id: 'wa-manage-replies');
    }

    public function editQuickReply(?int $id = null): void
    {
        $this->authorizePermission('whatsapp.quick_replies');
        $reply = $id ? WhatsAppQuickReply::query()->findOrFail($id) : null;
        $this->quickReplyId = $reply?->id;
        $this->quickReplyTitle = $reply?->title ?? '';
        $this->quickReplyShortcut = $reply?->shortcut ?? '';
        $this->quickReplyBody = $reply?->body ?? '';
        $this->resetValidation();
    }

    public function saveQuickReply(): void
    {
        $this->authorizePermission('whatsapp.quick_replies');
        $this->quickReplyTitle = trim($this->quickReplyTitle);
        $this->quickReplyShortcut = strtolower(ltrim(trim($this->quickReplyShortcut), '/'));
        $this->quickReplyBody = trim($this->quickReplyBody);
        $this->validate([
            'quickReplyTitle' => ['required', 'string', 'max:80'],
            'quickReplyShortcut' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/', Rule::unique('whatsapp_quick_replies', 'shortcut')->ignore($this->quickReplyId)],
            'quickReplyBody' => ['required', 'string', 'max:4000'],
        ]);
        if (! $this->quickReplyId && WhatsAppQuickReply::query()->count() >= 50) {
            throw ValidationException::withMessages(['quickReplyTitle' => 'Maksimal 50 balasan cepat. Edit atau hapus salah satu terlebih dahulu.']);
        }
        $reply = $this->quickReplyId ? WhatsAppQuickReply::query()->findOrFail($this->quickReplyId) : new WhatsAppQuickReply;
        $reply->fill(['title' => $this->quickReplyTitle, 'shortcut' => $this->quickReplyShortcut, 'body' => $this->quickReplyBody])->save();
        $this->editQuickReply();
        Notification::make()->success()->title('Balasan cepat disimpan')->send();
    }

    public function deleteQuickReply(int $id): void
    {
        $this->authorizePermission('whatsapp.quick_replies');
        WhatsAppQuickReply::query()->findOrFail($id)->delete();
        if ($this->quickReplyId === $id) {
            $this->editQuickReply();
        }
    }

    public function useQuickReply(int $id): void
    {
        $this->active();
        $reply = WhatsAppQuickReply::query()->findOrFail($id);
        $this->body = preg_match('/^\/[a-z0-9_-]*$/i', trim($this->body)) || trim($this->body) === ''
            ? $reply->body : $this->body."\n".$reply->body;
        $this->dispatch('wa-focus-composer', inboxId: $this->getId());
    }

    public function showConnection(): void
    {
        $this->authorizePermission('whatsapp.device');
        $this->connectionOpen = true;
        $this->cancelLogout();
        Cache::forget('whatsapp-inbox.connection.1');
        $this->refreshInbox();
        $this->dispatch('open-modal', id: 'wa-connection');
    }

    public function closeConnection(): void
    {
        $this->authorizeInbox();
        $this->connectionOpen = false;
        $this->connection['qr'] = null;
        $this->cancelLogout();
        $this->skipRender();
    }

    public function connectDevice(): void
    {
        $this->loginMethod = 'qr';
        $this->manageDevice('connect');
    }

    public function showPhoneLogin(): void
    {
        $this->authorizePermission('whatsapp.device');
        $this->loginMethod = 'phone';
        $this->loginStep = 'number';
        $this->resetValidation();
    }

    public function showQrLogin(): void
    {
        $this->authorizePermission('whatsapp.device');
        $this->loginMethod = 'qr';
        if (in_array($this->connection['state'], ['pairing_code', 'code_expired'], true)) {
            $this->manageDevice('reconnect');
        }
    }

    public function requestPairingCode(): void
    {
        $this->authorizePermission('whatsapp.device');
        $this->validate(['pairingPhone' => ['required', 'string', 'max:30']]);
        $this->loginMethod = 'phone';
        try {
            $phone = app(WhatsAppInboxService::class)->normalizePhone($this->pairingPhone);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['pairingPhone' => 'Masukkan nomor WhatsApp Indonesia yang valid, contoh 081234567890.']);
        }
        $result = app(WhatsAppDeviceService::class)->control('pair', auth()->user(), null, $phone);
        $this->loginStep = 'code';
        $this->pairingPhone = '+'.$phone;
        $this->refreshInbox(true);
        $this->connection = [...$this->connection, 'state' => $result['state'] ?? 'pairing_code',
            'pairing_code' => $result['pairing_code'] ?? null, 'pairing_phone' => $phone,
            'pairing_expires_at' => $result['pairing_expires_at'] ?? null];
    }

    public function reconnectDevice(): void
    {
        $this->manageDevice('reconnect');
    }

    public function requestLogout(): void
    {
        $this->authorizePermission('whatsapp.device');
        $this->refreshInbox(true);
        $this->resetValidation('device');
        $this->logoutPhone = $this->connection['phone'];
        $this->logoutConfirm = true;
    }

    public function cancelLogout(): void
    {
        $this->authorizeInbox();
        $this->logoutConfirm = false;
        $this->logoutPhone = null;
        $this->resetValidation('device');
    }

    public function logoutDevice(): void
    {
        $this->authorizeInbox();
        abort_unless($this->logoutConfirm, 409);
        $this->manageDevice('logout');
    }

    private function manageDevice(string $action): void
    {
        $this->authorizePermission('whatsapp.device');
        $this->resetValidation('device');
        try {
            app(WhatsAppDeviceService::class)->control($action, auth()->user(), $this->logoutPhone);
            $this->cancelLogout();
            $this->refreshInbox(true);
            Notification::make()->success()->title(match ($action) {
                'logout' => 'Perangkat WhatsApp berhasil logout',
                'reconnect' => 'Koneksi sedang dipulihkan',
                default => 'Koneksi WhatsApp sedang disiapkan',
            })->send();
        } catch (ValidationException $exception) {
            $this->refreshInbox(true);
            throw $exception;
        }
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu antrean', 'pending_verification' => 'Menunggu validasi',
            'picked_up' => 'Sudah diterima', 'washing' => 'Sedang dicuci', 'drying' => 'Sedang dikeringkan',
            'ironing' => 'Sedang disetrika', 'ready' => 'Siap diambil', 'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan', default => 'Belum tersedia',
        };
    }

    protected function getViewData(): array
    {
        $this->authorizeInbox();
        $inbox = app(WhatsAppInboxService::class);
        $handoff = app(WhatsAppHandoffService::class);
        $handoff->maintain();
        $active = $this->selectedId ? WhatsAppConversation::query()->with('assignee')->find($this->selectedId) : null;
        $canReply = auth()->user()->hasStaffPermission('whatsapp.reply');
        $this->canSendMedia = auth()->user()->hasStaffPermission('whatsapp.media');
        $this->composerEnabled = $active?->assigned_user_id === auth()->id() && $canReply;
        $messages = $active ? $active->messages()->with('author', 'replyTarget')->latest('id')->limit($this->messageLimit)->get()->reverse()->values() : collect();
        if ($active && $this->messageAnchorId) {
            // If the anchor is too old (more than 30 new messages after it), the latest messages
            // would be excluded. Clear the anchor to return to latest instead of showing stale content.
            $latestId = $active->messages()->max('id');
            if ($latestId && $latestId > $this->messageAnchorId + 30) {
                $this->messageAnchorId = null;
            }
        }
        if ($active && $this->messageAnchorId) {
            $messages = $active->messages()->with('author', 'replyTarget')->where('id', '<=', $this->messageAnchorId)->latest('id')->limit($this->messageLimit)->get()->reverse()
                ->concat($active->messages()->with('author', 'replyTarget')->where('id', '>', $this->messageAnchorId)->oldest('id')->get())->values();
        }
        if ($active && $messages->isNotEmpty()) {
            $inbox->markRead($active, $messages->last()->id);
        }

        return [
            'conversations' => $inbox->conversations(mb_substr($this->search, 0, 100), $this->filter, auth()->user()),
            'active' => $active, 'messages' => $messages,
            'orders' => $active ? $inbox->orders($active->phone) : collect(),
            'hasEarlier' => $active && $messages->isNotEmpty() && $active->messages()->where('id', '<', $messages->first()->id)->exists(),
            'mine' => $this->composerEnabled, 'canReply' => $canReply,
            'canMedia' => $this->canSendMedia,
            'canDevice' => auth()->user()->hasStaffPermission('whatsapp.device'),
            'canContacts' => auth()->user()->hasStaffPermission('whatsapp.contacts'),
            'canDelete' => auth()->user()->hasStaffPermission('whatsapp.delete'),
            'canInteract' => auth()->user()->hasStaffPermission('whatsapp.interact'),
            'canForward' => auth()->user()->hasStaffPermission('whatsapp.forward'),
            'canManageReplies' => auth()->user()->hasStaffPermission('whatsapp.quick_replies'),
            'handoff' => $active ? $handoff->state($active) : null,
            'handoffService' => $handoff,
            'replyPreview' => $this->replyMessageId ? $active?->messages()->with('author', 'conversation')->find($this->replyMessageId) : null,
            'pinnedMessages' => $active ? $active->messages()->whereNull('deleted_at')->where('pinned_until', '>', now())->latest('id')->limit(3)->get() : collect(),
            'quickReplies' => WhatsAppQuickReply::query()->orderBy('id')->get(),
            'forwardContacts' => $this->forwardMessageId ? WhatsAppConversation::query()->where('id', '!=', $this->selectedId)->orderByDesc('last_message_at')->limit(100)->get() : collect(),
            'deleteTarget' => $this->deleteMessageId ? $active?->messages()->find($this->deleteMessageId) : null,
        ];
    }
}
