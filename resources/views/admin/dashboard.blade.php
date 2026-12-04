@extends('layouts.app')

@section('title', 'Overview')

@section('content')
@php
    $needsAttention = $lowBalanceShops->count() + $verificationQueue->count() + $stuckOrders->count();
    $soldDelta = $pointsSold - $pointsSoldPrevious;
@endphp

<x-ui.page-header title="Overview"
                  :sub="$snapshot->from()->format('j M').' – '.$snapshot->to()->format('j M Y')
                        .' · '.now()->format('l j F, H:i')">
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

{{-- Money first, because it is the only thing on this page that is real cash. --}}
<div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
    <x-ui.stat label="Points sold" :value="number_format($pointsSold)" icon="coins" tone="good"
               :sub="$soldDelta === 0
                   ? 'same as the previous period'
                   : ($soldDelta > 0 ? '+'.number_format($soldDelta).' on the previous period' : number_format($soldDelta).' on the previous period')" />

    <x-ui.stat label="Points used" :value="number_format($pointsConsumed)" icon="arrow-down"
               :sub="$pointsSold > 0 ? round($pointsConsumed / max($pointsSold, 1) * 100).'% of what was sold' : 'nothing sold yet'" />

    <x-ui.stat label="Out or nearly out" :value="$lowBalanceShops->count()" icon="alert"
               :tone="$lowBalanceShops->count() > 0 ? 'crit' : 'neutral'"
               :sub="'at or below '.$lowBalanceThreshold.' points'" />

    <x-ui.stat label="Waiting on you" :value="$verificationQueue->count()" icon="shield"
               :tone="$verificationQueue->count() > 0 ? 'warn' : 'neutral'"
               :sub="$verificationQueue->isEmpty() ? 'nothing to approve' : 'oldest since '.$verificationQueue->first()->created_at->format('j M')" />
</div>

@if ($needsAttention === 0)
    <x-ui.panel>
        <x-ui.empty icon="check" title="Nothing needs you right now"
                    body="No empty balances, no accounts waiting to be verified, nothing stuck. The counts below are the rest of the picture." />
    </x-ui.panel>
@endif

