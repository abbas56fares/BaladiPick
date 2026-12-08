@extends('layouts.app')

@section('title', 'Driver payouts')

@section('content')
<x-ui.page-header title="Driver payouts"
                  :sub="'Delivery fees earned between '.$from->format('j M').' and '.$to->format('j M Y')">
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-ui.field label="From">
                <x-ui.input type="date" name="from" value="{{ $from->toDateString() }}" class="w-auto" />
            </x-ui.field>
            <x-ui.field label="To">
                <x-ui.input type="date" name="to" value="{{ $to->toDateString() }}" class="w-auto" />
            </x-ui.field>
            <x-ui.button variant="ghost" icon="refresh">Apply</x-ui.button>
        </form>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid gap-3 grid-cols-2 lg:grid-cols-3">
    <x-ui.stat label="Owed for this period" :value="'$'.number_format($totalOutstanding, 2)" icon="wallet"
               :tone="$totalOutstanding > 0 ? 'warn' : 'good'" sub="fees earned, less what was paid" />
    <x-ui.stat label="Drivers with work" :value="$drivers->where('delivered_in_period', '>', 0)->count()" icon="truck" />
    <x-ui.stat label="Deliveries" :value="$drivers->sum('delivered_in_period')" icon="check" />
</div>

<x-ui.panel title="What each driver is owed" flush>
    @if ($drivers->isEmpty())
        <x-ui.empty icon="truck" title="No drivers yet" />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Driver</th>
                        <th class="px-4 py-3 text-end">Deliveries</th>
                        <th class="px-4 py-3 text-end">Fees earned</th>
                        <th class="px-4 py-3 text-end">Already paid</th>
                        <th class="px-4 py-3 text-end">Outstanding</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($drivers as $driver)
                        <tr>
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.drivers.show', $driver) }}"
                                   class="font-semibold hover:text-brand">{{ $driver->name }}</a>
                                <span class="block text-xs text-ink-3 capitalize">{{ $driver->vehicle_type }}</span>
                            </td>
                            <td class="px-4 py-3 text-end tnum">{{ $driver->delivered_in_period }}</td>
                            <td class="px-4 py-3 text-end tnum">${{ number_format((float) $driver->fees_in_period, 2) }}</td>
                            <td class="px-4 py-3 text-end tnum text-ink-2">${{ number_format($driver->already_paid, 2) }}</td>
                            <td class="px-4 py-3 text-end font-bold tnum {{ $driver->outstanding > 0 ? 'text-warn' : 'text-ink-3' }}">
                                ${{ number_format($driver->outstanding, 2) }}
                            </td>
                            <td class="px-4 py-3 text-end">
                                @if ($driver->outstanding > 0)
                                    <x-ui.dialog :id="'payout-'.$driver->id" :title="'Record a payout to '.$driver->name"
                                                 trigger="Mark paid" trigger-icon="wallet">
                                        {{--
                                        <form action="{{ route('admin.payouts.store', $driver) }}" method="POST"
                                              class="flex flex-col gap-4">
                                            @csrf

                                            <p class="text-sm text-ink-2">
                                                {{ $driver->delivered_in_period }} deliveries in this period, earning
                                                ${{ number_format((float) $driver->fees_in_period, 2) }}.
                                                ${{ number_format($driver->outstanding, 2) }} is still outstanding.
                                            </p>

                                            <div class="grid gap-4 sm:grid-cols-2">
                                                <x-ui.field label="Period from" name="period_start" required>
                                                    <x-ui.input type="date" name="period_start" value="{{ $from->toDateString() }}" required />
                                                </x-ui.field>
                                                <x-ui.field label="Period to" name="period_end" required>
                                                    <x-ui.input type="date" name="period_end" value="{{ $to->toDateString() }}" required />
                                                </x-ui.field>
                                            </div>

                                            <x-ui.field label="Amount paid" name="amount" required>
                                                <x-ui.input type="number" name="amount" step="0.01" min="0.01"
                                                            value="{{ number_format($driver->outstanding, 2, '.', '') }}" required />
                                            </x-ui.field>

                                            <x-ui.field label="Payment reference" name="reference" required
                                                        hint="The transfer reference, so this can be checked later.">
                                                <x-ui.input name="reference" required placeholder="OMT-998877" />
                                            </x-ui.field>

                                            <x-ui.field label="Note" name="note">
                                                <x-ui.input name="note" placeholder="Optional" />
                                            </x-ui.field>

                                            <x-ui.field label="Your password" name="operator_password" required
                                                        hint="Confirms it is you recording a payment.">
                                                <x-ui.input type="password" name="operator_password" required
                                                            autocomplete="current-password" />
                                            </x-ui.field>

                                            <x-ui.button icon="check">Record the payout</x-ui.button>
                                        </form>
                                        --}}
                                    </x-ui.dialog>
                                @else
                                    <span class="text-xs text-ink-3">nothing owed</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>

<x-ui.panel title="Recent payouts" :count="$recentPayouts->count()" flush>
    @if ($recentPayouts->isEmpty())
        <x-ui.empty icon="wallet" title="No payouts recorded yet"
                    body="Once you mark a period paid, it is listed here with its reference." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Driver</th>
                        <th class="px-4 py-3 text-start">Period</th>
                        <th class="px-4 py-3 text-end">Deliveries</th>
                        <th class="px-4 py-3 text-end">Amount</th>
                        <th class="px-4 py-3 text-start">Reference</th>
                        <th class="px-4 py-3 text-start">Recorded by</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($recentPayouts as $payout)
                        <tr>
                            <td class="px-4 py-3 font-semibold">{{ $payout->driver?->name }}</td>
                            <td class="px-4 py-3 tnum whitespace-nowrap">
                                {{ $payout->period_start->format('j M') }} – {{ $payout->period_end->format('j M Y') }}
                            </td>
                            <td class="px-4 py-3 text-end tnum">{{ $payout->orders_count }}</td>
                            <td class="px-4 py-3 text-end font-bold tnum">${{ number_format((float) $payout->amount, 2) }}</td>
                            <td class="px-4 py-3 text-xs text-ink-2">{{ $payout->reference }}</td>
                            <td class="px-4 py-3 text-xs text-ink-3">
                                {{ $payout->paidBy?->name }}
                                <span class="block tnum">{{ $payout->paid_at?->format('j M, H:i') }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>
@endsection
