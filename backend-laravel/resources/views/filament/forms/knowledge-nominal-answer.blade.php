<div class="rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
    <p class="text-sm text-gray-700 dark:text-gray-200">
        FAQ ini hanya mengenali pertanyaan pelanggan. Jawaban mengambil nominal terbaru dari
        <strong>{{ $masterName }}</strong> saat pelanggan bertanya.
        Anda tidak perlu menulis atau menyalin nominal di Knowledge Base.
    </p>
    <div style="margin-top: 0.75rem">
        <x-filament::button tag="a" :href="$masterUrl" color="gray" size="sm" icon="heroicon-o-arrow-top-right-on-square">
            Kelola {{ $masterName }}
        </x-filament::button>
    </div>
    <details class="text-sm" style="margin-top: 1rem">
        <summary class="cursor-pointer font-medium text-gray-950 dark:text-white">Pratinjau jawaban dari database</summary>
        <p class="text-xs text-gray-500 dark:text-gray-400" style="margin-top: 0.5rem">Contoh berdasarkan pertanyaan utama dan data saat formulir dimuat. Pratinjau ini tidak disimpan sebagai teks FAQ. Uji variasi pelanggan di Uji Chatbot.</p>
        <div class="text-gray-700 dark:text-gray-200" style="white-space: pre-wrap; margin-top: 0.75rem">{{ $preview }}</div>
    </details>
</div>
