<footer class="wa-composer {{ !$mine ? 'is-locked' : '' }}" data-connected="{{ $connection['state'] === 'connected' ? 'true' : 'false' }}"
    x-on:dragover.prevent x-on:drop.prevent="if ($event.dataTransfer.files[0]) attachFile($event.dataTransfer.files[0], /^(image|video)\//.test($event.dataTransfer.files[0].type) ? 'gallery' : 'document')">
    @if ($mine || ($active->assigned_user_id && auth()->user()->isOwner()) || ($active->needs_admin && (auth()->user()->isOwner() || $active->followup_user_id === auth()->id())))
        <div class="wa-composer-tools"><button type="button" class="wa-link-button wa-complete" wire:click="release(true)" wire:loading.attr="disabled" wire:target="release,send" :disabled="busyComposer() || recording"><x-heroicon-o-check-circle />Tandai selesai</button></div>
    @endif
    @if ($connection['state'] !== 'connected')<div class="wa-offline-hint"><x-heroicon-o-signal-slash /><span>Koneksi belum tersedia. Anda tetap bisa menyiapkan draf.</span></div>@endif
    @if ($connection['state'] === 'connected' && ($connection['media_supported'] ?? null) === false)<div class="wa-offline-hint"><x-heroicon-o-arrow-path /><span>Pesan teks tersedia. Layanan media perlu dimuat ulang oleh pengelola aplikasi.</span></div>@endif
    @if ($replyPreview && !$replyPreview->deleted_at)
        <div class="wa-reply-preview"><x-heroicon-o-arrow-uturn-left /><div><strong>{{ $replyPreview->direction === 'inbound' ? $active->display_name : ($replyPreview->author?->name ?: 'WhatsApp outlet') }}</strong><span>{{ \Illuminate\Support\Str::limit($replyPreview->summary, 150) }}</span></div><button type="button" class="wa-icon-button" wire:click="cancelReply" aria-label="Batalkan balasan"><x-heroicon-o-x-mark /></button></div>
    @endif
    <div class="wa-attachment-preview" x-show="attachmentName" x-cloak x-transition.opacity.duration.150ms>
        <button type="button" class="wa-icon-button wa-preview-close" x-on:click="removeAttachment()" aria-label="Hapus lampiran" :disabled="sending"><x-heroicon-o-x-mark /></button>
        <div class="wa-preview-visual">
            <template x-if="attachmentKind === 'image'"><img :src="previewUrl" alt="Pratinjau foto" /></template>
            <template x-if="attachmentKind === 'video'"><video :src="previewUrl" controls playsinline preload="metadata" aria-label="Pratinjau video"></video></template>
            <template x-if="attachmentKind === 'audio' || attachmentKind === 'voice'"><audio :src="previewUrl" controls preload="metadata" aria-label="Pratinjau pesan suara"></audio></template>
            <template x-if="attachmentKind === 'document'"><span class="wa-preview-document"><x-heroicon-o-document-text /></span></template>
        </div>
        <div class="wa-preview-info"><strong x-text="attachmentName"></strong><span x-text="formatSize(attachmentSize)"></span><span class="wa-original-quality" x-show="attachmentKind === 'image' || attachmentKind === 'video'"><span>HD</span>Kualitas asli</span></div>
        <div class="wa-upload-progress" x-show="uploading" role="status"><span x-text="'Mengunggah… ' + uploadProgress + '%'"></span><progress max="100" :value="uploadProgress"></progress></div>
    </div>
    <input type="file" x-ref="documentInput" class="wa-file-input" tabindex="-1" aria-hidden="true" x-on:change="attachFile($el.files[0], 'document')" />
    <input type="file" x-ref="galleryInput" class="wa-file-input" tabindex="-1" aria-hidden="true" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/webm" x-on:change="attachFile($el.files[0], 'gallery')" />
    <input type="file" x-ref="audioInput" class="wa-file-input" tabindex="-1" aria-hidden="true" accept="audio/*" x-on:change="attachFile($el.files[0], 'audio')" />
    <input type="file" x-ref="stickerInput" class="wa-file-input" tabindex="-1" aria-hidden="true" accept="image/webp" x-on:change="attachFile($el.files[0], 'sticker')" />
    <form x-on:submit.prevent="sendComposer()" class="wa-compose-form" wire:key="wa-composer-{{ $active->id }}">
        <div class="wa-attach-control" x-show="!recording && $wire.canSendMedia">
            <button type="button" class="wa-icon-button wa-attach-button" x-on:click="attachmentsOpen = !attachmentsOpen; repliesOpen = false" :aria-expanded="attachmentsOpen" aria-controls="wa-attachment-menu" aria-label="Lampirkan berkas" title="Lampirkan berkas" @disabled(!$mine) :disabled="!canReply() || !mediaAvailable() || busyComposer()"><x-heroicon-o-plus /></button>
            <div id="wa-attachment-menu" class="wa-attachment-menu" x-show="attachmentsOpen" x-cloak x-transition.origin.bottom.left.duration.150ms x-on:click.outside="attachmentsOpen = false" x-on:keydown.escape.stop="attachmentsOpen = false; $el.previousElementSibling.focus()">
                <button type="button" x-on:click="chooseFile('document')"><x-heroicon-s-document-text class="is-document" /><span>Dokumen<small>PDF, Word, Excel, dan berkas lainnya</small></span></button>
                <button type="button" x-on:click="chooseFile('gallery')"><x-heroicon-s-photo class="is-gallery" /><span>Foto & video<small>Kirim dengan kualitas asli</small></span><span class="wa-menu-hd">HD</span></button>
                <button type="button" x-on:click="chooseFile('audio')"><x-heroicon-s-musical-note class="is-audio" /><span>Audio<small>Musik atau rekaman dari perangkat</small></span></button>
                <button type="button" x-on:click="chooseFile('sticker')"><x-heroicon-o-face-smile /><span>Stiker<small>WebP, maksimal 512 × 512 piksel</small></span></button>
            </div>
        </div>
        <div class="wa-quick-replies" x-show="!recording">
            <button type="button" class="wa-icon-button wa-quick-button" x-on:click="repliesOpen = !repliesOpen; attachmentsOpen = false" :aria-expanded="repliesOpen" aria-controls="wa-replies" aria-label="Balasan cepat" title="Balasan cepat"><x-heroicon-o-chat-bubble-left-ellipsis /></button>
            <div id="wa-replies" class="wa-replies-menu" x-show="repliesOpen" x-cloak x-transition.origin.bottom.left.duration.150ms x-on:click.outside="repliesOpen = false">
                <div class="wa-replies-heading"><span>Balasan cepat</span>@if ($canManageReplies)<button type="button" wire:click="manageQuickReplies" x-on:click="repliesOpen = false" aria-label="Edit balasan cepat" title="Kelola balasan cepat"><x-heroicon-o-pencil-square />Edit</button>@endif</div>
                <div class="wa-replies-options">
                    @foreach ($quickReplies as $reply)<button type="button" wire:key="wa-quick-reply-{{ $reply->id }}" wire:click="useQuickReply({{ $reply->id }})" wire:loading.attr="disabled" wire:target="useQuickReply,insertReply" aria-label="{{ $reply->title }}" @disabled(!$mine) x-show="!$wire.body.startsWith('/') || @js($reply->shortcut).includes($wire.body.slice(1).toLowerCase())">{{ $reply->title }}<small>/{{ $reply->shortcut }}</small></button>@endforeach
                @if ($orders->isNotEmpty())<button type="button" wire:click="insertReply('status')">Status order terbaru<small>{{ $orders->first()->order_number }}</small></button>@endif
                @if ($orders->contains('status', 'ready'))<button type="button" wire:click="insertReply('ready')">Order siap diambil<small>{{ $orders->firstWhere('status', 'ready')->order_number }}</small></button>@endif
                </div><span class="wa-replies-help">Pilih lalu sesuaikan sebelum dikirim</span>
            </div>
        </div>
        <textarea id="wa-message" wire:model="body" rows="1" maxlength="4000" aria-label="Tulis pesan" @disabled(!$mine) x-show="!recording"
            x-on:input="if ($el.value.startsWith('/')) { repliesOpen = true; attachmentsOpen = false; }"
            placeholder="{{ $mine ? 'Tulis pesan' : ($active->assigned_user_id ? 'Sedang ditangani petugas lain' : 'Ambil alih chat untuk mulai membalas') }}"
            x-on:paste="if ($event.clipboardData.files[0]) { $event.preventDefault(); attachFile($event.clipboardData.files[0], 'gallery'); }"
            x-on:compositionstart="composing = true" x-on:compositionend="composing = false"
            x-on:keydown.enter="if (!$event.shiftKey && !composing && !$event.isComposing && !window.matchMedia('(pointer: coarse)').matches) { $event.preventDefault(); sendComposer(); }"></textarea>
        <div class="wa-recording-controls" x-show="recording" x-cloak role="status">
            <button type="button" class="wa-icon-button" x-on:click="cancelRecording()" aria-label="Batalkan rekaman"><x-heroicon-o-trash /></button>
            <span class="wa-record-dot"></span><time x-text="formatSeconds(recordSeconds)">0:00</time><span class="wa-record-label">Merekam pesan suara</span>
            <button type="button" class="wa-icon-button wa-stop-recording" x-on:click="finishRecording()" aria-label="Selesai merekam" title="Selesai merekam dan dengarkan"><x-heroicon-s-stop /></button>
        </div>
        <button type="button" class="wa-icon-button wa-microphone" x-show="!recording && !$wire.body.trim() && !attachmentName && $wire.canSendMedia" x-on:click="startRecording()" aria-label="Rekam pesan suara" title="Rekam pesan suara" @disabled(!$mine || $connection['state'] !== 'connected') :disabled="!canReply() || !connectedDevice() || !mediaAvailable() || busyComposer()"><x-heroicon-o-microphone /></button>
        <button type="submit" class="wa-send-button" x-show="!recording && ($wire.body.trim() || attachmentName)" x-cloak aria-label="Kirim pesan" @disabled(!$mine || $connection['state'] !== 'connected') :disabled="!canReply() || !connectedDevice() || busyComposer() || (!attachmentReady && !$wire.body.trim())">
            <x-heroicon-o-paper-airplane x-show="!sending" /><x-heroicon-o-arrow-path class="wa-spin" x-show="sending" x-cloak />
        </button>
    </form>
    @error('body')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
    @error('attachment')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
    @error('messageAction')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
    <p class="wa-error" x-show="mediaError" x-cloak x-text="mediaError" role="alert"></p>
    <div class="wa-compose-hint" x-show="$wire.body.length > 3500"><span>Batas pesan</span><span x-text="Array.from($wire.body || '').length.toLocaleString('id-ID') + '/4.000'"></span></div>
</footer>
