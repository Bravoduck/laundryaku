<x-filament-panels::page>
    <x-filament::grid :default="1" :xl="3" class="gap-6 items-start">
        <x-filament::grid.column :default="1" :xl="2">
            <x-filament::section heading="Simulasi jawaban pelanggan" description="Uji pertanyaan tanpa mengirim pesan WhatsApp. Simulasi ini tidak membuka order pribadi pelanggan.">
                <form wire:submit="simulate" class="space-y-4">
                    <label for="chatbot-question" class="block text-sm font-medium">Pertanyaan</label>
                    <textarea id="chatbot-question" wire:model="message" rows="3" maxlength="2000" required
                        class="chatbot-question w-full rounded-lg"
                        placeholder="Contoh: berapa harga setrika saja?"></textarea>
                    @error('message') <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="simulate">
                        <span wire:loading.remove wire:target="simulate">Uji jawaban</span>
                        <span wire:loading wire:target="simulate">Memeriksa pertanyaan…</span>
                    </x-filament::button>
                </form>
            </x-filament::section>
        </x-filament::grid.column>
        <x-filament::grid.column :default="1" :xl="1">
            <x-filament::section heading="Status sinkronisasi FAQ">
                <p class="text-sm leading-6">{{ ($sync['needs_sync'] ?? true) ? 'Ada perubahan yang belum disinkronkan. Sinkronisasi otomatis dicoba pada pertanyaan berikutnya atau lewat tombol Sinkronkan FAQ.' : 'FAQ pelanggan sudah disinkronkan.' }}</p>
                <p class="chatbot-sync-message mt-2 text-sm">{{ $sync['message'] ?? '' }}</p>
            </x-filament::section>
        </x-filament::grid.column>
    </x-filament::grid>
    @if ($result)
        <x-filament::section heading="Jawaban chatbot">
            <div style="white-space: pre-wrap">{{ $result['answer'] }}</div>
        </x-filament::section>
        <x-filament::section heading="Analisis cosine similarity" description="Aturan lokal untuk sapaan, moderasi, dan status order tidak menghasilkan skor cosine. Skor FAQ merupakan hasil pencarian TF-IDF.">
            <p>Jenis respons: {{ $result['response_type'] }} · Skor: {{ number_format($result['score'], 4) }}</p>
            <p>Pertanyaan terpilih: {{ $result['matched_question'] ?? '—' }}</p>
            <pre class="mt-4 text-sm" style="white-space: pre-wrap; overflow-wrap: anywhere">{{ json_encode($result['similarity_debug'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
        </x-filament::section>
    @endif
</x-filament-panels::page>
