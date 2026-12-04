@extends('layouts.app')

@section('title', $shop->shop_name.' — ledger')

@section('content')
<x-ui.page-header :title="$shop->shop_name.' — point ledger'"
                  sub="Append-only. A correction is a new row, never an edit.">
    <x-slot:actions>
        <x-ui.button :href="route('admin.accounts.show', $shop)" variant="ghost">Back to the account</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if ($drifted)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="alert" class="size-4 mt-0.5 shrink-0" />
        <p>
            <span class="font-semibold">This balance does not match its ledger.</span>
            The stored balance is {{ $shop->point_balance }}; adding up every row gives {{ $ledgerTotal }}. The ledger
            is the truth — something wrote the balance column directly, which only PointsService should ever do.
        </p>
    </div>
@endif

<div class="grid gap-3 grid-cols-2 lg:grid-cols-3">
    <x-ui.stat label="Stored balance" :value="$shop->point_balance" icon="coins"
               :tone="$drifted ? 'crit' : 'neutral'" />
    <x-ui.stat label="Ledger adds up to" :value="$ledgerTotal" icon="list"
               :tone="$drifted ? 'crit' : 'good'" :sub="$drifted ? 'does not match' : 'matches the balance'" />
    <x-ui.stat label="Entries" :value="$transactions->total()" icon="receipt" />
</div>

<x-ui.panel flush>
    @if ($transactions->isEmpty())
        <x-ui.empty icon="coins" title="Nothing recorded yet" />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">When</th>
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
                            <td class="px-4 py-3 font-semibold">
                                {{ $transaction->reasonLabel() }}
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
