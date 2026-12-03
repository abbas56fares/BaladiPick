@extends('layouts.app')

@section('title', 'Points ledger')

@section('content')
<x-ui.page-header title="Points ledger"
                  sub="Every point in and out, across every account. Nothing here can be edited — that is the point of it." />

<div class="grid gap-3 grid-cols-2 lg:grid-cols-3">
    <x-ui.stat label="Points sold, all time" :value="number_format($totalSold)" icon="coins" tone="good"
               :sub="'worth $'.number_format($totalSold * $pointPrice, 2).' at the current price'" />
    <x-ui.stat label="Still in shop balances" :value="number_format($totalOutstanding)" icon="wallet"
               sub="sold but not yet used" />
    <x-ui.stat label="Price per point" :value="'$'.number_format($pointPrice, 2)" icon="receipt"
               sub="change it in Settings" />
</div>

<x-ui.panel flush>
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2 w-full">
            <x-ui.select name="shop" class="w-auto">
                <option value="">Every account</option>
                @foreach ($shops as $shop)
                    <option value="{{ $shop->id }}" @selected((string) $shopId === (string) $shop->id)>{{ $shop->shop_name }}</option>
                @endforeach
            </x-ui.select>

            <x-ui.select name="reason" class="w-auto">
                <option value="">Any reason</option>
                @foreach (['top_up' => 'Top-ups', 'spend' => 'Order charges', 'refund' => 'Refunds',
                           'adjustment' => 'Corrections', 'opening_balance' => 'Opening balances'] as $value => $label)
                    <option value="{{ $value }}" @selected($reason === $value)>{{ $label }}</option>
                @endforeach
            </x-ui.select>

            <x-ui.button variant="ghost" size="sm" icon="search">Filter</x-ui.button>

            @if (request()->hasAny(['shop', 'reason']))
                <x-ui.button :href="route('admin.points')" variant="quiet" size="sm">Clear</x-ui.button>
            @endif
        </form>
    </x-slot:actions>

    @if ($transactions->isEmpty())
        <x-ui.empty icon="coins" title="Nothing matches that"
                    body="No point movement fits the filters. Clear them to see everything." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">When</th>
                        <th class="px-4 py-3 text-start">Account</th>
                        <th class="px-4 py-3 text-start">Reason</th>
                        <th class="px-4 py-3 text-start">Who</th>
                        <th class="px-4 py-3 text-start">Reference / note</th>
                        <th class="px-4 py-3 text-end">Points</th>
                        <th class="px-4 py-3 text-end">Balance after</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($transactions as $transaction)
                        <tr>
                            <td class="px-4 py-3 text-ink-2 whitespace-nowrap tnum">{{ $transaction->created_at->format('j M Y, H:i') }}</td>
                            <td class="px-4 py-3">
                                @if ($transaction->shop)
                                    <a href="{{ route('admin.accounts.show', $transaction->shop) }}"
                                       class="font-semibold hover:text-brand">{{ $transaction->shop->shop_name }}</a>
                                @else
                                    <span class="text-ink-3">deleted account</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-semibold">{{ $transaction->reasonLabel() }}</span>
                                @if ($transaction->order_id)
                                    <a href="{{ route('admin.orders.show', $transaction->order_id) }}"
                                       class="block text-xs font-semibold text-brand">Order #{{ $transaction->order_id }}</a>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-ink-2">{{ $transaction->user?->name ?? 'system' }}</td>
                            <td class="px-4 py-3 text-ink-2">
                                {{ $transaction->reference }}
                                @if ($transaction->note)
                                    <span class="block text-xs text-ink-3">{{ $transaction->note }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end font-bold tnum {{ $transaction->isCredit() ? 'text-good' : 'text-ink' }}">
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

{{ $transactions->links() }}
@endsection
