@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php $lowBalance = $shop->point_balance <= (int) \App\Models\Setting::get('low_balance_threshold', 20); @endphp

<x-ui.page-header :title="$shop->shop_name" :sub="$shop->address">
    <x-slot:actions>
        <x-ui.button :href="route('shop.orders.create')" icon="plus">New order</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@unless (auth()->user()->verified)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="clock" class="size-4 mt-0.5 shrink-0" />
        <p>Your account is waiting to be verified. You can set everything up now, but you cannot create orders until
            the operator approves it.</p>
    </div>
@endunless

@php $freeLeft = max($freeLimit - $freeUsedToday, 0); @endphp

{{-- Critical only when both ways of paying for an order are gone. A shop with
     an empty balance can still trade on the day's free orders, so an empty
     balance alone is a warning, not a stop. --}}
@if ($shop->point_balance <= 0 && $freeLeft <= 0)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="coins" class="size-4 mt-0.5 shrink-0" />
        <p><span class="font-semibold">No free orders left today and no points.</span> An order costs one
            point once the day's {{ $freeLimit }} free orders are used, so nothing can be created until
            midnight or until you top up. Contact the operator to buy points.</p>
    </div>
@elseif ($shop->point_balance <= 0)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="coins" class="size-4 mt-0.5 shrink-0" />
        <p><span class="font-semibold">You have no points left.</span> You can still create
            {{ $freeLeft }} more {{ $freeLeft === 1 ? 'order' : 'orders' }} today on the free allowance.
            Top up before it runs out.</p>
    </div>
@elseif ($lowBalance)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="coins" class="size-4 mt-0.5 shrink-0" />
        <p>Only {{ $shop->point_balance }} points left — one per order once the day's {{ $freeLimit }}
            free orders are used. Top up before you run out.</p>
    </div>
@endif

{{-- Five tiles since the free allowance joined them: two up on a phone, three
     on a tablet, all five on a desktop row. --}}
<div class="grid gap-3 grid-cols-2 md:grid-cols-3 lg:grid-cols-5">
    <x-ui.stat label="Free orders left today" :value="$freeLeft" icon="store"
               :tone="$freeLeft > 0 ? 'good' : 'neutral'"
               :sub="'of '.$freeLimit.' — not carried over'" />
    <x-ui.stat label="Points left" :value="$shop->point_balance" icon="coins"
               :tone="$shop->point_balance <= 0 ? 'crit' : ($lowBalance ? 'warn' : 'good')"
               :sub="$pointsSpent.' used so far'" />
    <x-ui.stat label="Open orders" :value="$pendingOrders" icon="clock"
               sub="waiting, assigned or in transit" />
    <x-ui.stat label="Delivered" :value="$deliveredOrders" icon="check"
               :sub="$totalOrders.' orders in total'" />
    <x-ui.stat label="Order value delivered" :value="'$'.number_format((float) $totalEarnings, 2)" icon="receipt"
               sub="goods value, collected in cash" />
</div>

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
    <x-ui.panel title="Recent orders" :count="$recentOrders->count().' shown'" flush>
        <x-slot:actions>
            <x-ui.button :href="route('shop.orders')" variant="quiet" size="sm">See all</x-ui.button>
        </x-slot:actions>

        @if ($recentOrders->isEmpty())
            <x-ui.empty icon="receipt" title="No orders yet"
                        body="Create your first order and it will appear here as soon as a driver can see it.">
                <x-slot:action>
                    <x-ui.button :href="route('shop.orders.create')" icon="plus">New order</x-ui.button>
                </x-slot:action>
            </x-ui.empty>
        @else
            <x-ui.scroll>
                <table class="w-full text-sm" data-sortable>
                    <thead>
                        <tr class="text-start text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                            <th class="px-4 py-2.5 text-start" data-sort="text">Client</th>
                            <th class="px-4 py-2.5 text-start">Driver</th>
                            <th class="px-4 py-2.5 text-end" data-sort="num">Fee</th>
                            <th class="px-4 py-2.5 text-start">Status</th>
                            <th class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($recentOrders as $order)
                            <tr>
                                <td class="px-4 py-3">
                                    <span class="font-semibold">{{ $order->client_name }}</span>
                                    <span class="block text-xs text-ink-3">#{{ $order->id }} · {{ $order->vehicle_type }}</span>
                                </td>
                                <td class="px-4 py-3 text-ink-2">{{ $order->delivery?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-end tnum">${{ number_format((float) $order->delivery_cost, 2) }}</td>
                                <td class="px-4 py-3"><x-ui.status :status="$order->status" /></td>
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

    <x-ui.panel title="Points activity" flush>
        <x-slot:actions>
            <x-ui.button :href="route('shop.points')" variant="quiet" size="sm">Full ledger</x-ui.button>
        </x-slot:actions>

        @if ($recentPointTransactions->isEmpty())
            <x-ui.empty icon="coins" title="Nothing yet"
                        body="Top-ups and the points each order uses will be listed here." />
        @else
            <ul class="divide-y divide-line">
                @foreach ($recentPointTransactions as $transaction)
                    <li class="flex items-center gap-3 px-4 py-3">
                        <span class="grid place-items-center size-8 rounded-full shrink-0
                                     {{ $transaction->isCredit() ? 'bg-good-bg text-good' : 'bg-sunken text-ink-2' }}">
                            <x-icon :name="$transaction->isCredit() ? 'arrow-up' : 'arrow-down'" class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold">{{ $transaction->reasonLabel() }}</span>
                            <span class="block text-xs text-ink-3 truncate">{{ $transaction->created_at->format('j M, H:i') }}</span>
                        </span>
                        <span class="text-sm font-bold tnum shrink-0 {{ $transaction->isCredit() ? 'text-good' : 'text-ink' }}">
                            {{ $transaction->isCredit() ? '+' : '' }}{{ $transaction->points }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>
</div>
@endsection
