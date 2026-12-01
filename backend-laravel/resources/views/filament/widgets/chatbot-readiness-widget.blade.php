<x-filament-widgets::widget wire:poll.30s.visible>
    <x-filament::section
        heading="Ringkasan FAQ Chatbot"
        description="Lihat FAQ aktif, draf, dan topik yang sudah memiliki jawaban."
        collapsible
        collapsed
    >
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
                <p class="text-sm font-medium leading-5 text-gray-500 dark:text-gray-400">FAQ aktif</p>
                <p class="mt-2 text-2xl font-semibold leading-none text-gray-950 dark:text-white">
                    {{ $readiness['active_entries'] }}
                </p>
            </div>
            <div class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
                <p class="text-sm font-medium leading-5 text-gray-500 dark:text-gray-400">FAQ draf</p>
                <p class="mt-2 text-2xl font-semibold leading-none text-gray-950 dark:text-white">
                    {{ $readiness['pending_review_entries'] }}
                </p>
                <a wire:navigate.hover href="{{ \App\Filament\Resources\KnowledgeBaseResource::getUrl(parameters: ['tableFilters' => ['publication_status' => ['value' => 'draft']]], panel: 'admin') }}" class="mt-2 inline-flex text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">
                    Tinjau draf
                </a>
            </div>
            <div class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
                <p class="text-sm font-medium leading-5 text-gray-500 dark:text-gray-400">Topik dengan FAQ aktif</p>
                <p class="mt-2 text-2xl font-semibold leading-none text-gray-950 dark:text-white">
                    {{ $readiness['covered_core_categories'] }}/{{ $readiness['core_categories_total'] }}
                </p>
            </div>
        </div>

        @if ($missingCategoryLabels !== [])
            <p class="mt-4 text-sm leading-5 text-gray-600 dark:text-gray-400">
                Topik yang belum memiliki FAQ aktif: {{ implode(', ', $missingCategoryLabels) }}.
            </p>
        @endif
        <p class="mt-2 text-sm leading-5 text-gray-600 dark:text-gray-400">
            Tambahkan FAQ sesuai pertanyaan pelanggan dan kebijakan outlet. Satu jawaban yang lengkap dapat cukup untuk satu topik.
        </p>
    </x-filament::section>
</x-filament-widgets::widget>
