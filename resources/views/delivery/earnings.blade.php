@extends('layouts.app')

@section('title', 'Earnings')

@section('content')
<x-ui.page-header title="Earnings"
                  sub="You earn the delivery fee on each order you complete. The value of the goods is the shop's, collected in cash." />

<div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
    <x-ui.stat label="Earned this month" :value="'$'.number_format($earnedThisMonth, 2)" icon="wallet" tone="good" />
    <x-ui.stat label="Earned all time" :value="'$'.number_format($earnedAllTime, 2)" icon="chart"
               :sub="$deliveredCount.' deliveries'" />
    <x-ui.stat label="Paid out" :value="'$'.number_format($paidOut, 2)" icon="check" />
    <x-ui.stat label="Still owed" :value="'$'.number_format($outstanding, 2)" icon="clock"
               :tone="$outstanding > 0 ? 'warn' : 'neutral'" sub="not yet paid out" />
</div>

<div class="grid gap-4 lg:grid-cols-2 lg:items-start">
    <x-ui.panel title="Payouts" :count="$payouts->count().' recorded'" flush>
        @if ($payouts->isEmpty())
            <x-ui.empty icon="wallet" title="No payouts recorded yet"
                        body="When the operator settles a period, it appears here with its reference." />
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
