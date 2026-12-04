@extends('layouts.app')

@section('title', 'Order history')

@section('content')
<x-ui.page-header title="Order history" :sub="$orders->total().' orders you have taken'">
    <x-slot:actions>
        <x-ui.button :href="route('delivery.map')" variant="ghost" icon="map">Find work</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.panel flush>
    @if ($orders->isEmpty())
        <x-ui.empty icon="list" title="Nothing here yet"
                    body="Orders you accept show up here, whatever happens to them afterwards." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm" data-sortable>
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start" data-sort="num">Order</th>
                        <th class="px-4 py-3 text-start" data-sort="text">Shop</th>
                        <th class="px-4 py-3 text-start" data-sort="text">Client</th>
                        <th class="px-4 py-3 text-end" data-sort="num">Distance</th>
                        <th class="px-4 py-3 text-end" data-sort="num">Your fee</th>
                        <th class="px-4 py-3 text-start">Status</th>
                        <th class="px-4 py-3 text-start">Taken</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($orders as $order)
                        <tr>
                            <td class="px-4 py-3 font-bold tnum">#{{ $order->id }}</td>
                            <td class="px-4 py-3">{{ $order->shop?->shop_name }}</td>
                            <td class="px-4 py-3 text-ink-2">
                                {{ $order->client_name }}
                                <span class="block text-xs text-ink-3">{{ $order->client_phone }}</span>
                            </td>
                            <td class="px-4 py-3 text-end tnum text-ink-2">{{ $order->distance_km }} km</td>
                            <td class="px-4 py-3 text-end tnum font-semibold">${{ number_format((float) $order->delivery_cost, 2) }}</td>
                            <td class="px-4 py-3"><x-ui.status :status="$order->status" /></td>
                            <td class="px-4 py-3 text-xs text-ink-3 whitespace-nowrap tnum">{{ $order->created_at->format('j M, H:i') }}</td>
                            <td class="px-4 py-3 text-end">
                                <x-ui.button :href="route('delivery.orders.show', $order->id)" variant="ghost" size="sm">Open</x-ui.button>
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
