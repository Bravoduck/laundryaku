<x-filament-panels::page>
    @php
        $outlet = $this->getRecord();
        $canEdit = $this->getResource()::canEdit($outlet);
        $hours = app(\App\Services\OutletOperatingHours::class);
        $status = $hours->status($outlet);
        $today = $hours->hoursText($hours->scheduleFor($outlet, $hours->localTime()));
    @endphp

    <div class="outlet-summary" aria-label="Ringkasan outlet" wire:poll.60s.visible>
        <div>
            <p class="outlet-summary-label">Status outlet saat ini</p>
            <x-filament::badge :color="$status['state'] === 'open' ? 'success' : 'warning'">
                {{ $status['label'] }}
            </x-filament::badge>
        </div>
        <div>
            <p class="outlet-summary-label">Jadwal hari ini</p>
            <p class="outlet-summary-value">{{ $outlet->operational_status === 'closed' ? 'Libur / Tutup sementara' : $today }}</p>
        </div>
        <div>
            <p class="outlet-summary-label">Terakhir diubah</p>
            <p class="outlet-summary-value">{{ $outlet->updated_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Belum tersedia' }}</p>
        </div>
        @if (! $canEdit)
            <x-filament::badge color="gray" icon="heroicon-o-lock-closed">Hanya baca</x-filament::badge>
        @endif
    </div>

    <div
        x-data="{
            get dirty() {
                const data = JSON.parse(JSON.stringify($wire.data))
                if (/^-?\d+$/.test(String(data.pickup_radius_km))) {
                    data.pickup_radius_km = Number(data.pickup_radius_km)
                }
                for (const group of ['weekly_hours', 'special_hours']) {
                    for (const hours of Object.values(data[group] ?? {})) {
                        for (const field of ['opens_at', 'closes_at']) {
                            const match = String(hours[field] ?? '').match(/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2}):\d{2}$/)
                            if (match) hours[field] = match[1]
                        }
                    }
                }
                return window.jsMd5(JSON.stringify(data)) !== $wire.savedDataHash
            }
        }"
        x-on:beforeunload.window="if (dirty && ! $wire.__instance.effects.redirect) { $event.preventDefault(); $event.returnValue = '' }"
        x-on:livewire:navigate.document="if (dirty && ! $wire.__instance.effects.redirect && ! window.confirm(@js(__('filament-panels::unsaved-changes-alert.body')))) { $event.preventDefault() }"
    >
        <x-filament-panels::form
            id="form"
            :wire:key="$this->getId() . '.forms.' . $this->getFormStatePath()"
            wire:submit="save"
        >
            {{ $this->form }}

            @if ($canEdit)
                <div
                    class="outlet-save-bar"
                    x-show="dirty"
                    x-cloak
                    x-transition:enter="outlet-save-enter"
                    x-transition:enter-start="outlet-save-hidden"
                    x-transition:enter-end="outlet-save-visible"
                    x-transition:leave="outlet-save-leave"
                    x-transition:leave-start="outlet-save-visible"
                    x-transition:leave-end="outlet-save-hidden"
                >
                    <div class="outlet-save-status" role="status" aria-live="polite">
                        <x-filament::icon icon="heroicon-o-pencil-square" class="outlet-save-icon" />
                        <div>
                            <p class="outlet-save-title">Ada perubahan belum disimpan</p>
                            <p class="outlet-save-hint">Simpan agar pengaturan terbaru digunakan.</p>
                        </div>
                    </div>
                    <x-filament-panels::form.actions :actions="$this->getCachedFormActions()" />
                </div>
            @endif
        </x-filament-panels::form>
    </div>

    <style>
        .outlet-summary { display: flex; flex-wrap: wrap; align-items: center; gap: 1.25rem 3rem; padding: 1rem 1.25rem; border: 1px solid var(--laundry-border); border-radius: .75rem; background: var(--laundry-surface); }
        .outlet-summary-label { margin-bottom: .4rem; font-size: .75rem; color: var(--laundry-muted); }
        .outlet-summary-value { font-size: .875rem; font-weight: 500; color: var(--laundry-text); }
        .outlet-save-bar { position: sticky; z-index: 10; bottom: 1rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding: 1rem 1.25rem; background: var(--laundry-surface); border: 1px solid var(--laundry-border); border-radius: .75rem; box-shadow: 0 8px 24px rgb(0 0 0 / .1); }
        .outlet-save-status { display: flex; align-items: center; gap: .75rem; min-width: 0; }
        .outlet-save-enter, .outlet-save-leave { transition: opacity 160ms ease, transform 160ms ease; }
        .outlet-save-hidden { opacity: 0; transform: translateY(.5rem); }
        .outlet-save-visible { opacity: 1; transform: translateY(0); }
        .outlet-save-icon { width: 1.25rem; height: 1.25rem; color: var(--laundry-accent); flex-shrink: 0; }
        .outlet-save-title { font-size: .875rem; font-weight: 600; color: var(--laundry-text); }
        .outlet-save-hint { margin-top: .2rem; font-size: .75rem; color: var(--laundry-muted); }
        .outlet-save-bar button:disabled { opacity: .45; cursor: not-allowed; }
        @media (max-width: 640px) {
            .outlet-summary { gap: 1rem; }
            .outlet-summary > div { flex: 1 1 45%; }
            .outlet-save-bar { bottom: max(.5rem, env(safe-area-inset-bottom)); padding: .875rem; gap: .75rem; }
            .outlet-save-bar > div { width: 100%; }
            .outlet-save-bar .fi-form-actions > .fi-ac { display: grid; grid-template-columns: 1fr; gap: .5rem; }
            .outlet-save-bar .fi-form-actions .fi-btn { width: 100%; justify-content: center; min-height: 2.75rem; }
        }
        @media (prefers-reduced-motion: reduce) {
            .outlet-save-enter, .outlet-save-leave { transition: none; }
            .outlet-save-hidden { transform: none; }
        }
    </style>
</x-filament-panels::page>
