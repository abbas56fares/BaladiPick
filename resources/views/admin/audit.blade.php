@extends('layouts.app')

@section('title', 'Audit log')

@section('content')
<x-ui.page-header title="Audit log"
                  sub="Every operator action: verifying, disabling, moving points, changing a price, releasing a cooldown." />

<x-ui.panel flush>
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2 w-full">
            <x-ui.select name="action" class="w-auto">
                <option value="">Everything</option>
                @foreach ($actionGroups as $group)
                    <option value="{{ $group }}" @selected(request('action') === $group)>{{ ucfirst($group) }}</option>
                @endforeach
            </x-ui.select>

            <x-ui.button variant="ghost" size="sm" icon="search">Filter</x-ui.button>

            @if (request('action'))
                <x-ui.button :href="route('admin.audit')" variant="quiet" size="sm">Clear</x-ui.button>
            @endif
        </form>
    </x-slot:actions>

    @if ($logs->isEmpty())
        <x-ui.empty icon="list" title="Nothing recorded yet"
                    body="This fills up as you verify accounts, move points and change settings." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">When</th>
                        <th class="px-4 py-3 text-start">Who</th>
                        <th class="px-4 py-3 text-start">Action</th>
                        <th class="px-4 py-3 text-start">What changed</th>
                        <th class="px-4 py-3 text-start">Note</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($logs as $log)
                        <tr>
                            <td class="px-4 py-3 text-ink-2 whitespace-nowrap tnum">{{ $log->created_at->format('j M Y, H:i') }}</td>
                            <td class="px-4 py-3">
                                <span class="font-semibold">{{ $log->user?->name ?? 'unknown' }}</span>
                                @if ($log->ip_address)
                                    <span class="block text-xs text-ink-3 tnum">{{ $log->ip_address }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-semibold">{{ $log->actionLabel() }}</span>
                                @if ($log->subject_type)
                                    <span class="block text-xs text-ink-3">
                                        {{ class_basename($log->subject_type) }} #{{ $log->subject_id }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($log->changes)
                                    <ul class="flex flex-col gap-0.5 text-xs">
                                        @foreach ($log->changes as $field => $change)
                                            <li class="tnum">
                                                <span class="text-ink-2">{{ str_replace('_', ' ', $field) }}:</span>
                                                <span class="text-ink-3 line-through">{{ $change['from'] ?? '—' }}</span>
                                                →
                                                <span class="font-semibold">{{ $change['to'] ?? '—' }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="text-ink-3">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-ink-2">{{ $log->note ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>

{{ $logs->links() }}
@endsection
