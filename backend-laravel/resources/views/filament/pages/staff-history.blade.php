<div class="space-y-4">
    @forelse ($audits as $audit)
        <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm"><strong>{{ $audit->actor_name ?: 'Owner' }}</strong><time class="text-gray-500">{{ \Carbon\Carbon::parse($audit->created_at)->format('d M Y H:i') }}</time></div>
            <p class="mt-2 text-sm">{{ $audit->reason }}</p>
            @php($before = json_decode($audit->before_data ?? '{}', true) ?? [])
            @php($after = json_decode($audit->after_data ?? '{}', true) ?? [])
            @if ($audit->action === 'permissions_updated')
                <ul class="mt-3 space-y-1 text-sm text-gray-500">
                    @foreach (\App\Support\StaffPermissions::groups() as $group => $permissions)
                        @foreach ($permissions as $key => $definition)
                            @if (($before['staff_permissions'][$key] ?? ($key === 'orders.payments' ? ($before['can_record_payments'] ?? false) : $definition[2])) !== ($after['staff_permissions'][$key] ?? false))
                                <li>{{ $definition[0] }}: {{ ($after['staff_permissions'][$key] ?? false) ? 'Diizinkan' : 'Dinonaktifkan' }}</li>
                            @endif
                        @endforeach
                    @endforeach
                </ul>
            @endif
        </article>
    @empty
        <p class="text-sm text-gray-500">Belum ada perubahan tercatat.</p>
    @endforelse
</div>
