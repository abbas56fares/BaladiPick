@extends('layouts.app')

@section('title', 'Find an order')

@section('content')
<x-ui.page-header title="Find an order"
                  sub="Orders are searched here, not browsed. Paste an order number, or search by client, shop or driver." />

<x-ui.panel flush>
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2 w-full">
            <x-ui.input name="search" value="{{ request('search') }}" autofocus
                        placeholder="Order number, client, phone, shop or driver" class="w-full sm:w-80" />

            <x-ui.select name="status" class="w-auto">
                <option value="">Any status</option>
                @foreach (['available' => 'Waiting for a driver', 'pending' => 'Driver assigned',
                           'in_transit' => 'In transit', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </x-ui.select>

            <x-ui.select name="vehicle" class="w-auto">
                <option value="">Any vehicle</option>
                @foreach (['bike', 'car', 'pickup'] as $type)
                    <option value="{{ $type }}" @selected(request('vehicle') === $type)>{{ ucfirst($type) }}</option>
                @endforeach
            </x-ui.select>

            <x-ui.button variant="ghost" size="sm" icon="search">Search</x-ui.button>

            @if ($hasFilters)
                <x-ui.button :href="route('admin.orders')" variant="quiet" size="sm">Clear</x-ui.button>
            @endif
        </form>
    </x-slot:actions>

    @if ($orders->isEmpty())
        <x-ui.empty icon="search" :title="$hasFilters ? 'Nothing matches that' : 'Search for an order'"
                    :body="$hasFilters
                        ? 'Try the order number on its own, or clear the filters.'
                        : 'Type what you know — an order number, a client name, a phone number, a shop or a driver.'" />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Order</th>
                        <th class="px-4 py-3 text-start">Shop</th>
                        <th class="px-4 py-3 text-start">Client</th>
                        <th class="px-4 py-3 text-start">Driver</th>
                        <th class="px-4 py-3 text-end">Fee</th>
                        <th class="px-4 py-3 text-start">Status</th>
                        <th class="px-4 py-3 text-start">Created</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($orders as $order)
                        <tr>
                            <td class="px-4 py-3 font-bold tnum">#{{ $order->id }}</td>
                            <td class="px-4 py-3">{{ $order->shop?->shop_name }}</td>
                            <td class="px-4 py-3">
                                {{ $order->client_name }}
                                <span class="block text-xs text-ink-3 tnum">{{ $order->client_phone }}</span>
                            </td>
                            <td class="px-4 py-3 text-ink-2">
                                {{ $order->delivery?->name ?? '—' }}
                                <span class="block text-xs text-ink-3 capitalize">{{ $order->vehicle_type }}</span>
                            </td>
                            <td class="px-4 py-3 text-end tnum">${{ number_format((float) $order->delivery_cost, 2) }}</td>
                            <td class="px-4 py-3"><x-ui.status :status="$order->status" /></td>
                            <td class="px-4 py-3 text-xs text-ink-3 whitespace-nowrap tnum">{{ $order->created_at->format('j M, H:i') }}</td>
                            <td class="px-4 py-3 text-end">
                                <x-ui.button :href="route('admin.orders.show', $order->id)" variant="ghost" size="sm">Open</x-ui.button>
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
