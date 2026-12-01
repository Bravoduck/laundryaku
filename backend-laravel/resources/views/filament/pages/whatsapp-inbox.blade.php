<x-filament-panels::page>
    @include('filament.pages.whatsapp-media-script')
    @include('filament.pages.whatsapp-interactions-script')
    <div class="wa" wire:key="wa-inbox-workspace" wire:ignore.self
        x-data="{
            ...window.waMediaComposer(),
            ...window.waInteractions(),
            handoffActionsOpen: false, mobileHandoff: false, detailsOpen: false, detailsOverlay: window.matchMedia('(max-width: 1439px)').matches, activeModal: null,
            repliesOpen: false, newMessages: false, atBottom: true, lastId: null, observer: null, resizeHandler: null, savedScrollTop: 0, lastTranscriptEl: null,
            stream: null, realtimeConnected: false, connecting: false, disposed: false, renewal: null, fallback: null, retry: null, visibilityHandler: null, onlineHandler: null,
             syncing: false, syncPending: false, connectionChanged: false, lastSyncedAt: 0,
            fitFrame: null, viewportBaseline: 0, viewportWidth: 0, keyboardOpen: false,
            clockNow: Date.now(), clockTimer: null, expiredDeadline: null, closingChat: false,
            clockTick() {
                this.clockNow = Date.now();
                const clock = this.$el.querySelector('[data-handoff-deadline]');
                if (!clock) { this.expiredDeadline = null; return; }
                const state = Alpine.$data(clock) || {};
                const deadline = Number(clock.dataset.handoffDeadline);
                const remaining = this.countdownRemaining(deadline, Number(clock.dataset.handoffServerNow), state.sampledAt);
                const text = clock.querySelector('[data-clock-text]');
                if (text) text.textContent = this.countdownFormat(remaining);
                clock.classList.toggle('is-warning', remaining <= 120);
                const warning = clock.querySelector('[data-clock-warning]');
                if (warning) warning.hidden = remaining > 120;
                if (remaining === 0 && this.expiredDeadline !== deadline) {
                    this.expiredDeadline = deadline; this.sync();
                }
            },
            countdownRemaining(deadline, serverNow, sampledAt) { return Math.max(0, Math.ceil(deadline - serverNow - Math.max(0, (this.clockNow - sampledAt) / 1000))); },
            countdownFormat(seconds) { return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0'); },
            async escapeChat(event) {
                if (this.activeModal || event.target.closest('.fi-modal') || Array.from(document.querySelectorAll('.fi-modal-window')).some(el => el.getClientRects().length)) return;
                event.preventDefault();
                if (this.messageMenu) { this.closeMessageMenu(true); return; }
                if (this.detailsOpen || this.repliesOpen || this.attachmentsOpen || this.messageSearchOpen || this.handoffActionsOpen) {
                    this.detailsOpen = this.repliesOpen = this.attachmentsOpen = this.messageSearchOpen = this.handoffActionsOpen = false; return;
                }
                if (this.recording || this.startingRecording) { this.cancelRecording(); return; }
                if (!this.$wire.selectedId || this.closingChat || this.sending || this.uploading) return;
                this.closingChat = true;
                try { this.resetMedia(); await this.$wire.backToList(); this.$nextTick(() => this.$el.querySelector('.wa-search input')?.focus()); }
                finally { this.closingChat = false; }
            },
            init() {
                this.clockTimer = setInterval(() => this.clockTick(), 250);
                this.setupInteractions();
                this.$watch('$wire.composerEnabled', enabled => { if (!enabled && (this.recording || this.startingRecording)) this.cancelRecording(); });
                if (!window.matchMedia('(min-width: 1024px)').matches) this.$store.sidebar.close();
                this.resizeHandler = event => { if (this.disposed) return; if (event?.type === 'resize') this.closeMessageMenu(); cancelAnimationFrame(this.fitFrame); this.fitFrame = requestAnimationFrame(() => this.fit()); };
                window.addEventListener('resize', this.resizeHandler);
                window.visualViewport?.addEventListener('resize', this.resizeHandler);
                window.visualViewport?.addEventListener('scroll', this.resizeHandler);
                this.resizeHandler();
                this.observer = new MutationObserver(() => {
                    this.resizeHandler();
                    const log = this.$el.querySelector('[data-transcript]');
                    if (!log) return;
                    if (log !== this.lastTranscriptEl) { this.lastTranscriptEl = log; if (!this.atBottom && this.savedScrollTop > 0) log.scrollTop = this.savedScrollTop; }
                    const id = log.dataset.lastId;
                    if (id !== this.lastId) {
                        this.lastId = id;
                        if (this.$wire.messageAnchorId) this.newMessages = false;
                        else if (this.atBottom) this.$nextTick(() => this.bottom());
                        else this.newMessages = true;
                    }
                });
                this.observer.observe(this.$el, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-last-id'] });
                this.visibilityHandler = () => { if (!document.hidden) { this.clockTick(); this.sync(); if (!this.stream) this.connect(); } };

                this.onlineHandler = () => { this.sync(); this.connect(); };
                document.addEventListener('visibilitychange', this.visibilityHandler);
                window.addEventListener('online', this.onlineHandler);
                // A connected stream is not proof that every notification arrived (e.g.
                // after a gateway restart or a brief bridge outage). Reconcile even when
                // the green live indicator is shown, without polling device status.
                this.fallback = setInterval(() => {
                    if (!document.hidden && Date.now() - this.lastSyncedAt >= (this.realtimeConnected ? 15000 : 5000)) this.sync();
                }, 5000);
                this.$nextTick(() => this.connect());
            },
            destroy() {
                this.disposed = true; this.cleanupMedia(); this.cleanupInteractions();
                this.stream?.close();
                clearTimeout(this.renewal); clearTimeout(this.retry); clearInterval(this.fallback); clearInterval(this.clockTimer);
                document.removeEventListener('visibilitychange', this.visibilityHandler);
                window.removeEventListener('online', this.onlineHandler);
                this.observer?.disconnect();
                window.removeEventListener('resize', this.resizeHandler);
                window.visualViewport?.removeEventListener('resize', this.resizeHandler);
                window.visualViewport?.removeEventListener('scroll', this.resizeHandler);
                cancelAnimationFrame(this.fitFrame);
            },
            async connect() {
                if (this.disposed || this.connecting) return;
                this.connecting = true;
                clearTimeout(this.renewal); clearTimeout(this.retry);
                this.stream?.close(); this.stream = null; this.realtimeConnected = false;
                try {
                    const subscription = await this.$wire.realtimeSubscription();
                    if (!subscription || this.disposed) return;
                    const stream = new EventSource(subscription.url);
                    this.stream = stream;
                    stream.addEventListener('ready', () => { this.realtimeConnected = true; this.sync(); });
                    stream.addEventListener('changed', event => {
                        const type = JSON.parse(event.data).type;
                        if (type === 'presence') { this.refreshPresence(); return; }
                        if (type === 'connection') { this.connectionChanged = true; this.presenceState = 'unknown'; }
                        this.sync();
                    });
                    stream.addEventListener('expired', () => this.connect());
                    stream.onerror = () => {
                        this.realtimeConnected = false;
                        stream.close(); if (this.stream === stream) this.stream = null;
                        clearTimeout(this.retry);
                        this.retry = setTimeout(() => this.connect(), 3000);
                    };
                    this.renewal = setTimeout(() => this.connect(), Math.max(1000, subscription.expires * 1000 - Date.now() - 30000));
                } catch {
                    if (!this.disposed) this.retry = setTimeout(() => this.connect(), 5000);
                } finally { this.connecting = false; }
            },
            async sync() {
                if (this.disposed) return;
                if (this.syncing) { this.syncPending = true; return; }
                this.syncing = true;
                try {
                    if (this.connectionChanged) { this.connectionChanged = false; await this.$wire.refreshInbox(true); }
                    else await this.$wire.syncInbox();
                } catch { this.realtimeConnected = false; }
                finally {
                    this.lastSyncedAt = Date.now();
                    this.syncing = false;
                    if (this.syncPending && !this.disposed) { this.syncPending = false; this.sync(); }
                }
            },
            fit() {
                if (this.disposed) return;
                this.detailsOverlay = window.matchMedia('(max-width: 1439px)').matches;
                const workspace = this.$el.querySelector('.wa-workspace');
                if (!workspace) return;
                const header = this.$el.querySelector('.wa-chat-header');
                if (header) this.$el.style.setProperty('--wa-chat-header-height', header.offsetHeight + 'px');
                const mobile = window.matchMedia('(max-width: 767px), (max-width: 1023px) and (pointer: coarse)').matches;
                this.mobileHandoff = mobile;
                const viewport = window.visualViewport;
                const height = viewport?.height || window.innerHeight;
                if (!mobile) {
                    this.keyboardOpen = false; this.viewportBaseline = 0;
                    this.$el.style.removeProperty('--wa-viewport-offset');
                    workspace.style.setProperty('--wa-height', Math.max(320, Math.floor(height - workspace.getBoundingClientRect().top - 20)) + 'px');
                    this.resizeComposer();
                    return;
                }
                const focused = document.activeElement?.id === 'wa-message';
                if (!focused || !this.viewportBaseline || this.viewportWidth !== window.innerWidth) this.viewportBaseline = height;
                this.viewportWidth = window.innerWidth;
                const keyboard = focused && height < this.viewportBaseline - 100;
                if (keyboard !== this.keyboardOpen) {
                    this.keyboardOpen = keyboard;
                    this.$nextTick(() => this.fit());
                }
                this.$el.style.setProperty('--wa-viewport-offset', (keyboard ? (viewport?.offsetTop || 0) : 0) + 'px');
                const bottom = height + (viewport?.offsetTop || 0);
                workspace.style.setProperty('--wa-height', Math.max(0, Math.floor(bottom - workspace.getBoundingClientRect().top)) + 'px');
                this.resizeComposer();
                if (focused && this.atBottom) this.$nextTick(() => this.bottom());
            },
            resizeComposer() {
                if (this.disposed) return;
                const input = this.$el.querySelector('#wa-message');
                if (!input) return;
                const log = this.$el.querySelector('[data-transcript]');
                const stickToBottom = this.atBottom;
                const readingPosition = log?.scrollTop || 0;
                input.style.height = '0px';
                input.style.height = Math.min(120, Math.max(24, input.scrollHeight)) + 'px';
                const composer = this.$el.querySelector('.wa-composer');
                if (composer) this.$el.style.setProperty('--wa-composer-height', composer.offsetHeight + 'px');
                if (log) log.scrollTop = stickToBottom ? log.scrollHeight : readingPosition;
            },
            bottom() {
                if (this.disposed) return;
                const log = this.$el.querySelector('[data-transcript]');
                if (log) log.scrollTop = log.scrollHeight;
                this.atBottom = true; this.newMessages = false;
            }
        }"
        :class="{ 'wa-has-chat': $wire.selectedId, 'wa-show-details': detailsOpen, 'wa-keyboard-open': keyboardOpen }"
        x-on:input="if ($event.target.id === 'wa-message') resizeComposer()"
        x-on:focusin="resizeHandler()" x-on:focusout="resizeHandler()"
        x-on:wa-conversation-opened.window="if ($event.detail.inboxId === $wire.$id) { detailsOpen = false; repliesOpen = false; handoffActionsOpen = false; resetMedia(); atBottom = true; $nextTick(() => bottom()) }"
        x-on:wa-message-sent.window="if ($event.detail.inboxId === $wire.$id) { resetMedia(); $nextTick(() => bottom()) }"
        x-on:wa-focus-composer.window="if ($event.detail.inboxId === $wire.$id) { repliesOpen = false; $nextTick(() => $el.querySelector('#wa-message')?.focus()) }"
        x-on:keydown.escape.window="escapeChat($event)"
        x-on:wa-open-avatar.window="avatarViewer = $event.detail; $dispatch('open-modal', { id: 'wa-avatar-viewer' })"
        x-on:wa-jump-message.window="if ($event.detail.inboxId === $wire.$id) highlightMessage($event.detail.messageId)"
        x-on:open-modal.window="activeModal = $event.detail.id"
        x-on:close-modal.window="if (activeModal === $event.detail.id) activeModal = null; if ($event.detail.id === 'wa-connection') $wire.closeConnection()"
    >
        <div class="wa-topline">
            <div class="wa-topline-copy"><span class="wa-live-dot {{ $connection['state'] === 'connected' ? 'is-connected' : '' }}"></span>
                <span>{{ match ($connection['state']) { 'connected' => 'WhatsApp terhubung', 'pairing' => 'Menunggu pemindaian QR', 'connecting' => 'Menghubungkan WhatsApp', 'starting' => 'Menyiapkan layanan WhatsApp', 'reconnecting' => 'Memulihkan koneksi otomatis', 'logged_out' => 'Perangkat WhatsApp sudah logout', 'qr_expired' => 'Kode QR kedaluwarsa', 'session_invalid' => 'Nomor perlu ditautkan kembali', 'conflict' => 'Koneksi perangkat perlu diperiksa', 'blocked' => 'Koneksi ditolak WhatsApp', 'needs_restart' => 'Koneksi panel belum tersedia', 'unavailable' => 'Layanan WhatsApp tidak aktif', 'configuration_error' => 'Konfigurasi koneksi perlu diperiksa', default => 'WhatsApp belum terhubung' } }}</span>
                @if ($connection['state'] === 'connected' && $connection['phone'])<span class="wa-outlet-number">+{{ $connection['phone'] }}</span>@endif
            </div>
            @if ($canDevice)<button type="button" class="wa-link-button" wire:click="showConnection"><x-heroicon-o-device-phone-mobile />{{ $connection['state'] === 'connected' ? 'Perangkat' : 'Hubungkan' }}</button>@endif
        </div>

        <div class="wa-workspace">
            <section class="wa-list" aria-label="Daftar percakapan">
                <div class="wa-list-heading"><h2><span class="wa-desktop-title">Percakapan</span><span class="wa-mobile-title">WhatsApp</span></h2>
                    @if ($canContacts)<button class="wa-icon-button wa-new-button" type="button" x-on:click="$dispatch('open-modal', { id: 'wa-new-conversation' })" aria-label="Percakapan baru" title="Percakapan baru"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M5 3a3 3 0 0 0-3 3v10a3 3 0 0 0 3 3h2v3l4-3h8a3 3 0 0 0 3-3V6a3 3 0 0 0-3-3H5Zm6 5a1 1 0 0 1 2 0v3h3a1 1 0 1 1 0 2h-3v3a1 1 0 1 1-2 0v-3H8a1 1 0 1 1 0-2h3V8Z" /></svg></button>@endif
                </div>
                <div class="wa-search"><x-heroicon-o-magnifying-glass /><input type="search" wire:model="search" x-on:input.debounce.350ms="$wire.$commit()" maxlength="100" aria-label="Cari percakapan" placeholder="Cari nomor atau penanda" />
                    <span wire:loading wire:target="search" class="wa-search-loading"><x-heroicon-o-arrow-path class="wa-spin" /></span>
                </div>
                <div class="wa-filters" aria-label="Filter percakapan">
                    @foreach (['all' => 'Semua', 'unread' => 'Belum dibaca', 'mine' => 'Saya tangani', 'needs_admin' => 'Perlu admin', 'closed' => 'Selesai'] as $value => $label)
                        <button type="button" wire:click="setFilter('{{ $value }}')" class="wa-filter {{ $filter === $value ? 'is-active' : '' }}" aria-pressed="{{ $filter === $value ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="wa-conversations">
                    @forelse ($conversations as $conversation)
                        <button type="button" class="wa-conversation {{ $selectedId === $conversation->id ? 'is-selected' : '' }} {{ $conversation->unread_count ? 'is-unread' : '' }}"
                            wire:key="wa-conversation-{{ $conversation->id }}" wire:click="selectConversation({{ $conversation->id }})"
                            aria-label="Buka percakapan {{ $conversation->display_name }}" aria-current="{{ $selectedId === $conversation->id ? 'true' : 'false' }}">
                            @include('filament.pages.whatsapp-avatar', ['contact' => $conversation, 'context' => 'list'])
                            <span class="wa-conversation-content"><span class="wa-conversation-title"><span>{{ $conversation->display_name }}</span><time>{{ $conversation->last_message_at?->isToday() ? $conversation->last_message_at->format('H:i') : $conversation->last_message_at?->format('d/m') }}</time></span>
                                @if ($conversation->custom_name)<span class="wa-contact-phone">+{{ $conversation->phone }}</span>@endif
                                <span class="wa-conversation-preview"><span>{{ $conversation->last_message_preview ?: 'Belum ada pesan. Mulai percakapan.' }}</span>@if ($conversation->unread_count)<span class="wa-unread" aria-label="{{ $conversation->unread_count }} pesan belum dibaca">{{ min(99, $conversation->unread_count) }}{{ $conversation->unread_count > 99 ? '+' : '' }}</span>@endif</span>
                                @if ($conversation->assigned_user_id)<span class="wa-assignee-mini"><x-heroicon-o-user />{{ $conversation->assigned_user_id === auth()->id() ? 'Anda menangani chat ini' : $conversation->assignee?->name }}</span>@endif
                                @php($rowHandoff = $handoffService->state($conversation))
                                @if ($rowHandoff['waiting'])<span class="wa-attention-mini">Pelanggan menunggu balasan</span>
                                @elseif ($rowHandoff['warning'])<span class="wa-attention-mini">Segera kembali ke chatbot</span>
                                @elseif ($conversation->needs_admin)<span class="wa-attention-mini">Perlu tindak lanjut admin</span>@endif
                            </span>
                        </button>
                    @empty
                        <div class="wa-list-empty"><span class="wa-empty-icon"><x-heroicon-o-chat-bubble-left-right /></span><h3>{{ $search ? 'Percakapan tidak ditemukan' : ($filter === 'all' ? 'Belum ada percakapan' : 'Tidak ada percakapan di sini') }}</h3><p>{{ $search ? 'Coba nomor atau nama penanda lain.' : ($filter === 'all' ? 'Pesan pelanggan akan tampil di sini saat WhatsApp terhubung.' : 'Coba filter Semua untuk melihat percakapan lainnya.') }}</p>
                            @if (!$search && $filter === 'all' && $canContacts)<button type="button" class="wa-text-action" x-on:click="$dispatch('open-modal', { id: 'wa-new-conversation' })">Mulai percakapan</button>@endif
                        </div>
                    @endforelse
                </div>
                <div class="wa-list-footer" role="status"><span class="wa-live-dot" :class="{ 'is-connected': realtimeConnected }"></span><span x-text="realtimeConnected ? 'Pembaruan langsung aktif' : 'Menyinkronkan pesan otomatis'">Menyinkronkan pesan otomatis</span></div>
            </section>

            <section class="wa-chat" aria-label="Percakapan pelanggan">
                @if ($active)
                    <header class="wa-chat-header">
                        <button type="button" class="wa-icon-button wa-back-button" wire:click="backToList" aria-label="Kembali ke daftar percakapan"><x-heroicon-o-arrow-left /></button>
                        @include('filament.pages.whatsapp-avatar', ['contact' => $active, 'context' => 'header'])
                        <div class="wa-chat-person"><h2>{{ $active->display_name }}</h2>@if ($active->custom_name)<span>+{{ $active->phone }}</span>@endif<span class="wa-contact-presence" x-show="presenceLabel()" x-cloak x-text="presenceLabel()" role="status" aria-live="polite"></span></div>
                        <button type="button" class="wa-icon-button wa-chat-search-button" x-on:click="toggleMessageSearch()" :aria-expanded="messageSearchOpen" aria-controls="wa-message-search" aria-label="Cari dalam percakapan" title="Cari dalam percakapan"><x-heroicon-o-magnifying-glass /></button>
                        <button type="button" class="wa-icon-button wa-details-button" x-on:click="detailsOpen = !detailsOpen; messageSearchOpen = false" :aria-expanded="detailsOpen" aria-controls="wa-customer-details" aria-label="Detail kontak dan order" title="Detail kontak dan order"><x-heroicon-o-identification /><span>Kontak & order</span></button>
                    </header>
                    <section id="wa-message-search" class="wa-message-search" x-show="messageSearchOpen" x-cloak aria-label="Pencarian pesan">
                        <div class="wa-message-search-heading"><h3>Cari dalam percakapan</h3><button type="button" class="wa-icon-button" x-on:click="messageSearchOpen = false" aria-label="Tutup pencarian pesan"><x-heroicon-o-x-mark /></button></div>
                        <div class="wa-search"><x-heroicon-o-magnifying-glass /><input x-ref="chatSearch" type="search" x-model="messageQuery" x-on:input.debounce.300ms="searchChat()" maxlength="100" placeholder="Cari isi pesan atau nama lampiran" aria-label="Kata pencarian pesan" /></div>
                        <p class="wa-search-note" role="status" x-text="searchLoading ? 'Mencari pesan…' : (searchFailed ? 'Pencarian belum tersedia. Coba lagi.' : (!messageQuery.trim() ? 'Cari pesan di seluruh riwayat percakapan ini.' : (!searchResults.length ? 'Tidak ada pesan yang cocok.' : searchResults.length + ' hasil' + (searchResults.length === 100 ? ' terbaru. Persempit kata pencarian.' : ''))))"></p>
                        <div class="wa-search-results"><template x-for="result in searchResults" :key="result.id"><button type="button" x-on:click="goToMessage(result.id)"><time x-text="result.time"></time><span x-text="result.outbound ? 'Anda · ' + result.text : result.text"></span></button></template></div>
                    </section>
                    @if ($pinnedMessages->isNotEmpty())<div class="wa-pinned-strip" aria-label="Pesan disematkan">@foreach ($pinnedMessages as $pinned)<button type="button" x-on:click="goToMessage({{ $pinned->id }})" title="Lihat pesan yang disematkan"><x-heroicon-o-bookmark /><span>{{ \Illuminate\Support\Str::limit($pinned->summary, 75) }}</span></button>@endforeach</div>@endif
                    <div class="wa-handoff {{ $mine ? 'is-mine' : '' }}">
                        <div><x-dynamic-component :component="$active->assigned_user_id ? 'heroicon-o-user-circle' : 'heroicon-o-chat-bubble-left-ellipsis'" /><span>{{ $mine ? 'Ditangani oleh Anda' : ($active->assigned_user_id ? 'Ditangani '.$active->assignee?->name : 'Balasan otomatis aktif') }}<small>{{ $active->assigned_user_id ? 'Balasan otomatis dijeda.' : 'Ambil alih untuk membalas pelanggan.' }}</small>
                            @if ($handoff['deadline'])
                                <small class="wa-countdown" wire:key="wa-clock-{{ $active->id }}-{{ $handoff['deadline'] }}-{{ $active->automation_version }}"
                                    wire:ignore data-handoff-deadline="{{ $handoff['deadline'] }}" data-handoff-server-now="{{ $handoff['server_now'] }}"
                                    x-data="{ sampledAt: Date.now() }">
                                    {{ $handoff['special'] ? 'Penanganan khusus · ' : '' }}Kembali otomatis dalam <span data-clock-text>{{ gmdate('i:s', max(0, $handoff['deadline'] - $handoff['server_now'])) }}</span>
                                    <span class="wa-clock-warning" data-clock-warning x-cloak role="status" hidden>Perpanjang bila masih menangani pelanggan.</span>
                                </small>
                            @endif
                        </span></div>
                        @if (!$active->assigned_user_id && $canReply)<button type="button" class="wa-claim" wire:click="claim" wire:loading.attr="disabled" wire:target="claim">Ambil alih chat</button>
                        @elseif ($canReply && ($mine || auth()->user()->isOwner()))<div class="wa-handoff-controls" x-on:click.outside="handoffActionsOpen = false">
                            <button type="button" class="wa-handoff-toggle" x-on:click="handoffActionsOpen = !handoffActionsOpen" :aria-expanded="handoffActionsOpen" aria-controls="wa-handoff-actions">Kelola chat<x-heroicon-o-chevron-down /></button>
                            <div id="wa-handoff-actions" class="wa-handoff-actions" x-show="!mobileHandoff || handoffActionsOpen" x-on:click="handoffActionsOpen = false" x-cloak>
                            <button type="button" class="wa-extend" wire:click="extend(8)" wire:loading.attr="disabled" wire:target="extend,release,send">Tambah 8 menit</button>
                            <button type="button" class="wa-extend" wire:click="extend(30)" wire:loading.attr="disabled" wire:target="extend,release,send" title="Untuk keluhan atau pengecekan yang membutuhkan admin">Tangani khusus 30 menit</button>
                            <button type="button" class="wa-text-action" wire:click="release" wire:loading.attr="disabled" wire:target="release,extend,send">Kembalikan ke otomatis</button>
                        </div></div>@endif
                    </div>
                    @if ($handoff['waiting'])<div class="wa-handoff-alert" role="status"><x-heroicon-o-clock /><span>Pelanggan sudah menunggu balasan setidaknya 4 menit. Balas atau perpanjang jika masih melakukan pengecekan.</span></div>@endif
                    @error('conversation')<p class="wa-error wa-inline-error" role="alert">{{ $message }}</p>@enderror
                    <div class="wa-transcript" data-transcript data-last-id="{{ $active->id }}-{{ $messages->last()?->id }}" wire:key="wa-transcript-{{ $active->id }}-{{ $messages->last()?->id ?? 0 }}" x-on:scroll="atBottom = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 90; if (atBottom) newMessages = false; savedScrollTop = $el.scrollTop">
                        @if ($hasEarlier && $messageLimit < 1000)<button type="button" class="wa-load-earlier" x-on:click="const before = $el.parentElement.scrollHeight; const top = $el.parentElement.scrollTop; $wire.loadEarlier().then(() => { $el.parentElement.scrollTop = top + $el.parentElement.scrollHeight - before; })" wire:loading.attr="disabled" wire:target="loadEarlier">Muat pesan sebelumnya</button>@endif
                        @forelse ($messages->groupBy(fn ($message) => $message->sent_at->format('Y-m-d')) as $day => $dayMessages)
                            <div class="wa-day"><span>{{ \Carbon\Carbon::parse($day)->isToday() ? 'Hari ini' : (\Carbon\Carbon::parse($day)->isYesterday() ? 'Kemarin' : \Carbon\Carbon::parse($day)->locale('id')->translatedFormat('d F Y')) }}</span></div>
                            @foreach ($dayMessages as $chatMessage)
                                @php($messageActions = ['id' => $chatMessage->id, 'pinned' => $chatMessage->pinned_until?->isFuture() ?? false, 'available' => !$chatMessage->deleted_at && (bool) $chatMessage->provider_id && !in_array($chatMessage->status, ['failed', 'pending', 'unknown']), 'download' => !$chatMessage->deleted_at && ($chatMessage->media['state'] ?? '') === 'ready' ? route('whatsapp.media', $chatMessage).'?download=1' : null])
                                <div class="wa-message-row {{ $chatMessage->direction === 'outbound' ? 'is-outbound' : '' }}" data-message-id="{{ $chatMessage->id }}" wire:key="wa-message-{{ $chatMessage->id }}">

                                    <div class="wa-bubble {{ in_array($chatMessage->status, ['failed', 'unknown']) ? 'is-failed' : '' }} {{ $chatMessage->kind === 'sticker' && (!$chatMessage->deleted_at || $chatMessage->visibleDeletedContent(auth()->user())) ? 'is-sticker-bubble' : '' }} {{ $chatMessage->visibleDeletedContent(auth()->user()) ? 'is-audit-deleted' : '' }}" x-on:contextmenu.prevent.stop="openMessageMenu($event, @js($messageActions))">
                                        @if (!$chatMessage->deleted_at)<button type="button" class="wa-message-menu-button" x-on:click.stop="openMessageMenu($event, @js($messageActions))" aria-label="Tindakan pesan {{ $chatMessage->id }}" title="Tindakan pesan"><x-heroicon-o-chevron-down /></button>@endif
                                        @if ($chatMessage->direction === 'outbound')<span class="wa-message-author" title="{{ $chatMessage->author_name ?: $chatMessage->author?->name ?: $chatMessage->sender_label }}">{{ $chatMessage->sender_label }}@if (in_array($chatMessage->source, ['staff', 'owner']) && ($chatMessage->author_name || $chatMessage->author?->name))<span> · {{ $chatMessage->author_name ?: $chatMessage->author?->name }}</span>@endif</span>@endif
                                        @if ($chatMessage->deleted_at)<p class="wa-deleted-message"><x-heroicon-o-no-symbol />Pesan dihapus{{ $chatMessage->deleted_by_role === 'staff' ? ' oleh staff' : '' }}</p>@endif
                                        @if (!$chatMessage->deleted_at || $chatMessage->visibleDeletedContent(auth()->user()))
                                        @if ($chatMessage->visibleDeletedContent(auth()->user()))<div class="wa-deletion-audit"><strong>{{ $chatMessage->deleted_by_name ?: 'Staff' }}</strong><span>{{ $chatMessage->deleted_at->format('d/m/Y H:i') }}</span><small>Isi asli · hanya terlihat oleh owner</small></div>@endif
                                        @if ($chatMessage->is_forwarded)<span class="wa-forwarded-label"><x-heroicon-o-arrow-right />Diteruskan</span>@endif
                                        @if ($chatMessage->quoted)<button type="button" class="wa-quoted-message" @if ($chatMessage->reply_to_id) x-on:click="goToMessage({{ $chatMessage->reply_to_id }})" @else disabled @endif><strong>{{ $chatMessage->quoted['name'] ?? 'Pesan yang dibalas' }}</strong><span>{{ $chatMessage->replyTarget?->deleted_at ? 'Pesan dihapus' : ($chatMessage->quoted['body'] ?? 'Pesan') }}</span></button>@endif
                                        @if ($chatMessage->kind !== 'text')@include('filament.pages.whatsapp-message-media')@endif
                                        @if (!$chatMessage->media || !in_array($chatMessage->body, ['Foto', 'Video', 'Audio', 'Pesan suara', 'Stiker diterima.', 'Dokumen: '.($chatMessage->media['name'] ?? '')]))<p>{{ $chatMessage->body }}</p>@endif
                                        @endif
                                        <div class="wa-message-meta">@if ($chatMessage->pinned_until?->isFuture())<x-heroicon-o-bookmark />@endif<time>{{ $chatMessage->sent_at->format('H:i') }}</time>
                                            @if ($chatMessage->direction === 'outbound')
                                                <span class="wa-delivery {{ $chatMessage->status === 'read' ? 'is-read' : '' }}" role="img" aria-label="{{ match ($chatMessage->status) { 'read' => 'Dibaca', 'delivered' => 'Diterima pelanggan', 'sent' => 'Terkirim', 'pending' => 'Mengirim', 'failed' => 'Gagal terkirim', default => 'Status belum terkonfirmasi' } }}" title="{{ match ($chatMessage->status) { 'read' => 'Dibaca', 'delivered' => 'Diterima pelanggan', 'sent' => 'Terkirim', 'pending' => 'Mengirim', 'failed' => 'Gagal terkirim', default => 'Status belum terkonfirmasi' } }}">
                                                    @if ($chatMessage->status === 'pending')<x-heroicon-o-clock />
                                                    @elseif (in_array($chatMessage->status, ['failed', 'unknown']))<x-heroicon-o-exclamation-circle />
                                                    @else<svg viewBox="0 0 24 18" fill="none" aria-hidden="true"><path d="m2 9 4 4L17 2" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" />@if (in_array($chatMessage->status, ['read', 'delivered']))<path d="m11 11 2 2L24 2" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" />@endif</svg>@endif
                                                </span>
                                            @endif
                                        </div>
                                        @if (!$chatMessage->deleted_at && $chatMessage->status === 'failed')<div class="wa-send-failure"><span>Gagal terkirim</span>@if ($mine && $chatMessage->author_id === auth()->id())<button type="button" wire:click="retry({{ $chatMessage->id }})" wire:loading.attr="disabled" wire:target="retry({{ $chatMessage->id }})"><x-heroicon-o-arrow-path /><span wire:loading.remove wire:target="retry({{ $chatMessage->id }})">Kirim ulang</span><span wire:loading wire:target="retry({{ $chatMessage->id }})">Mengirim…</span></button>@endif</div>
                                        @elseif (!$chatMessage->deleted_at && $chatMessage->status === 'unknown')<div class="wa-send-failure">Status belum terkonfirmasi. Periksa WhatsApp outlet.</div>@endif
                                        @if (!$chatMessage->deleted_at && collect($chatMessage->reactions)->contains(fn ($reaction) => !empty($reaction['emoji'])))<div class="wa-message-reactions" aria-label="Reaksi pesan">
                                            @foreach (collect($chatMessage->reactions)->filter(fn ($reaction) => !empty($reaction['emoji']))->groupBy('emoji') as $emoji => $reactionGroup)<button type="button" wire:click="reactTo({{ $chatMessage->id }}, @js($emoji))" wire:loading.attr="disabled" wire:target="reactTo" class="{{ ($chatMessage->reactions['outlet']['emoji'] ?? '') === $emoji ? 'is-mine' : '' }}" title="{{ ($chatMessage->reactions['outlet']['emoji'] ?? '') === $emoji ? 'Klik untuk menghapus reaksi Anda' : 'Klik untuk memberi reaksi yang sama' }}"><span>{{ $emoji }}</span>@if ($reactionGroup->count() > 1)<small>{{ $reactionGroup->count() }}</small>@endif</button>@endforeach
                                        </div>@endif
                                    </div>
                                </div>
                            @endforeach
                        @empty
                            <div class="wa-chat-empty"><span class="wa-empty-icon"><x-heroicon-o-chat-bubble-oval-left-ellipsis /></span><h3>Mulai menyapa pelanggan</h3><p>Ambil alih chat, lalu tulis pesan pertama Anda.<br>Riwayat pesan akan tersimpan di percakapan ini.</p></div>
                        @endforelse
                    </div>
                    @if ($messageAnchorId)<button type="button" class="wa-return-latest" wire:click="returnToLatest"><x-heroicon-o-arrow-down />Kembali ke pesan terbaru</button>@endif
                    <button type="button" class="wa-new-message-jump" x-show="newMessages && !$wire.messageAnchorId" x-cloak x-on:click="bottom()"><x-heroicon-o-arrow-down />Pesan terbaru</button>
                    @include('filament.pages.whatsapp-composer')
                @else
                    <div class="wa-welcome"><span class="wa-welcome-icon"><x-heroicon-o-chat-bubble-left-right /></span><h2>Pilih percakapan</h2><p>Buka chat dari daftar untuk melihat pesan dan order.<br>Untuk menghubungi nomor lain, mulai percakapan baru.</p>@if ($canContacts)<button type="button" class="wa-primary" x-on:click="$dispatch('open-modal', { id: 'wa-new-conversation' })"><x-heroicon-o-plus />Mulai percakapan</button>@endif<div class="wa-welcome-note"><x-heroicon-o-inbox />Riwayat tersedia sejak fitur WhatsApp diaktifkan.</div></div>
                @endif
            </section>

            @if ($active)
                <button type="button" class="wa-details-overlay" x-show="detailsOpen" x-transition.opacity.duration.180ms x-cloak x-on:click="detailsOpen = false" aria-label="Tutup detail kontak"></button>
                <aside id="wa-customer-details" class="wa-details" x-show="detailsOpen" x-transition:enter="wa-slide-enter" x-transition:enter-start="wa-slide-hidden" x-transition:enter-end="wa-slide-visible" x-transition:leave="wa-slide-leave" x-transition:leave-start="wa-slide-visible" x-transition:leave-end="wa-slide-hidden" x-cloak aria-label="Detail kontak dan order"
                    x-trap="detailsOpen && detailsOverlay && !activeModal"
                    :role="detailsOverlay ? 'dialog' : 'complementary'"
                    :aria-modal="detailsOverlay ? 'true' : 'false'">
                    <div class="wa-details-heading"><h2>Kontak & order</h2><button type="button" class="wa-icon-button" x-on:click="detailsOpen = false" aria-label="Tutup detail"><x-heroicon-o-x-mark /></button></div>
                    <div class="wa-customer-card" wire:key="wa-contact-card-{{ $active->id }}" x-data="{ copied: false, copyFailed: false, copyTimer: null, destroy() { clearTimeout(this.copyTimer); }, async copyPhone() { try { await navigator.clipboard.writeText(@js('+'.$active->phone)); this.copied = true; this.copyFailed = false; clearTimeout(this.copyTimer); this.copyTimer = setTimeout(() => this.copied = false, 2000); } catch { this.copyFailed = true; } } }">
                        @include('filament.pages.whatsapp-avatar', ['contact' => $active, 'large' => true])
                        <h3>{{ $active->display_name }}</h3>
                        @if ($active->custom_name)<p class="wa-customer-phone">+{{ $active->phone }}</p>@endif
                        <div class="wa-contact-actions">
                            @if ($canContacts)<button type="button" class="wa-label-action" wire:click="editContactLabel"><x-heroicon-o-pencil-square />{{ $active->custom_name ? 'Edit penanda' : 'Tambah penanda' }}</button>@endif
                            <button type="button" class="wa-label-action" x-on:click="copyPhone()" aria-label="Salin nomor WhatsApp" :title="copied ? 'Nomor disalin' : 'Salin nomor WhatsApp'"><x-heroicon-o-clipboard-document /><span x-text="copied ? 'Disalin' : 'Salin nomor'">Salin nomor</span></button>
                        </div>
                        <span class="wa-copy-status" role="status" x-show="copied" x-cloak>Nomor disalin</span>
                        <p class="wa-error" role="alert" x-show="copyFailed" x-cloak>Nomor belum dapat disalin. Pilih nomor di atas untuk menyalinnya.</p>
                    </div>
                    <div class="wa-order-heading"><h3>Order terakhir</h3><span>{{ $orders->count() }}</span></div>
                    <div class="wa-order-list">@forelse ($orders as $order)
                        <article class="wa-order-card"><div><span class="wa-order-number">{{ $order->order_number }}</span><time>{{ $order->created_at->format('d M Y') }}</time></div><p class="wa-order-customer"><x-heroicon-o-user />{{ $order->customer_name }}</p><span class="wa-order-status {{ $order->status === 'ready' ? 'is-ready' : '' }}">{{ \App\Filament\Pages\WhatsAppInbox::statusLabel($order->status) }}</span><p>{{ $order->service?->name ?: 'Layanan laundry' }}</p><div class="wa-order-payment"><strong>Rp {{ number_format((float) $order->total_amount, 0, ',', '.') }}</strong><span class="{{ $order->payment_status === 'paid' ? 'is-paid' : '' }}">{{ $order->payment_status === 'paid' ? 'Lunas' : ($order->payment_status === 'cancelled' ? 'Dibatalkan' : 'Belum lunas') }}</span></div><div class="wa-order-actions"><a href="{{ \App\Filament\Resources\OrderResource::getOrderDetailsUrl($order) }}">Buka detail<x-heroicon-o-arrow-up-right /></a>@if ($mine)<button type="button" wire:click="insertReply('status', @js($order->order_number))" x-on:click="detailsOpen = false" aria-label="Siapkan balasan status {{ $order->order_number }}" title="Siapkan balasan status order ini"><x-heroicon-o-chat-bubble-left /></button>@endif</div></article>
                    @empty<div class="wa-no-orders"><x-heroicon-o-clipboard-document-list /><p>Belum ada order dengan nomor WhatsApp ini.</p></div>@endforelse</div>
                    <div class="wa-details-note"><x-heroicon-o-information-circle /><p>Maksimal 5 order terakhir dari nomor ini. Nama pemesan mengikuti masing-masing order.</p></div>
                </aside>
            @endif
        </div>
        <x-filament::modal id="wa-new-conversation" width="md">
            <x-slot name="heading">Percakapan baru</x-slot><x-slot name="description">Hubungi pelanggan melalui nomor WhatsApp yang tercatat.</x-slot>
            <form wire:submit="startConversation" class="wa-modal-form"><label for="wa-phone">Nomor WhatsApp</label><input id="wa-phone" type="tel" inputmode="tel" wire:model="phone" maxlength="30" placeholder="0812 3456 7890" required /><p class="wa-field-hint">Gunakan awalan 08 atau 62. Nomor yang sudah ada akan membuka chat yang sama.</p>@error('phone')<p class="wa-error" role="alert">{{ $message }}</p>@enderror<label for="wa-custom-name">Nama penanda <span>(opsional)</span></label><input id="wa-custom-name" type="text" wire:model="customName" maxlength="100" placeholder="Contoh: Keluarga Bu Sari" /><p class="wa-field-hint">Hanya tampil di panel admin. Kosongkan untuk menggunakan nomor WhatsApp.</p>@error('customName')<p class="wa-error" role="alert">{{ $message }}</p>@enderror<div class="wa-modal-actions"><x-filament::button color="gray" type="button" wire:target="startConversation" x-on:click="$dispatch('close-modal', { id: 'wa-new-conversation' })">Batal</x-filament::button><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="startConversation">Buka percakapan</x-filament::button></div></form>
        </x-filament::modal>
        <x-filament::modal id="wa-contact-label" width="md">
            <x-slot name="heading">Nama penanda kontak</x-slot><x-slot name="description">Penanda untuk mengenali nomor ini di panel admin. Tidak dikirim ke pelanggan dan tidak mengubah nama pada order.</x-slot>
            <form wire:submit="saveContactLabel" class="wa-modal-form"><label for="wa-contact-label-input">Nama penanda <span>(opsional)</span></label><input id="wa-contact-label-input" type="text" wire:model="contactLabel" maxlength="100" placeholder="Contoh: Keluarga Bu Sari" /><p class="wa-field-hint">Kosongkan lalu simpan untuk kembali menampilkan nomor WhatsApp.</p>@error('contactLabel')<p class="wa-error" role="alert">{{ $message }}</p>@enderror<div class="wa-modal-actions"><x-filament::button color="gray" type="button" wire:target="saveContactLabel" x-on:click="$dispatch('close-modal', { id: 'wa-contact-label' })">Batal</x-filament::button><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveContactLabel">Simpan penanda</x-filament::button></div></form>
        </x-filament::modal>
        <x-filament::modal id="wa-media-viewer" width="4xl">
            <x-slot name="heading">Foto</x-slot>
            <div class="wa-media-viewer"><img :src="viewer?.url" :alt="viewer?.name || 'Foto pelanggan'" /></div>
            <x-slot name="footer"><a class="wa-media-download" :href="viewer?.download"><x-heroicon-o-arrow-down-tray />Unduh foto asli</a></x-slot>
        </x-filament::modal>
        @include('filament.pages.whatsapp-message-actions')
        @include('filament.pages.whatsapp-interaction-modals')
        @if ($canDevice)@include('filament.pages.whatsapp-device-panel')@endif
    </div>
</x-filament-panels::page>
