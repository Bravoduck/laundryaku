<x-filament-widgets::widget>
    <x-filament::section
        heading="Aksi Cepat"
        description="Buka pekerjaan yang sering digunakan."
    >
        <div class="flex flex-col gap-3">
            @foreach ($actions as $action)
                <a
                    wire:navigate.hover
                    href="{{ $action['url'] }}"
                    class="group flex min-h-[4.75rem] items-center gap-3 rounded-lg border border-gray-200 bg-gray-50/70 px-4 py-3 text-left transition hover:border-primary-300 hover:bg-white dark:border-white/10 dark:bg-white/5 dark:hover:bg-white/10"
                >
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary-500/10 text-primary-600 dark:bg-primary-400/10 dark:text-primary-400">
                        <x-filament::icon :icon="$action['icon']" class="h-5 w-5" />
                    </span>

                    <span class="min-w-0">
                        <span class="block text-sm font-semibold leading-5 text-gray-950 dark:text-white">
                            {{ $action['label'] }}
                        </span>

                        <span class="mt-1 block text-xs leading-5 text-gray-500 dark:text-gray-400">
                            {{ $action['description'] }}
                        </span>
                    </span>
                </a>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
