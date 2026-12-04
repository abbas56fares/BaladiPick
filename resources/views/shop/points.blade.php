@extends('layouts.app')

@section('title', 'Points')

@section('content')
@php $low = $shop->point_balance <= $lowBalanceThreshold; @endphp

<x-ui.page-header title="Order points"
                  sub="One point covers one dollar of delivery fee. Every charge and every top-up is listed below." />

<div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
    <x-ui.stat label="Points left" :value="$shop->point_balance" icon="coins"
               :tone="$shop->point_balance <= 0 ? 'crit' : ($low ? 'warn' : 'good')"
               :sub="'worth $'.number_format($shop->point_balance * $pointPrice, 2)" />
    <x-ui.stat label="Bought" :value="$pointsBought" icon="arrow-up" />
    <x-ui.stat label="Used" :value="$pointsSpent" icon="arrow-down" />
    <x-ui.stat label="Price per point" :value="'$'.number_format($pointPrice, 2)" icon="receipt"
               sub="set by the operator" />
</div>

@if ($shop->point_balance <= 0)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="alert" class="size-4 mt-0.5 shrink-0" />
        <p>With no points left you cannot create orders. Top-ups are arranged with the operator — once your transfer
            is recorded, your balance appears here immediately.</p>
    </div>
@endif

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
