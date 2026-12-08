@extends('layouts.app')

@section('title', 'Earnings')

@section('content')
<x-ui.page-header title="Earnings"
                  sub="The client pays you the delivery fee in cash on delivery, so what is below is money you already have. The value of the goods is the shop's." />

{{-- The blocked case first: it is the one thing on this screen that stops
     someone working, so it goes above the figures. --}}
@if ($subscriptionBlocked)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="alert" class="size-4 mt-0.5 shrink-0" />
        <p><span class="font-semibold">Your ${{ number_format($monthlyFee, 2) }} monthly fee is unpaid.</span>
            New orders cannot be accepted until it is paid — finish anything you are already carrying.
            Pay the operator and your account is restored immediately. Your verification is not affected.</p>
    </div>
@elseif ($subscriptionDaysLeft !== null && $subscriptionDaysLeft <= 7)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="clock" class="size-4 mt-0.5 shrink-0" />
        <p>Your ${{ number_format($monthlyFee, 2) }} monthly fee is due
            {{ $subscriptionDaysLeft === 0 ? 'today' : 'in '.$subscriptionDaysLeft.' '.($subscriptionDaysLeft === 1 ? 'day' : 'days') }}
            — {{ $subscriptionDueAt->format('j M Y') }}.</p>
    </div>
@endif

<div class="grid gap-3 grid-cols-2 md:grid-cols-3 lg:grid-cols-5">
    <x-ui.stat label="Collected this month" :value="'$'.number_format($earnedThisMonth, 2)" icon="wallet" tone="good"
               sub="cash, from clients" />
    <x-ui.stat label="Collected all time" :value="'$'.number_format($earnedAllTime, 2)" icon="chart"
               :sub="$deliveredCount.' deliveries'" />
    <x-ui.stat label="Monthly fee" :value="'$'.number_format($monthlyFee, 2)" icon="receipt"
               :tone="$subscriptionBlocked ? 'crit' : 'neutral'"
               :sub="$subscriptionDueAt ? 'due '.$subscriptionDueAt->format('j M Y') : 'starts once verified'" />
    <x-ui.stat label="Fees paid" :value="'$'.number_format($subscriptionsPaid, 2)" icon="check"
               :sub="$subscriptionHistory->count().' recorded'" />
    <x-ui.stat label="Past payouts" :value="'$'.number_format($paidOut, 2)" icon="wallet"
               sub="before fees went cash-in-hand" />
</div>

<x-ui.panel title="How the money works now">
    <ul class="text-sm text-ink-2 space-y-2">
        <li class="flex gap-2"><x-icon name="wallet" class="size-4 mt-0.5 shrink-0 text-ink-3" />
            The delivery fee on each order is paid to you by the client, in cash, when you hand the goods
            over. It does not pass through the platform, so there is nothing to wait for.</li>
        <li class="flex gap-2"><x-icon name="receipt" class="size-4 mt-0.5 shrink-0 text-ink-3" />
            You pay ${{ number_format($monthlyFee, 2) }} a month to keep accepting orders. The first one is
            due 30 days after your account is verified, so your first month is free.</li>
        <li class="flex gap-2"><x-icon name="store" class="size-4 mt-0.5 shrink-0 text-ink-3" />
            The value of the goods is the shop's money. Collect it with the fee and pass it to the shop.</li>
    </ul>
    <p class="mt-3 text-xs text-ink-3">
        The fee is arranged with the operator and recorded by hand — paying inside the app is planned but
        does not exist yet.
    </p>
</x-ui.panel>

<x-ui.panel title="Monthly fees paid" :count="$subscriptionHistory->count().' recorded'" flush>
    @if ($subscriptionHistory->isEmpty())
        <x-ui.empty icon="receipt" title="No fees recorded yet"
                    body="Each month the operator records is listed here with the period it covered." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Period covered</th>
                        <th class="px-4 py-3 text-end">Amount</th>
                        <th class="px-4 py-3 text-start">Reference</th>
                        <th class="px-4 py-3 text-start">Recorded</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($subscriptionHistory as $period)
                        <tr>
                            <td class="px-4 py-3 whitespace-nowrap tnum">{{ $period->periodLabel() }}</td>
                            <td class="px-4 py-3 text-end tnum">${{ number_format((float) $period->amount, 2) }}</td>
                            <td class="px-4 py-3 text-ink-2">{{ $period->reference ?? '—' }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-ink-2 tnum">{{ $period->paid_at->format('j M Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>

<div class="grid gap-4 lg:grid-cols-2 lg:items-start">
    <x-ui.panel title="Past payouts" :count="$payouts->count().' recorded'" flush>
        @if ($payouts->isEmpty())
            <x-ui.empty icon="wallet" title="No payouts recorded"
                        body="Delivery fees are now paid to you directly in cash, so there is nothing to settle. Any period settled before that change is listed here." />
        @else
            <x-ui.scroll>
                <table class="w-full text-sm">
                    <thead class="bg-ground">
                        <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                            <th class="px-4 py-3 text-start">Period</th>
                            <th class="px-4 py-3 text-end">Deliveries</th>
                            <th class="px-4 py-3 text-end">Amount</th>
                            <th class="px-4 py-3 text-start">Reference</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($payouts as $payout)
                            <tr>
                                <td class="px-4 py-3 whitespace-nowrap tnum">
                                    {{ $payout->period_start->format('j M') }} – {{ $payout->period_end->format('j M Y') }}
                                </td>
                                <td class="px-4 py-3 text-end tnum">{{ $payout->orders_count }}</td>
                                <td class="px-4 py-3 text-end font-bold tnum">${{ number_format((float) $payout->amount, 2) }}</td>
                                <td class="px-4 py-3 text-xs text-ink-3">{{ $payout->reference }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-ui.scroll>
        @endif
    </x-ui.panel>

    <x-ui.panel title="Recent deliveries" flush>
        @if ($recentDeliveries->isEmpty())
            <x-ui.empty icon="check" title="No completed deliveries yet" />
        @else
            <ul class="divide-y divide-line">
                @foreach ($recentDeliveries as $order)
                    <li class="flex items-center gap-3 px-4 py-3">
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold truncate">{{ $order->shop?->shop_name }}</span>
                            <span class="block text-xs text-ink-3 tnum">
                                #{{ $order->id }} · {{ $order->delivery_verified_at?->format('j M, H:i') }} · {{ $order->distance_km }} km
                            </span>
                        </span>
                        <span class="text-sm font-bold tnum text-good shrink-0">
                            ${{ number_format((float) $order->delivery_cost, 2) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>
</div>
@endsection
