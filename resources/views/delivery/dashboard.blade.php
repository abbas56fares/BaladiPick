@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php $user = auth()->user(); @endphp

<x-ui.page-header :title="'Hello, '.$user->name" :sub="ucfirst($user->vehicle_type ?? 'no vehicle set').' · '.($user->verified ? 'verified' : 'not yet verified')">
    <x-slot:actions>
        <x-ui.button :href="route('delivery.map')" icon="map">Find work</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@unless ($user->verified)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="clock" class="size-4 mt-0.5 shrink-0" />
        <p>Your account is waiting to be verified. You can look around, but you cannot accept orders until the
            operator approves it.</p>
    </div>
@endunless

{{-- An unpaid fee blocks new work the same way a cooldown does, so it is said
     in the same place and with the same weight. It does not affect verification
     — paying restores the account on its own. --}}
@if ($subscriptionBlocked)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="receipt" class="size-4 mt-0.5 shrink-0" />
        <p>
            <span class="font-semibold">Your ${{ number_format($monthlyFee, 2) }} monthly fee is unpaid, so you
                cannot accept new orders.</span>
            Finish anything you are already carrying. Pay the operator and your account is restored
            immediately — your verification is not affected.
            <a href="{{ route('delivery.earnings') }}" class="font-semibold text-crit underline">See the details</a>.
        </p>
    </div>
@elseif ($subscriptionDaysLeft !== null && $subscriptionDaysLeft <= 7)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="receipt" class="size-4 mt-0.5 shrink-0" />
        <p>Your ${{ number_format($monthlyFee, 2) }} monthly fee is due
            {{ $subscriptionDaysLeft === 0 ? 'today' : 'in '.$subscriptionDaysLeft.' '.($subscriptionDaysLeft === 1 ? 'day' : 'days') }}
            ({{ $subscriptionDueAt->format('j M Y') }}). Pay the operator to keep accepting orders.</p>
    </div>
@endif

@if ($user->isOnCooldown())
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="clock" class="size-4 mt-0.5 shrink-0" />
        <p>
            <span class="font-semibold">You cannot accept orders until
                {{ $user->cooldown_all_until->format('H:i') }}.</span>
            This happens after cancelling an order you had already accepted. If you think it is a mistake, ask the
            operator to lift it.
        </p>
    </div>
@endif

@unless ($user->vehicle_type)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="truck" class="size-4 mt-0.5 shrink-0" />
        <p>No vehicle is set on your account, so no orders can be offered to you.
            <a href="{{ route('delivery.settings') }}" class="font-semibold underline">Set your vehicle</a>.</p>
    </div>
@endunless

<div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
    <x-ui.stat label="Delivered" :value="$completedOrders" icon="check" tone="good" />
    <x-ui.stat label="In progress" :value="$inProgressOrders" icon="clock"
               sub="accepted or in transit" />
    <x-ui.stat label="Fees earned" :value="'$'.number_format((float) $totalEarnings, 2)" icon="wallet"
               sub="all time" />
    <x-ui.stat label="Cancellations" :value="$user->cancellation_count ?? 0" icon="flag"
               :tone="($user->cancellation_count ?? 0) > 0 ? 'warn' : 'neutral'"
               sub="each one adds to the cooldown" />
</div>

<x-ui.panel title="Your recent orders" flush>
    <x-slot:actions>
        <x-ui.button :href="route('delivery.orders.my')" variant="quiet" size="sm">Full history</x-ui.button>
    </x-slot:actions>

    @if ($recentOrders->isEmpty())
        <x-ui.empty icon="map" title="No orders yet"
                    body="Open the map to see what is available for your vehicle nearby.">
            <x-slot:action>
                <x-ui.button :href="route('delivery.map')" icon="map">Find work</x-ui.button>
            </x-slot:action>
        </x-ui.empty>
    @else
        <x-ui.scroll>
            <table class="w-full text-sm" data-sortable>
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start" data-sort="num">Order</th>
                        <th class="px-4 py-3 text-start" data-sort="text">Shop</th>
                        <th class="px-4 py-3 text-start" data-sort="text">Client</th>
                        <th class="px-4 py-3 text-end" data-sort="num">Fee</th>
                        <th class="px-4 py-3 text-start">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($recentOrders as $order)
                        <tr>
                            <td class="px-4 py-3 font-bold tnum">#{{ $order->id }}</td>
                            <td class="px-4 py-3">{{ $order->shop?->shop_name }}</td>
                            <td class="px-4 py-3 text-ink-2">{{ $order->client_name }}</td>
                            <td class="px-4 py-3 text-end tnum">${{ number_format((float) $order->delivery_cost, 2) }}</td>
                            <td class="px-4 py-3"><x-ui.status :status="$order->status" /></td>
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
@endsection
