{{-- $entries: paginator of AuditLog, $actorNames: array<public_id, name> --}}
@php
    use App\Support\Ui\AuditLabels;
    use App\Support\Ui\DisplayFormat;
@endphp

<section class="flex flex-col gap-4" aria-labelledby="audit-heading">
    <h2 id="audit-heading" class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('Riwayat audit') }}</h2>

    <x-ui.table-shell :caption="__('Riwayat audit')" :columns="[__('Waktu'), __('Aksi'), __('Pelaku'), __('Perubahan'), __('Alasan')]">
        @foreach ($entries as $entry)
            <tr wire:key="audit-{{ $entry->public_id }}">
                <td class="px-4 py-3 whitespace-nowrap">{{ DisplayFormat::dateTime($entry->occurred_at, config('app.business_timezone')) }}</td>
                <td class="px-4 py-3">
                    {{ AuditLabels::action($entry->action) }}
                    {{-- The raw code stays available for auditors who match it against the audit export. --}}
                    <span class="block font-mono text-xs text-zinc-600 dark:text-zinc-400">{{ $entry->action }}</span>
                </td>
                <td class="px-4 py-3">
                    {{ $entry->actor_identifier ? ($actorNames[$entry->actor_identifier] ?? $entry->actor_identifier) : __('Sistem') }}
                    @if ($entry->actor_role)
                        <span class="block text-xs text-zinc-600 dark:text-zinc-400">{{ $entry->actor_role }}</span>
                    @endif
                </td>
                <td class="px-4 py-3 text-xs">
                    {{-- Every key is shown, also cleared ones ("Catatan: —"): an emptied field is part of the evidence. --}}
                    @forelse ((array) $entry->after_values as $key => $value)
                        <span class="block"><span class="font-medium">{{ AuditLabels::field((string) $key) }}</span>: {{ AuditLabels::value($value) }}</span>
                    @empty
                        —
                    @endforelse
                </td>
                <td class="px-4 py-3">{{ $entry->reason ?? '—' }}</td>
            </tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state :title="__('Belum ada audit')" />
        </x-slot:empty>
    </x-ui.table-shell>

    {{ $entries->links() }}
</section>
