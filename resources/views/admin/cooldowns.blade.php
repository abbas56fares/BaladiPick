@extends('layouts.app')

@section('title', 'Cooldowns')

@section('content')
<x-ui.page-header title="Cooldowns"
                  sub="A driver who cancels an order they had accepted is blocked for a period that grows with each cancellation." />

<x-ui.panel title="Locked out right now" :count="$onCooldown->count()" flush>
    @if ($onCooldown->isEmpty())
        <x-ui.empty icon="check" title="Nobody is locked out" />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Driver</th>
                        <th class="px-4 py-3 text-end">Cancellations</th>
                        <th class="px-4 py-3 text-start">Free again at</th>
                        <th class="px-4 py-3 text-start">State</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($onCooldown as $driver)
                        <tr>
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.drivers.show', $driver) }}"
                                   class="font-semibold hover:text-brand">{{ $driver->name }}</a>
                                <span class="block text-xs text-ink-3 capitalize">{{ $driver->vehicle_type }}</span>
                            </td>
                            <td class="px-4 py-3 text-end font-bold tnum">{{ $driver->cancellation_count }}</td>
                            <td class="px-4 py-3 tnum whitespace-nowrap">
                                {{ $driver->cooldown_all_until->format('j M, H:i') }}
                                <span class="block text-xs text-ink-3">{{ $driver->cooldown_all_until->diffForHumans() }}</span>
                            </td>
                            <td class="px-4 py-3">
                                @if ($driver->needsCooldownRelease())
                                    <x-ui.chip tone="crit">Past the limit of {{ $lockoutLimit }}</x-ui.chip>
                                @else
                                    <x-ui.chip tone="warn">Waiting it out</x-ui.chip>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end">
                                <x-ui.button :href="route('admin.drivers.show', $driver)" variant="ghost" size="sm"
                                             icon="refresh">Release</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>

<x-ui.panel title="Who cancels most" :count="$repeatCancellers->count().' drivers with at least one'" flush>
    @if ($repeatCancellers->isEmpty())
        <x-ui.empty icon="flag" title="Nobody has cancelled an accepted order" />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm" data-sortable>
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start" data-sort="text">Driver</th>
                        <th class="px-4 py-3 text-start">Vehicle</th>
                        <th class="px-4 py-3 text-end" data-sort="num">Cancellations</th>
                        <th class="px-4 py-3 text-start">Currently</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($repeatCancellers as $driver)
                        <tr>
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.drivers.show', $driver) }}"
                                   class="font-semibold hover:text-brand">{{ $driver->name }}</a>
                            </td>
                            <td class="px-4 py-3 capitalize text-ink-2">{{ $driver->vehicle_type }}</td>
                            <td class="px-4 py-3 text-end font-bold tnum
                                       {{ $driver->cancellation_count >= $lockoutLimit ? 'text-crit' : '' }}">
                                {{ $driver->cancellation_count }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($driver->isOnCooldown())
                                    <x-ui.chip tone="crit">Locked out</x-ui.chip>
                                @else
                                    <x-ui.chip tone="good">Working</x-ui.chip>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end">
                                <x-ui.button :href="route('admin.drivers.show', $driver)" variant="ghost" size="sm">Open</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>
@endsection
