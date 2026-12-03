@extends('layouts.app')

@section('title', 'Reports')

@section('content')
@php $exportQuery = ['from' => $snapshot->from()->toDateString(), 'to' => $snapshot->to()->toDateString()]; @endphp

<x-ui.page-header title="Reports"
                  :sub="$snapshot->from()->format('j M Y').' – '.$snapshot->to()->format('j M Y')">
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-ui.field label="From">
                <x-ui.input type="date" name="from" value="{{ $snapshot->from()->toDateString() }}" class="w-auto" />
            </x-ui.field>
            <x-ui.field label="To">
                <x-ui.input type="date" name="to" value="{{ $snapshot->to()->toDateString() }}" class="w-auto" />
            </x-ui.field>
            <x-ui.button variant="ghost" icon="refresh">Apply</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

<div class="flex flex-wrap gap-2">
    <x-ui.button :href="route('admin.reports.export', $exportQuery)" variant="ghost" icon="download">CSV</x-ui.button>
    <x-ui.button :href="route('admin.reports.export.pdf', $exportQuery)" variant="ghost" icon="download">PDF</x-ui.button>
</div>

<div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
    <x-ui.stat label="Points sold" :value="number_format($pointsSold)" icon="coins" tone="good"
               sub="money actually received" />
    <x-ui.stat label="Points used" :value="number_format($pointsConsumed)" icon="arrow-down" />
    <x-ui.stat label="Fees owed to drivers" :value="'$'.number_format($unpaidDriverFees, 2)" icon="wallet"
               sub="earned in this period" />
    <x-ui.stat label="Orders" :value="number_format($counts['orders_in_period'])" icon="receipt"
               :sub="$counts['delivered_in_period'].' delivered, '.$counts['cancelled_in_period'].' cancelled'" />
</div>

<div class="grid gap-4 lg:grid-cols-2 lg:items-start">
    <x-ui.panel title="Orders by status">
        @if ($ordersByStatus->isEmpty())
            <x-ui.empty icon="chart" title="No orders in this period" />
        @else
            @php $max = max($ordersByStatus->values()->all()); @endphp
            <ul class="flex flex-col gap-3">
                @foreach ($ordersByStatus as $status => $count)
                    <li class="flex flex-col gap-1.5">
                        <span class="flex items-baseline gap-2 text-sm">
                            <x-ui.status :status="$status" />
                            <span class="ms-auto font-bold tnum">{{ $count }}</span>
                        </span>
                        <span class="h-1.5 rounded-full bg-sunken overflow-hidden">
                            <span class="block h-full rounded-full bg-brand"
                                  style="width: {{ $max > 0 ? round($count / $max * 100) : 0 }}%"></span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel title="Orders by vehicle">
        @if ($ordersByVehicle->isEmpty())
            <x-ui.empty icon="truck" title="No orders in this period" />
        @else
            @php $maxVehicle = max($ordersByVehicle->values()->all()); @endphp
            <ul class="flex flex-col gap-3">
                @foreach ($ordersByVehicle as $vehicle => $count)
                    <li class="flex flex-col gap-1.5">
                        <span class="flex items-baseline gap-2 text-sm">
                            <span class="flex items-center gap-1.5 capitalize font-semibold">
                                <x-icon :name="$vehicle === 'bike' ? 'bike' : ($vehicle === 'car' ? 'car' : 'truck')"
                                        class="size-4 text-ink-3" />
                                {{ $vehicle }}
                            </span>
                            <span class="ms-auto font-bold tnum">{{ $count }}</span>
                        </span>
                        <span class="h-1.5 rounded-full bg-sunken overflow-hidden">
                            <span class="block h-full rounded-full bg-saffron"
                                  style="width: {{ $maxVehicle > 0 ? round($count / $maxVehicle * 100) : 0 }}%"></span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>
</div>

<div class="grid gap-4 lg:grid-cols-2 lg:items-start">
    <x-ui.panel title="Busiest shops" flush>
        @if ($topShops->isEmpty())
            <x-ui.empty icon="store" title="No shops yet" />
        @else
            <x-ui.scroll>
                <table class="w-full text-sm">
                    <thead class="bg-ground">
                        <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                            <th class="px-4 py-3 text-start">Shop</th>
                            <th class="px-4 py-3 text-end">Delivered</th>
                            <th class="px-4 py-3 text-end">Points bought</th>
                            <th class="px-4 py-3 text-end">Balance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($topShops as $shop)
                            <tr>
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.accounts.show', $shop) }}"
                                       class="font-semibold hover:text-brand">{{ $shop->shop_name }}</a>
                                </td>
                                <td class="px-4 py-3 text-end tnum">{{ $shop->orders_count }}</td>
                                <td class="px-4 py-3 text-end tnum text-ink-2">{{ (int) $shop->points_bought }}</td>
                                <td class="px-4 py-3 text-end font-bold tnum">{{ $shop->point_balance }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-ui.scroll>
        @endif
    </x-ui.panel>

    <x-ui.panel title="Busiest drivers" flush>
        @if ($topDrivers->isEmpty())
            <x-ui.empty icon="truck" title="No drivers yet" />
        @else
            <x-ui.scroll>
                <table class="w-full text-sm">
                    <thead class="bg-ground">
                        <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                            <th class="px-4 py-3 text-start">Driver</th>
                            <th class="px-4 py-3 text-start">Vehicle</th>
                            <th class="px-4 py-3 text-end">Delivered</th>
                            <th class="px-4 py-3 text-end">Fees earned</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($topDrivers as $driver)
                            <tr>
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.drivers.show', $driver) }}"
                                       class="font-semibold hover:text-brand">{{ $driver->name }}</a>
                                </td>
                                <td class="px-4 py-3 capitalize text-ink-2">{{ $driver->vehicle_type }}</td>
                                <td class="px-4 py-3 text-end tnum">{{ $driver->delivery_orders_count }}</td>
                                <td class="px-4 py-3 text-end font-bold tnum">${{ number_format((float) $driver->fees_earned, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-ui.scroll>
        @endif
    </x-ui.panel>
</div>
@endsection
