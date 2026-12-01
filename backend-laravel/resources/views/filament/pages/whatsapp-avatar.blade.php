@php
    $interactive = ($context ?? 'details') !== 'list';
    $avatarTag = $interactive ? 'button' : 'span';
@endphp
<{{ $avatarTag }} class="wa-avatar {{ ($large ?? false) ? 'wa-avatar-large' : '' }}" @if ($interactive) type="button" aria-label="Lihat foto profil {{ $contact->display_name }}" :title="photo ? 'Lihat foto profil' : 'Foto profil belum tersedia'" x-on:click="if (photo) $dispatch('wa-open-avatar', { url: $refs.profilePhoto.src, name: @js($contact->display_name) })" @else aria-hidden="true" @endif
    x-data="{ photo: false, attempts: 0, timer: null, init() { this.$nextTick(() => { const img = this.$refs.profilePhoto; if (img && img.complete) this.loaded(img); }); }, destroy() { clearTimeout(this.timer); }, retry(img) { if (this.attempts < 15) { clearTimeout(this.timer); this.timer = setTimeout(() => { img.src = @js(route('whatsapp.avatar', $contact)) + '?v=4&amp;retry=' + (++this.attempts); }, 1600); } }, loaded(img) { if (img.naturalWidth > 1) this.photo = true; else this.retry(img); } }"
  >
    <span class="wa-avatar-fallback" x-show="!photo">@if ($contact->custom_name){{ mb_strtoupper(mb_substr($contact->custom_name, 0, 1)) }}@else<x-heroicon-o-user />@endif</span>
    <img x-ref="profilePhoto" src="{{ route('whatsapp.avatar', $contact) }}?v=4" alt="" decoding="async" :class="{ 'is-loaded': photo }" x-on:load="loaded($el)" x-on:error="retry($el)" />
</{{ $avatarTag }}>
