@php
    $media = $chatMessage->media;
    $url = route('whatsapp.media', $chatMessage);
    $ready = ($media['state'] ?? '') === 'ready';
@endphp
@if ($ready)
    @if (in_array($chatMessage->kind, ['image', 'sticker']))
        <button type="button" class="wa-photo-button" x-on:click="viewer = { url: @js($url), name: @js($media['name']), download: @js($url.'?download=1') }; $dispatch('open-modal', { id: 'wa-media-viewer' })" aria-label="Lihat foto ukuran penuh">
            <img class="wa-message-image {{ $chatMessage->kind === 'sticker' ? 'is-sticker' : '' }}" src="{{ $url }}" alt="{{ $media['name'] }}" loading="lazy" x-on:load="if (atBottom) bottom()" x-on:error="$el.hidden = true; $el.nextElementSibling.hidden = false" />
            <span hidden class="wa-media-note">Foto belum dapat dimuat. Ketuk untuk membuka kembali.</span>
            @if (($media['quality'] ?? '') === 'original')<span class="wa-hd-badge">HD</span>@endif
        </button>
    @elseif ($chatMessage->kind === 'video')
        <video class="wa-message-video" src="{{ $url }}" @if ($media['gif'] ?? false) autoplay loop muted @else controls @endif playsinline preload="metadata" aria-label="{{ ($media['gif'] ?? false) ? 'GIF' : 'Video' }} {{ $media['name'] }}" x-on:loadedmetadata="if (atBottom) bottom()" x-on:error="$el.nextElementSibling.hidden = false"></video>
        @if ($media['gif'] ?? false)<span class="wa-gif-label">GIF</span>@endif
        <p hidden class="wa-media-note">Video belum dapat diputar. Coba unduh berkas aslinya.</p>
        <a class="wa-media-download" href="{{ $url }}?download=1"><x-heroicon-o-arrow-down-tray />Unduh video asli</a>
    @elseif ($chatMessage->kind === 'audio')
        <div class="wa-vn {{ ($media['voice'] ?? false) ? 'is-voice' : '' }}" wire:ignore wire:key="wa-audio-{{ $chatMessage->id }}" x-data="{
            playing: false, position: 0, duration: {{ (float) ($media['duration'] ?? 0) }}, speed: 1, failed: false,
            fmt(n) { return Math.floor((n || 0) / 60) + ':' + String(Math.floor((n || 0) % 60)).padStart(2, '0'); },
            async toggle() { try { if (this.playing) this.$refs.audio.pause(); else { this.$dispatch('wa-audio-playing', { id: {{ $chatMessage->id }} }); await this.$refs.audio.play(); } } catch { this.failed = true; } },
            seek(e) { const r = e.currentTarget.getBoundingClientRect(); const ratio = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)); if (this.duration) { this.$refs.audio.currentTime = ratio * this.duration; this.position = ratio * this.duration; } },
            barPlayed(i, total) { return this.duration > 0 && (this.position / this.duration) * total > i; }
        }" x-on:wa-audio-playing.window="if ($event.detail.id !== {{ $chatMessage->id }}) $refs.audio.pause()">
            <audio x-ref="audio" src="{{ $url }}" preload="metadata" x-on:loadedmetadata="duration = Number.isFinite($el.duration) ? $el.duration : duration"
                x-on:timeupdate="position = $el.currentTime" x-on:play="playing = true" x-on:pause="playing = false" x-on:ended="playing = false; position = 0" x-on:error="failed = true"></audio>
            <button type="button" class="wa-vn-play" x-on:click="toggle()" :aria-label="playing ? 'Jeda pesan suara' : 'Putar pesan suara'" :disabled="failed">
                <svg x-show="!playing" x-cloak viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg>
                <svg x-show="playing" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>
            </button>
            <div class="wa-vn-wave" x-on:click="seek($event)" role="slider" aria-label="Posisi pesan suara" aria-valuemin="0" :aria-valuemax="duration || 0" :aria-valuenow="position" tabindex="0"
                x-on:keydown.arrow-right.prevent="if (duration) { $refs.audio.currentTime = Math.min(duration, position + 5); }" x-on:keydown.arrow-left.prevent="$refs.audio.currentTime = Math.max(0, position - 5)">
                @php($bars = !empty($media['waveform']) ? $media['waveform'] : array_fill(0, 48, 50))
                @foreach ($bars as $bar)<span style="height:{{ max(4, min(28, (int) $bar * 28 / 100)) }}px" :class="{ 'is-played': barPlayed({{ $loop->index }}, {{ count($bars) }}) }"></span>@endforeach
            </div>
            <div class="wa-vn-meta">
                <span class="wa-vn-time" x-text="fmt(playing || position > 0 ? position : duration)"></span>
                @if ($media['voice'] ?? false)<span class="wa-vn-mic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 15a3 3 0 0 0 3-3V6a3 3 0 1 0-6 0v6a3 3 0 0 0 3 3zm6-3a6 6 0 0 1-12 0H4a8 8 0 0 0 7 7.94V22h2v-2.06A8 8 0 0 0 20 12z"/></svg></span>@endif
            </div>
            <button type="button" class="wa-vn-speed" x-on:click="speed = speed === 1 ? 1.5 : (speed === 1.5 ? 2 : 1); $refs.audio.playbackRate = speed" :aria-label="'Kecepatan ' + speed + 'x'" x-text="speed === 1 ? '1×' : speed.toFixed(1) + '×'">1×</button>
            <p class="wa-error" x-show="failed" x-cloak>Audio belum dapat diputar. <a href="{{ $url }}?download=1">Unduh audio</a></p>
        </div>
        <style>
        .wa-vn { display: flex; align-items: center; gap: 10px; min-width: 230px; max-width: 100%; padding: 4px 2px; }
        .wa-vn-play { flex: none; width: 38px; height: 38px; border-radius: 50%; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center; background: #00a884; color: #fff; transition: background .15s; }
        .wa-vn-play:hover { background: #00967a; }
        .wa-vn-play:disabled { opacity: .5; cursor: default; }
        .wa-vn-play svg { width: 20px; height: 20px; }
        .is-outbound .wa-vn-play { background: #00a884; color: #fff; }
        .wa-message-row:not(.is-outbound) .wa-vn-play { background: #d1d7db; color: #54656f; }
        .wa-message-row:not(.is-outbound) .wa-vn-play:hover { background: #c0c9ce; }
        .wa-vn-wave { flex: 1 1 auto; display: flex; align-items: center; gap: 2px; height: 38px; cursor: pointer; min-width: 0; }
        .wa-vn-wave span { flex: none; width: 2px; border-radius: 2px; background: rgba(0,0,0,.18); transition: background .1s; }
        .is-outbound .wa-vn-wave span.is-played { background: #00a884; }
        .wa-message-row:not(.is-outbound) .wa-vn-wave span.is-played { background: #8696a0; }
        .wa-vn-meta { flex: none; display: flex; flex-direction: column; align-items: flex-end; gap: 2px; }
        .wa-vn-time { font-size: 11px; line-height: 1; color: #667781; font-variant-numeric: tabular-nums; }
        .wa-vn-mic { display: inline-flex; color: #8696a0; }
        .wa-vn-mic svg { width: 13px; height: 13px; }
        .wa-vn-speed { flex: none; border: none; background: none; cursor: pointer; font-size: 12px; font-weight: 500; color: #667781; padding: 4px 2px; min-width: 30px; }
        .wa-vn-speed:hover { color: #00a884; }
        .wa-vn .wa-error { flex-basis: 100%; }
        </style>
    @else
        <a class="wa-document" href="{{ $url }}?download=1"><span class="wa-document-icon"><x-heroicon-o-document-text /></span><span><strong>{{ $media['name'] }}</strong><small>{{ ($media['size'] ?? 0) < 1048576 ? max(1, ceil(($media['size'] ?? 0) / 1024)).' KB' : number_format($media['size'] / 1048576, 1, ',', '.').' MB' }} · {{ strtoupper(pathinfo($media['name'], PATHINFO_EXTENSION)) ?: 'BERKAS' }}</small></span><x-heroicon-o-arrow-down-tray /></a>
    @endif
@elseif ($media)
    <div class="wa-media-pending"><x-dynamic-component :component="($media['state'] ?? '') === 'pending' ? 'heroicon-o-arrow-path' : 'heroicon-o-paper-clip'" class="{{ ($media['state'] ?? '') === 'pending' ? 'wa-spin' : '' }}" /><span>{{ ($media['state'] ?? '') === 'pending' ? 'Menyiapkan lampiran…' : 'Lampiran belum tersedia' }}<small>{{ $media['name'] }}</small></span></div>
    @if (($media['state'] ?? '') !== 'pending')<p class="wa-media-note">{{ $media['error'] ?? 'Periksa lampiran di perangkat outlet.' }}</p>@endif
@else
    <span class="wa-attachment-label"><x-heroicon-o-paper-clip />{{ match ($chatMessage->kind) { 'image' => 'Foto', 'audio' => 'Pesan suara', 'video' => 'Video', 'document' => 'Dokumen', 'sticker' => 'Stiker', default => 'Lampiran' } }}</span>
@endif
