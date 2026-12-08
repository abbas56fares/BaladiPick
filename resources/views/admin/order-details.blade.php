@extends('layouts.app')

@section('title', 'Order #'.$order->id)

@section('content')
@php $charged = abs((int) $order->pointTransactions->sum('points')); @endphp

<x-ui.page-header :title="'Order #'.$order->id"
                  :sub="$order->shop?->shop_name.' · created '.$order->created_at->format('j M Y, H:i')">
    <x-slot:actions>
        <x-ui.status :status="$order->status" />
        <x-ui.button :href="route('admin.orders')" variant="ghost">Find another</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:items-start">
    <div class="flex flex-col gap-4">
        <x-ui.panel title="The order">
            <x-order-facts :order="$order" show-points :charged="$charged" />
        </x-ui.panel>

        <x-ui.panel title="Point movements on this order" flush>
            @if ($order->pointTransactions->isEmpty())
                <x-ui.empty icon="coins" title="No points were charged"
                            body="This order predates the points system, or its charge was never written." />
            @else
                <x-ui.scroll>
                    <table class="w-full text-sm">
                        <thead class="bg-ground">
                            <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                                <th class="px-4 py-3 text-start">When</th>
                                <th class="px-4 py-3 text-start">What</th>
                                <th class="px-4 py-3 text-end">Points</th>
                                <th class="px-4 py-3 text-end">Balance after</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($order->pointTransactions as $transaction)
                                <tr>
                                    <td class="px-4 py-3 text-ink-2 whitespace-nowrap tnum">{{ $transaction->created_at->format('j M, H:i') }}</td>
                                    <td class="px-4 py-3">
                                        <span class="font-semibold">{{ $transaction->reasonLabel() }}</span>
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

        <x-ui.panel title="Everything that was logged" :count="$order->logs->count().' entries'" flush>
            @if ($order->logs->isEmpty())
                <x-ui.empty icon="list" title="Nothing logged" />
            @else
                <ul class="divide-y divide-line">
                    @foreach ($order->logs->sortBy('created_at') as $log)
                        <li class="flex items-start gap-3 px-4 py-3">
                            <x-ui.status :status="$log->status" class="shrink-0" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm">{{ $log->note }}</span>
                                <span class="block text-xs text-ink-3 tnum">
                                    {{ $log->created_at->format('j M Y, H:i') }}
                                    @if ($log->changedBy)
                                        · {{ $log->changedBy->name }} ({{ $log->changedBy->role }})
                                    @endif
                                </span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>
    </div>

    <div class="flex flex-col gap-4">
        <x-ui.panel title="Progress">
            <x-order-timeline :order="$order" />
        </x-ui.panel>

        <x-ui.panel title="Who is involved">
            <dl class="grid gap-3 text-sm">
                <div>
                    <dt class="text-xs text-ink-3">Shop</dt>
                    <dd>
                        <a href="{{ route('admin.accounts.show', $order->shop) }}"
                           class="font-semibold hover:text-brand">{{ $order->shop?->shop_name }}</a>
                    </dd>
                    <dd class="text-xs text-ink-2 tnum">{{ $order->shop?->phone }}</dd>
                    <dd class="text-xs text-ink-3">Balance now: {{ $order->shop?->point_balance }} points</dd>
                </div>

                <div>
                    <dt class="text-xs text-ink-3">Driver</dt>
                    @if ($order->delivery)
                        <dd>
                            <a href="{{ route('admin.drivers.show', $order->delivery) }}"
                               class="font-semibold hover:text-brand">{{ $order->delivery->name }}</a>
                        </dd>
                        <dd class="text-xs text-ink-2 tnum">{{ $order->delivery->phone }}</dd>
                    @else
                        <dd class="text-ink-2">Nobody has accepted it</dd>
                    @endif
                </div>

                <div>
                    <dt class="text-xs text-ink-3">Delivery code</dt>
                    <dd class="text-ink-2">
                        @if ($order->delivery_verified)
                            Verified {{ $order->delivery_verified_at?->format('j M, H:i') }}
                        @elseif ($order->delivery_otp === null)
                            Not issued yet
                        @elseif ($order->otpHasExpired())
                            <span class="text-warn font-semibold">Expired</span> — the driver can issue a new one
                        @else
                            Issued, valid until {{ $order->delivery_otp_expires_at->format('j M, H:i') }}
                        @endif
                    </dd>
                    <dd class="text-xs text-ink-3">The code itself is stored only as a hash and cannot be read here.</dd>
                </div>
            </dl>
        </x-ui.panel>

        @if (! in_array($order->status, ['delivered', 'cancelled'], true))
            <x-ui.panel title="Cancel this order">
                {{--
                <form action="{{ route('admin.orders.cancel', $order->id) }}" method="POST" class="flex flex-col gap-4">
                    @csrf

                    <x-ui.field label="Reason" name="reason" required hint="Recorded on the order and in the audit log.">
                        <x-ui.input name="reason" required placeholder="Shop called, client not home" />
                    </x-ui.field>

                    @if ($order->status === 'in_transit')
                        <div class="px-3 py-2.5 rounded-control border text-sm text-warn bg-warn-bg border-warn-line">
                            <p>The driver has already collected these goods, so the points are
                                <span class="font-semibold">not</span> returned automatically — the work was done.
                                Decide below.</p>
                        </div>

                        <label class="flex items-start gap-2.5 text-sm text-ink-2">
                            <input type="checkbox" name="refund" value="1"
                                   class="mt-0.5 size-4 rounded border-line text-brand focus:ring-brand">
                            <span>Return the {{ $refundable }} point(s) anyway</span>
                        </label>
                    @else
                        <p class="text-sm text-ink-2">
                            Nobody has collected this order, so its {{ $refundable }} point(s) are returned
                            automatically.
                        </p>
                    @endif

                    <x-ui.button variant="danger" icon="x">Cancel the order</x-ui.button>
                </form>
                --}}
            </x-ui.panel>
        @endif
    </div>
</div>
@endsection