<div class="grid gap-4 lg:grid-cols-2 lg:items-start">
    <x-ui.panel title="Running out of points" :count="$lowBalanceShops->count().' accounts'" flush>
        <x-slot:actions>
            <x-ui.button :href="route('admin.accounts', ['state' => 'low'])" variant="quiet" size="sm">All accounts</x-ui.button>
        </x-slot:actions>

        @if ($lowBalanceShops->isEmpty())
            <x-ui.empty icon="coins" title="Every account has points"
                        body="Nothing is at or below {{ $lowBalanceThreshold }} points." />
        @else
            <ul class="divide-y divide-line">
                @foreach ($lowBalanceShops as $shop)
                    <li class="flex items-center gap-3 px-4 py-3">
                        <span class="w-1 self-stretch rounded-full shrink-0
                                     {{ $shop->point_balance <= 0 ? 'bg-crit' : 'bg-warn' }}"></span>

                        <span class="min-w-0 flex-1">
                            <a href="{{ route('admin.accounts.show', $shop) }}" class="block text-sm font-semibold truncate hover:text-brand">
                                {{ $shop->shop_name }}
                            </a>
                            <span class="block text-xs text-ink-2">
                                @if ($shop->point_balance <= 0)
                                    No points — cannot create orders
                                @else
                                    {{ $shop->point_balance }} points left
                                @endif
                            </span>
                        </span>

                        <x-ui.button :href="route('admin.accounts.show', $shop)" variant="ghost" size="sm" icon="plus">
                            Top up
                        </x-ui.button>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel title="Waiting to be verified" :count="$verificationQueue->count().' accounts'" flush>
        <x-slot:actions>
            <x-ui.button :href="route('admin.verification')" variant="quiet" size="sm">Open the queue</x-ui.button>
        </x-slot:actions>

        @if ($verificationQueue->isEmpty())
            <x-ui.empty icon="shield" title="Nothing to approve" />
        @else
            <ul class="divide-y divide-line">
                @foreach ($verificationQueue->take(6) as $pending)
                    <li class="flex items-center gap-3 px-4 py-3">
                        <span class="grid place-items-center size-8 rounded-full bg-sunken text-ink-2 text-[11px] font-bold shrink-0">
                            {{ $pending->initials() }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold truncate">
                                {{ $pending->shop?->shop_name ?? $pending->name }}
                            </span>
                            <span class="block text-xs text-ink-2 capitalize">
                                {{ $pending->role }}{{ $pending->vehicle_type ? ' · '.$pending->vehicle_type : '' }}
                                · waiting since {{ $pending->created_at->format('j M') }}
                            </span>
                        </span>
                        <x-ui.chip :tone="$pending->id_document_path ? 'warn' : 'neutral'">
                            {{ $pending->id_document_path ? 'Document ready' : 'No document' }}
                        </x-ui.chip>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>
</div>

<x-ui.panel title="Needs a human" :count="$stuckOrders->count().' orders'" flush>
    @if ($stuckOrders->isEmpty())
        <x-ui.empty icon="check" title="Nothing is stuck"
                    body="No order has been waiting for a driver or sitting in transit past its threshold." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Order</th>
                        <th class="px-4 py-3 text-start">What is wrong</th>
                        <th class="px-4 py-3 text-start">Who</th>
                        <th class="px-4 py-3 text-end">Waiting</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($stuckOrders as $order)
                        @php
                            $since = $order->status === 'available' ? $order->created_at : $order->qr_verified_at;
                            $minutes = (int) $since->diffInMinutes(now());
                            $severe = $minutes > 180;
                        @endphp
                        <tr>
                            <td class="px-4 py-3">
                                <span class="flex items-center gap-2">
                                    <span class="w-1 h-5 rounded-full {{ $severe ? 'bg-crit' : 'bg-warn' }}"></span>
                                    <span class="font-bold tnum">#{{ $order->id }}</span>
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                {{ $order->status === 'available' ? 'No driver has taken it' : 'In transit for a long time' }}
                            </td>
                            <td class="px-4 py-3 text-ink-2">
                                {{ $order->shop?->shop_name }}
                                @if ($order->delivery)
                                    <span class="block text-xs text-ink-3">{{ $order->delivery->name }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end font-semibold tnum whitespace-nowrap {{ $severe ? 'text-crit' : 'text-warn' }}">
                                {{ $minutes >= 60 ? intdiv($minutes, 60).'h '.($minutes % 60).'m' : $minutes.'m' }}
                            </td>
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

<div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-start">
    <x-ui.panel title="Drivers on cooldown" :count="$driversOnCooldown->count()" flush>
        <x-slot:actions>
            <x-ui.button :href="route('admin.cooldowns')" variant="quiet" size="sm">Manage</x-ui.button>
        </x-slot:actions>

        @if ($driversOnCooldown->isEmpty())
            <x-ui.empty icon="clock" title="Nobody is locked out" />
        @else
            <ul class="divide-y divide-line">
                @foreach ($driversOnCooldown as $driver)
                    <li class="flex items-center gap-3 px-4 py-3">
                        <span class="min-w-0 flex-1">
                            <a href="{{ route('admin.drivers.show', $driver) }}" class="block text-sm font-semibold truncate hover:text-brand">
                                {{ $driver->name }}
                            </a>
                            <span class="block text-xs text-ink-2">
                                {{ $driver->cancellation_count }} cancellation(s) ·
                                free at {{ $driver->cooldown_all_until->format('H:i') }}
                            </span>
                        </span>
                        <x-ui.chip :tone="$driver->needsCooldownRelease() ? 'crit' : 'warn'">
                            {{ $driver->needsCooldownRelease() ? 'Needs releasing' : 'Waiting it out' }}
                        </x-ui.chip>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel title="The rest of the picture">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
            @foreach ([
                'Shops' => $counts['shops'],
                'Drivers' => $counts['drivers'],
                'Orders in the period' => $counts['orders_in_period'],
                'Delivered' => $counts['delivered_in_period'],
                'Cancelled' => $counts['cancelled_in_period'],
                'Open right now' => $counts['open_orders'],
            ] as $label => $value)
                <div class="flex items-baseline justify-between gap-2 border-b border-line pb-2">
                    <dt class="text-ink-2">{{ $label }}</dt>
                    <dd class="font-bold tnum">{{ number_format($value) }}</dd>
                </div>
            @endforeach

            <div class="col-span-2 flex items-baseline justify-between gap-2 pt-1">
                <dt class="text-ink-2">
                    Delivery fees earned by drivers
                    <span class="block text-xs text-ink-3">owed out, before any payout</span>
                </dt>
                <dd class="font-bold tnum">${{ number_format($unpaidDriverFees, 2) }}</dd>
            </div>

            <div class="col-span-2 flex items-baseline justify-between gap-2 border-t border-line pt-3">
                <dt class="text-ink-2">
                    Points still in shop balances
                    <span class="block text-xs text-ink-3">sold but not yet used</span>
                </dt>
                <dd class="font-bold tnum">{{ number_format($pointsOutstanding) }}</dd>
            </div>
        </dl>
    </x-ui.panel>
</div>
@endsection
