<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    @php($activities = $getRecord()->activities()->with('changedBy')->paginate(15, ['*'], 'historyPage'))
    <div class="space-y-4">
        @forelse ($activities as $activity)
            <div class="border-l-2 border-gray-200 pl-4 dark:border-gray-700" wire:key="order-activity-{{ $activity->id }}">
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $activity->label }}</p>
                    <time class="text-xs text-gray-500 dark:text-gray-400">{{ $activity->created_at->format('d/m/Y H:i') }}</time>
                </div>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $activity->changedBy?->name ?? 'Sistem / akun sebelumnya' }}</p>
                @if ($activity->reason)
                    <p class="mt-2 break-words whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $activity->reason }}</p>
                @endif
                @if ($activity->action === 'note_added')
                    <p class="mt-2 break-words whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $activity->after_data['note'] ?? '' }}</p>
                @endif
                @if ($activity->display_changes && $activity->action !== 'created')
                    <details class="mt-2 text-sm">
                        <summary class="cursor-pointer text-primary-600 dark:text-primary-400">Lihat perubahan</summary>
                        <dl class="mt-3 space-y-3">
                            @foreach ($activity->display_changes as $change)
                                <div class="grid gap-1 sm:grid-cols-3 sm:gap-3">
                                    <dt class="font-medium text-gray-700 dark:text-gray-300">{{ $change['label'] }}</dt>
                                    <dd class="break-words text-gray-500 dark:text-gray-400"><span class="text-xs">Sebelum: </span>{{ $change['before'] }}</dd>
                                    <dd class="break-words text-gray-950 dark:text-white"><span class="text-xs">Sesudah: </span>{{ $change['after'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada aktivitas tercatat untuk order ini.</p>
        @endforelse
        {{ $activities->links() }}
    </div>
</x-dynamic-component>
