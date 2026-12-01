<x-filament::modal id="wa-avatar-viewer" width="3xl">
    <x-slot name="heading">Foto profil</x-slot>
    <div class="wa-avatar-viewer"><img :src="avatarViewer?.url" :alt="'Foto profil ' + (avatarViewer?.name || 'pelanggan')" /><p x-text="avatarViewer?.name"></p></div>
</x-filament::modal>
@if ($canDelete)
    <x-filament::modal id="wa-delete-message" width="md">
        <x-slot name="heading">Hapus pesan?</x-slot>
        <x-slot name="description">{{ auth()->user()->isStaff() ? 'Pesan akan diberi tanda dihapus. Isi pesan dan lampiran aslinya tetap tersimpan agar owner dapat memeriksanya. Pesan di WhatsApp pelanggan tetap tersedia.' : 'Hapus dari panel berlaku untuk tim outlet. Pesan pada WhatsApp pelanggan tetap tersimpan kecuali Anda memilih hapus untuk semua orang.' }}</x-slot>
        <form wire:submit="deleteMessage" class="wa-modal-form">
            @if (auth()->user()->isOwner() && $deleteTarget?->direction === 'outbound' && $deleteTarget?->provider_id && !in_array($deleteTarget?->status, ['failed', 'pending', 'unknown']))
                <label class="wa-checkbox-label"><input type="checkbox" wire:model="deleteEveryone" />Hapus juga untuk semua orang di WhatsApp</label>
                <p class="wa-field-hint">WhatsApp menentukan apakah pesan masih dapat dihapus untuk semua orang.</p>
            @endif
            @error('messageAction')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
            <div class="wa-modal-actions"><x-filament::button color="gray" type="button" x-on:click="$dispatch('close-modal', { id: 'wa-delete-message' })">Batal</x-filament::button><x-filament::button color="danger" type="submit" wire:loading.attr="disabled" wire:target="deleteMessage">Hapus pesan</x-filament::button></div>
        </form>
    </x-filament::modal>
@endif
<x-filament::modal id="wa-forward-message" width="md">
    <x-slot name="heading">Teruskan pesan</x-slot>
    <x-slot name="description">Pilih kontak tujuan. Percakapan tujuan yang masih otomatis akan diambil alih oleh Anda untuk mengirim pesan ini.</x-slot>
    <form wire:submit="forwardMessage" class="wa-modal-form" x-data="{ contactQuery: '' }">
        <label for="wa-forward-filter">Cari kontak</label><input id="wa-forward-filter" type="search" x-model="contactQuery" placeholder="Nama penanda atau nomor" />
        <div class="wa-forward-contacts">
            @forelse ($forwardContacts as $contact)
                <label class="wa-forward-contact" x-show="@js(mb_strtolower($contact->display_name.' '.$contact->phone)).includes(contactQuery.toLowerCase())">
                    <input type="radio" name="forward-contact" wire:model="forwardConversationId" value="{{ $contact->id }}" x-on:change="$wire.forwardPhone = ''" @disabled($contact->assigned_user_id && $contact->assigned_user_id !== auth()->id()) />
                    <span><strong>{{ $contact->display_name }}</strong><small>+{{ $contact->phone }}{{ $contact->assigned_user_id && $contact->assigned_user_id !== auth()->id() ? ' · Ditangani petugas lain' : '' }}</small></span>
                </label>
            @empty<p class="wa-field-hint">Masukkan nomor WhatsApp tujuan di bawah.</p>@endforelse
        </div>
        <label for="wa-forward-phone">Atau nomor tujuan baru</label><input id="wa-forward-phone" type="tel" wire:model="forwardPhone" maxlength="30" placeholder="0812 3456 7890" x-on:input="$wire.forwardConversationId = null" />
        @error('forwardPhone')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
        @error('phone')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
        @error('body')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
        @error('messageAction')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
        <div class="wa-modal-actions"><x-filament::button color="gray" type="button" x-on:click="$dispatch('close-modal', { id: 'wa-forward-message' })">Batal</x-filament::button><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="forwardMessage">Teruskan</x-filament::button></div>
    </form>
</x-filament::modal>
<x-filament::modal id="wa-manage-replies" width="3xl">
    <x-slot name="heading">Balasan cepat</x-slot>
    <x-slot name="description">Simpan pesan yang sering digunakan. Balasan cepat digunakan bersama oleh tim outlet dan selalu bisa disesuaikan sebelum dikirim.</x-slot>
    <div class="wa-reply-manager">
        <div class="wa-reply-library"><button type="button" class="wa-label-action" wire:click="editQuickReply"><x-heroicon-o-plus />Tambah balasan cepat</button>
            @forelse ($quickReplies as $reply)
                <div class="wa-reply-library-item {{ $quickReplyId === $reply->id ? 'is-active' : '' }}" wire:key="wa-reply-library-{{ $reply->id }}">
                    <button type="button" wire:click="editQuickReply({{ $reply->id }})" aria-label="Edit {{ $reply->title }}"><strong>{{ $reply->title }}</strong><small>/{{ $reply->shortcut }}</small></button>
                    <button type="button" class="wa-icon-button" wire:click="deleteQuickReply({{ $reply->id }})" wire:confirm="Hapus balasan cepat ini?" aria-label="Hapus balasan cepat {{ $reply->title }}"><x-heroicon-o-trash /></button>
                </div>
            @empty<p class="wa-field-hint">Belum ada balasan cepat. Tambahkan pesan pertama Anda.</p>@endforelse
        </div>
        <form wire:submit="saveQuickReply" class="wa-modal-form wa-reply-editor">
            <fieldset wire:loading.attr="disabled" wire:target="editQuickReply,saveQuickReply">
            <h3>{{ $quickReplyId ? 'Edit balasan cepat' : 'Tambah balasan cepat' }}</h3>
            <label for="wa-reply-title">Nama balasan</label><input id="wa-reply-title" type="text" wire:model="quickReplyTitle" maxlength="80" placeholder="Contoh: Jam operasional" required />
            @error('quickReplyTitle')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
            <label for="wa-reply-shortcut">Pintasan</label><input id="wa-reply-shortcut" type="text" wire:model="quickReplyShortcut" maxlength="40" placeholder="jam_buka" required />
            <p class="wa-field-hint">Huruf kecil, angka, tanda hubung, atau garis bawah. Ketik / pada chat untuk memilih pintasan.</p>
            @error('quickReplyShortcut')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
            <label for="wa-reply-body">Isi pesan</label><textarea id="wa-reply-body" wire:model="quickReplyBody" rows="6" maxlength="4000" placeholder="Tulis pesan balasan cepat…" required></textarea>
            @error('quickReplyBody')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
            <div class="wa-modal-actions"><x-filament::button color="gray" type="button" wire:target="saveQuickReply" x-on:click="$dispatch('close-modal', { id: 'wa-manage-replies' })">Tutup</x-filament::button><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveQuickReply">Simpan balasan</x-filament::button></div>
            </fieldset>
        </form>
    </div>
</x-filament::modal>
