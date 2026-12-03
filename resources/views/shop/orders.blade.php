@extends('layouts.app')

@section('title', 'My orders')

@section('content')
<x-ui.page-header title="My orders" :sub="$orders->total().' orders in total'">
    <x-slot:actions>
        <x-ui.button :href="route('shop.orders.map')" variant="ghost" icon="map">Map</x-ui.button>
        <x-ui.button :href="route('shop.orders.create')" icon="plus">New order</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.panel flush>
    @if ($orders->isEmpty())
        <x-ui.empty icon="receipt" title="No orders yet"
                    body="Everything you send out will be listed here, with its driver and its status.">
            <x-slot:action>
                <x-ui.button :href="route('shop.orders.create')" icon="plus">Create the first one</x-ui.button>
            </x-slot:action>
        </x-ui.empty>
    @else
        <x-ui.scroll>
            <table class="w-full text-sm" data-sortable>
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start" data-sort="num">Order</th>
                        <th class="px-4 py-3 text-start" data-sort="text">Client</th>
                        <th class="px-4 py-3 text-start" data-sort="text">Driver</th>
                        <th class="px-4 py-3 text-end" data-sort="num">Distance</th>
                        <th class="px-4 py-3 text-end" data-sort="num">Fee</th>
                        <th class="px-4 py-3 text-start" data-sort="text">Status</th>
                        <th class="px-4 py-3 text-start">Created</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($orders as $order)
                        <tr>
                            <td class="px-4 py-3 font-bold tnum">#{{ $order->id }}</td>
                            <td class="px-4 py-3">
                                <span class="font-semibold">{{ $order->client_name }}</span>
                                <span class="block text-xs text-ink-3">{{ $order->client_phone }}</span>
                            </td>
                            <td class="px-4 py-3 text-ink-2">
                                {{ $order->delivery?->name ?? '—' }}
                                <span class="block text-xs text-ink-3 capitalize">{{ $order->vehicle_type }}</span>
                            </td>
                            <td class="px-4 py-3 text-end tnum text-ink-2">{{ $order->distance_km }} km</td>
                            <td class="px-4 py-3 text-end tnum">${{ number_format((float) $order->delivery_cost, 2) }}</td>
                            <td class="px-4 py-3"><x-ui.status :status="$order->status" /></td>
                            <td class="px-4 py-3 text-ink-3 text-xs whitespace-nowrap tnum">
                                {{ $order->created_at->format('j M, H:i') }}
                            </td>
                            <td class="px-4 py-3 text-end">
                                <x-ui.button :href="route('shop.orders.show', $order->id)" variant="ghost" size="sm">Open</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>

{{ $orders->links() }}
@endsection
