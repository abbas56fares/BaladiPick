@extends('layouts.app')

@section('title', 'Points')

@section('content')
@php $low = $shop->point_balance <= $lowBalanceThreshold; @endphp

@php $freeLeft = max($freeLimit - $freeUsedToday, 0); @endphp

<x-ui.page-header title="Order points"
                  sub="One order costs one point, after the free orders you get each day. Every charge and every top-up is listed below." />

<div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
    <x-ui.stat label="Free orders left today" :value="$freeLeft" icon="store"
               :tone="$freeLeft > 0 ? 'good' : null"
               :sub="'of '.$freeLimit.' — resets at midnight, not carried over'" />
    <x-ui.stat label="Points left" :value="$shop->point_balance" icon="coins"
               :tone="$shop->point_balance <= 0 ? 'crit' : ($low ? 'warn' : 'good')"
               :sub="'worth $'.number_format($shop->point_balance * $pointPrice, 2)" />
    <x-ui.stat label="Bought" :value="$pointsBought" icon="arrow-up" />
    <x-ui.stat label="Used" :value="$pointsSpent" icon="arrow-down" />
</div>

{{-- Only critical once BOTH ways of paying for an order are exhausted: a shop
     with no points can still trade on the day's free orders. --}}
@if ($shop->point_balance <= 0 && $freeLeft <= 0)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="alert" class="size-4 mt-0.5 shrink-0" />
        <p>Today's {{ $freeLimit }} free orders are used and you have no points left, so you cannot create
            another order until midnight. Top-ups are arranged with the operator — once your transfer is
            recorded, your balance appears here immediately.</p>
    </div>
@elseif ($shop->point_balance <= 0)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="alert" class="size-4 mt-0.5 shrink-0" />
        <p>You have no points left, so you can only create {{ $freeLeft }} more
            {{ $freeLeft === 1 ? 'order' : 'orders' }} today. Top-ups are arranged with the operator.</p>
    </div>
@endif

<x-ui.panel title="What you pay for">
    <ul class="text-sm text-ink-2 space-y-2">
        <li class="flex gap-2"><x-icon name="coins" class="size-4 mt-0.5 shrink-0 text-ink-3" />
            One order costs one point, whatever it is worth and however far it goes.</li>
        <li class="flex gap-2"><x-icon name="store" class="size-4 mt-0.5 shrink-0 text-ink-3" />
            The first {{ $freeLimit }} orders each day are free. The allowance resets at your midnight;
            whatever is unused is not carried over.</li>
        <li class="flex gap-2"><x-icon name="truck" class="size-4 mt-0.5 shrink-0 text-ink-3" />
            The delivery fee shown on an order is cash the client pays the driver. It never comes out of
            your points.</li>
    </ul>
</x-ui.panel>

<x-ui.panel title="Every movement" :count="$transactions->total().' entries'" flush>
    @if ($transactions->isEmpty())
        <x-ui.empty icon="coins" title="Nothing recorded yet"
                    body="Your opening balance and each order's charge will be listed here." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-2.5 text-start">When</th>
                        <th class="px-4 py-2.5 text-start">What</th>
                        <th class="px-4 py-2.5 text-end">Points</th>
                        <th class="px-4 py-2.5 text-end">Balance after</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($transactions as $transaction)
                        <tr>
                            <td class="px-4 py-3 text-ink-2 whitespace-nowrap tnum">
                                {{ $transaction->created_at->format('j M Y, H:i') }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-semibold">{{ $transaction->reasonLabel() }}</span>
                                @if ($transaction->note)
                                    <span class="block text-xs text-ink-3">{{ $transaction->note }}</span>
                                @endif
                                @if ($transaction->order_id)
                                    <a href="{{ route('shop.orders.show', $transaction->order_id) }}"
                                       class="text-xs font-semibold text-brand">Order #{{ $transaction->order_id }}</a>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end font-bold tnum whitespace-nowrap
                                       {{ $transaction->isCredit() ? 'text-good' : 'text-ink' }}">
                                {{ $transaction->isCredit() ? '+' : '' }}{{ $transaction->points }}
                            </td>
                            <td class="px-4 py-3 text-end text-ink-2 tnum">{{ $transaction->balance_after }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>

@if ($transactions->hasPages())
    <div>{{ $transactions->links() }}</div>
@endif
@endsection
