@php
    $deviceState = $connection['state'];
    $deviceBusy = in_array($deviceState, ['starting', 'connecting', 'reconnecting', 'logging_out']);
    $canLinkDevice = in_array($deviceState, ['idle', 'offline', 'logged_out', 'session_invalid', 'qr_expired', 'code_expired']);
    $deviceTargets = 'connectDevice,reconnectDevice,requestLogout,logoutDevice,cancelLogout,requestPairingCode,showQrLogin';
@endphp
<x-filament::modal id="wa-connection" width="3xl" :close-button="false" aria-labelledby="wa-device-heading"
    :extra-modal-window-attribute-bag="new \Illuminate\View\ComponentAttributeBag(['class' => 'wa-device-window'])">
    <x-slot name="header">
        <div class="wa-device-header" wire:ignore>
            <div class="wa-device-title"><span class="wa-device-brand-icon"><x-heroicon-o-device-phone-mobile /></span><div><h2 id="wa-device-heading">Perangkat WhatsApp</h2><p>Nomor outlet untuk percakapan pelanggan.</p></div></div>
            <button type="button" class="wa-device-close" aria-label="Tutup perangkat WhatsApp" x-on:click="$dispatch('close-modal', { id: 'wa-connection' })"><x-heroicon-o-x-mark /></button>
        </div>
    </x-slot>
    <div class="wa-connection-content" wire:key="wa-device-content" wire:poll.2s.visible="refreshConnection">
        @if ($logoutConfirm)
            <div class="wa-device-confirm" wire:key="wa-device-confirm">
                <span class="wa-device-state-icon is-danger"><x-heroicon-o-arrow-left-on-rectangle /></span>
                <h3>{{ $logoutPhone ? 'Logout nomor outlet?' : 'Batalkan penautan?' }}</h3>
                @if ($logoutPhone)<p class="wa-device-confirm-number">+{{ $logoutPhone }}</p>@endif
                <p class="wa-device-description">{{ $logoutPhone ? 'Pesan dan balasan otomatis akan berhenti sampai nomor ditautkan kembali.' : 'Kode QR ini tidak bisa digunakan lagi. Anda dapat menyiapkan kode baru kapan saja.' }}</p>
                <div class="wa-device-retained"><x-heroicon-o-check-circle /><span>Riwayat chat dan data order tetap tersimpan.</span></div>
            </div>
        @elseif ($deviceState === 'connected')
            <div class="wa-device-summary" wire:key="wa-device-connected">
                <span class="wa-device-account-icon"><x-heroicon-o-device-phone-mobile /></span>
                <div class="wa-device-account"><span class="wa-device-label">Nomor outlet</span><h3>+{{ $connection['phone'] }}</h3></div>
                <span class="wa-device-status"><span></span>Terhubung</span>
                <p>Siap menerima dan membalas pesan pelanggan.</p>
            </div>
            <div class="wa-linked-device"><span><x-heroicon-o-computer-desktop /></span><div><h4>Laundryaku Admin</h4><p>Pesan pelanggan dan balasan otomatis aktif.</p></div><x-heroicon-o-check-circle /></div>
            <div class="wa-device-actions" wire:key="wa-device-actions">
                <div class="wa-device-action">
                    <x-heroicon-o-arrow-path class="wa-device-action-icon" />
                    <div><h4>Pulihkan koneksi</h4><p>Jika pesan terlambat atau tidak masuk.</p></div>
                    <button type="button" class="wa-device-button is-secondary" aria-label="Pulihkan koneksi" wire:click="reconnectDevice" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}">
                        <span wire:loading.remove wire:target="reconnectDevice">Pulihkan</span><span wire:loading wire:target="reconnectDevice">Memulihkan…</span>
                    </button>
                </div>
                <div class="wa-device-action">
                    <x-heroicon-o-arrow-left-on-rectangle class="wa-device-action-icon" />
                    <div><h4>Logout perangkat</h4><p>Lepaskan nomor untuk ditautkan ulang atau diganti.</p></div>
                    <button type="button" class="wa-device-button is-danger-outline" aria-label="Logout perangkat" wire:click="requestLogout" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}">Logout</button>
                </div>
            </div>
        @elseif ($loginMethod === 'phone' || $deviceState === 'pairing_code')
            @if ($loginStep === 'code' && !empty($connection['pairing_code']))
                <div class="wa-phone-login" wire:key="wa-phone-code-{{ $connection['pairing_code'] }}">
                    <h3>Masukkan kode di ponsel</h3>
                    <p class="wa-device-description">Menautkan WhatsApp <strong>+{{ $connection['pairing_phone'] ?? '' }}</strong></p>
                    <div class="wa-phone-code" aria-label="Kode penautan {{ $connection['pairing_code'] }}">
                        @foreach (str_split($connection['pairing_code']) as $character)@if ($loop->index === 4)<span class="wa-code-divider" aria-hidden="true">−</span>@endif<kbd>{{ $character }}</kbd>@endforeach
                    </div>
                    <p class="wa-device-qr-note">Kode hanya untuk menautkan nomor outlet. Jika kedaluwarsa, minta kode baru.</p>
                    <ol class="wa-device-steps"><li><span>Buka <strong>WhatsApp</strong> di ponsel outlet.</span></li><li><span>Buka <strong>Setelan</strong> atau menu <strong>⋮</strong>, lalu <strong>Perangkat tertaut</strong>.</span></li><li><span>Pilih <strong>Tautkan perangkat</strong>, lalu <strong>Tautkan dengan nomor telepon</strong>.</span></li><li><span>Masukkan kode di atas pada ponsel Anda.</span></li></ol>
                    <button type="button" class="wa-text-action" wire:click="showPhoneLogin" x-on:click="$nextTick(() => $el.closest('.wa-phone-login')?.querySelector('input')?.focus())">Gunakan nomor lain</button>
                </div>
            @else
                <form wire:submit="requestPairingCode" class="wa-phone-login wa-modal-form" wire:key="wa-phone-form">
                    <h3>Masukkan nomor telepon</h3><p class="wa-device-description">Gunakan nomor WhatsApp outlet yang ingin ditautkan.</p>
                    <div class="wa-phone-fields"><div class="wa-country"><span>🇮🇩</span> Indonesia <span>+62</span></div><label for="wa-link-phone">Nomor WhatsApp</label><input id="wa-link-phone" type="tel" inputmode="tel" wire:model="pairingPhone" maxlength="30" placeholder="0812 3456 7890" autocomplete="tel" required />
                    @error('pairingPhone')<p class="wa-error" role="alert">{{ $message }}</p>@enderror
                    @if ($deviceState === 'code_expired')<p class="wa-error" role="status">Kode sebelumnya sudah kedaluwarsa. Minta kode baru untuk melanjutkan.</p>@endif
                    <button type="submit" class="wa-device-button is-primary" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}"><span wire:loading.remove wire:target="requestPairingCode">Dapatkan kode</span><span wire:loading wire:target="requestPairingCode">Menyiapkan kode…</span></button></div>
                </form>
            @endif
        @elseif ($connection['qr'])
            <div class="wa-device-pairing" wire:key="wa-device-pairing">
                <div class="wa-pairing-instructions"><h3>Tautkan nomor outlet</h3>
                    <p class="wa-device-description">Gunakan WhatsApp di ponsel outlet untuk memindai kode QR.</p>
                    <ol class="wa-device-steps"><li><span>Buka <strong>WhatsApp</strong> di ponsel.</span></li><li><span>Buka <strong>Setelan</strong> atau menu <strong>⋮</strong>, lalu pilih <strong>Perangkat tertaut</strong>.</span></li><li><span>Ketuk <strong>Tautkan perangkat</strong> dan pindai kode di samping.</span></li></ol>
                    <p class="wa-device-qr-note"><x-heroicon-o-arrow-path />Kode diperbarui otomatis saat diperlukan.</p>
                </div>
                <div class="wa-pairing-code"><div class="wa-device-qr-frame"><img class="wa-qr" src="{{ $connection['qr'] }}" alt="QR untuk menghubungkan WhatsApp outlet" /></div><span>Pindai dengan ponsel outlet</span></div>
            </div>
        @else
            <div class="wa-device-state" wire:key="wa-device-status">
                <span @class(['wa-device-state-icon', 'is-progress' => $deviceBusy])>
                    @if ($deviceBusy)<x-heroicon-o-arrow-path class="wa-spin" />
                    @elseif ($deviceState === 'qr_expired')<x-heroicon-o-qr-code />
                    @elseif (in_array($deviceState, ['conflict', 'blocked', 'configuration_error', 'needs_restart', 'unavailable', 'error']))<x-heroicon-o-signal-slash />
                    @else<x-heroicon-o-device-phone-mobile />@endif
                </span>
                <h3>{{ match ($deviceState) {
                    'starting' => 'Menyiapkan layanan WhatsApp…',
                    'connecting' => 'Menyiapkan koneksi…',
                    'reconnecting' => 'Memulihkan koneksi otomatis…',
                    'logging_out' => 'Melepas perangkat…',
                    'logged_out' => 'Perangkat sudah logout',
                    'qr_expired' => 'Kode QR sudah kedaluwarsa',
                    'session_invalid' => 'Tautkan kembali nomor outlet',
                    'conflict' => 'Nomor aktif di koneksi lain',
                    'blocked' => 'Koneksi ditolak WhatsApp',
                    'needs_restart' => 'Layanan perlu diperbarui',
                    'configuration_error' => 'Pengaturan koneksi perlu diperiksa',
                    'unavailable', 'error' => 'Koneksi belum tersedia',
                    default => 'Hubungkan nomor outlet',
                } }}</h3>
                <p class="wa-device-description">{{ match ($deviceState) {
                    'starting', 'connecting' => 'Tunggu sebentar. Koneksi atau kode QR akan muncul di sini.',
                    'reconnecting' => 'Sesi tetap tersimpan. Pastikan internet outlet aktif; kami akan mencoba menyambungkan kembali.',
                    'logging_out' => 'Menunggu konfirmasi dari WhatsApp.',
                    'logged_out' => 'Hubungkan kembali nomor yang sama atau tautkan nomor outlet lain.',
                    'session_invalid' => 'Sesi sebelumnya sudah tidak aktif. Pindai QR baru untuk terhubung kembali.',
                    'qr_expired' => 'Siapkan kode QR baru, lalu pindai dengan ponsel outlet.',
                    'conflict' => 'Hentikan koneksi pada layanan lain, lalu pulihkan koneksi di sini.',
                    'blocked' => 'Periksa akun WhatsApp pada ponsel outlet sebelum mencoba kembali.',
                    'needs_restart', 'configuration_error' => 'Hubungi pengelola aplikasi untuk memeriksa layanan.',
                    'unavailable', 'error' => 'Coba pulihkan koneksi. Jika belum berhasil, hubungi pengelola aplikasi.',
                    default => 'Tautkan WhatsApp outlet untuk menerima dan membalas pesan pelanggan.',
                } }}</p>
            </div>
        @endif
        @error('device')<div class="wa-device-error" role="alert"><x-heroicon-o-exclamation-circle /><p>{{ $message }}</p></div>@enderror
    </div>
    <x-slot name="footer">
        <div class="wa-device-footer" wire:key="wa-device-footer">
            @if ($logoutConfirm)
                <button type="button" class="wa-device-button is-secondary" wire:click="cancelLogout" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}">Batal</button>
                <button type="button" class="wa-device-button is-danger" wire:click="logoutDevice" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}">
                    <span wire:loading.remove wire:target="logoutDevice">{{ $logoutPhone ? 'Ya, logout' : 'Ya, batalkan' }}</span>
                    <span wire:loading wire:target="logoutDevice">{{ $logoutPhone ? 'Logout…' : 'Membatalkan…' }}</span>
                </button>
            @elseif ($deviceState === 'connected')
                <span class="wa-device-auto-note"><x-heroicon-o-check-circle />Status diperbarui otomatis</span>
                <button type="button" class="wa-device-button is-secondary wa-device-dismiss" x-on:click="$dispatch('close-modal', { id: 'wa-connection' })">Selesai</button>
            @elseif ($loginMethod === 'phone' || $deviceState === 'pairing_code')
                <button type="button" class="wa-device-cancel" wire:click="showQrLogin" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}">Tautkan dengan kode QR</button>
                <button type="button" class="wa-device-button is-secondary" x-on:click="$dispatch('close-modal', { id: 'wa-connection' })">Tutup</button>
            @elseif ($connection['qr'])
                <button type="button" class="wa-text-action" wire:click="showPhoneLogin">Tautkan dengan nomor telepon</button>
                <button type="button" class="wa-device-cancel" wire:click="requestLogout" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}">Batalkan penautan</button>
                <button type="button" class="wa-device-button is-secondary wa-device-dismiss" x-on:click="$dispatch('close-modal', { id: 'wa-connection' })">Tutup</button>
            @else
                <button type="button" class="wa-device-button is-secondary wa-device-dismiss" x-on:click="$dispatch('close-modal', { id: 'wa-connection' })">Tutup</button>
                @if ($canLinkDevice)
                    <button type="button" class="wa-text-action" wire:click="showPhoneLogin">Tautkan dengan nomor telepon</button>
                    <button type="button" class="wa-device-button is-primary" wire:click="connectDevice" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}">
                        <span wire:loading.remove wire:target="connectDevice">Hubungkan WhatsApp</span><span wire:loading wire:target="connectDevice">Menyiapkan…</span>
                    </button>
                @elseif (! in_array($deviceState, ['starting', 'logging_out', 'configuration_error', 'needs_restart']))
                    <button type="button" class="wa-device-button is-secondary" wire:click="reconnectDevice" wire:loading.attr="disabled" wire:target="{{ $deviceTargets }}">
                        <span wire:loading.remove wire:target="reconnectDevice">Pulihkan koneksi</span><span wire:loading wire:target="reconnectDevice">Memulihkan…</span>
                    </button>
                @endif
            @endif
        </div>
    </x-slot>
</x-filament::modal>
