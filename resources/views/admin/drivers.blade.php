@extends('layouts.app')

@section('title', 'Drivers')

@section('content')
<x-ui.page-header title="Drivers" :sub="$drivers->total().' drivers'" />

<x-ui.panel flush>
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2 w-full">
            <x-ui.input name="search" value="{{ request('search') }}" placeholder="Name, email, phone or licence"
                        class="w-full sm:w-64" />

            {{-- One filter, where there used to be three separate screens with
                 three near-identical controller methods and views. --}}
            <x-ui.select name="vehicle" class="w-auto">
                <option value="">Any vehicle</option>
                @foreach (['bike', 'car', 'pickup'] as $type)
                    <option value="{{ $type }}" @selected($vehicle === $type)>
                        {{ ucfirst($type) }} ({{ $vehicleCounts[$type] ?? 0 }})
                    </option>
                @endforeach
            </x-ui.select>

            <x-ui.select name="state" class="w-auto">
                <option value="">Any state</option>
                <option value="pending" @selected($state === 'pending')>Not verified</option>
                <option value="verified" @selected($state === 'verified')>Verified</option>
                <option value="cooldown" @selected($state === 'cooldown')>On cooldown</option>
            </x-ui.select>

            <x-ui.button variant="ghost" size="sm" icon="search">Filter</x-ui.button>

            @if (request()->hasAny(['search', 'vehicle', 'state']))
                <x-ui.button :href="route('admin.drivers')" variant="quiet" size="sm">Clear</x-ui.button>
            @endif
        </form>
    </x-slot:actions>

    @if ($drivers->isEmpty())
        <x-ui.empty icon="truck" title="No drivers match that" body="Try a different search, or clear the filters." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Driver</th>
                        <th class="px-4 py-3 text-start">Vehicle</th>
                        <th class="px-4 py-3 text-end">Delivered</th>
                        <th class="px-4 py-3 text-end">Cancellations</th>
                        <th class="px-4 py-3 text-start">State</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($drivers as $driver)
                        <tr>
                            <td class="px-4 py-3">
                                <span class="flex items-center gap-2.5">
                                    <span class="grid place-items-center size-8 rounded-control bg-sunken text-ink-2 text-[11px] font-bold shrink-0">
                                        {{ $driver->initials() }}
                                    </span>
                                    <span class="min-w-0">
                                        <a href="{{ route('admin.drivers.show', $driver) }}"
                                           class="block font-semibold truncate hover:text-brand">{{ $driver->name }}</a>
                                        <span class="block text-xs text-ink-3 truncate">{{ $driver->email }}</span>
                                    </span>
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="flex items-center gap-1.5 capitalize">
                                    <x-icon :name="$driver->vehicle_type === 'bike' ? 'bike' : ($driver->vehicle_type === 'car' ? 'car' : 'truck')"
                                            class="size-4 text-ink-3" />
                                    {{ $driver->vehicle_type ?? 'none set' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-end tnum">{{ $driver->delivered_count }}</td>
                            <td class="px-4 py-3 text-end tnum {{ $driver->cancellation_count > 2 ? 'text-warn font-semibold' : 'text-ink-2' }}">
                                {{ $driver->cancellation_count ?? 0 }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($driver->isOnCooldown())
                                    <x-ui.chip tone="crit">On cooldown</x-ui.chip>
                                @elseif (! $driver->verified)
                                    <x-ui.chip tone="warn">Not verified</x-ui.chip>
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

{{ $drivers->links() }}
@endsection
