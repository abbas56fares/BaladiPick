@extends('layouts.app')

@section('title', $driver->name)

@section('content')
<x-ui.page-header :title="$driver->name" :sub="ucfirst($driver->vehicle_type ?? 'no vehicle set').' · joined '.$driver->created_at->format('j M Y')">
    <x-slot:actions>
        <x-ui.button :href="route('admin.drivers.edit', $driver)" variant="ghost" icon="pencil">Edit details</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

{{-- An unpaid monthly fee is its own block, separate from verification: the
     identity document is still approved, the driver simply owes money. --}}
@if ($driver->subscriptionBlocked())
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="receipt" class="size-4 mt-0.5 shrink-0" />
        <p>
            <span class="font-semibold">Blocked since
                {{ $driver->subscription_disabled_at->format('j M Y') }} — monthly fee unpaid.</span>
            Cannot accept new orders. Still verified; recording a payment restores the account on its own.
        </p>
    </div>
@endif

@if ($driver->isOnCooldown())
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="clock" class="size-4 mt-0.5 shrink-0" />
        <p>
            <span class="font-semibold">Locked out until {{ $driver->cooldown_all_until->format('j M, H:i') }}.</span>
            {{ $driver->cancellation_count }} cancellation(s) on record. Release it below if that is wrong.
        </p>
    </div>
@endif

<div class="grid gap-3 grid-cols-2 md:grid-cols-3 lg:grid-cols-5">
    <x-ui.stat label="Fees collected" :value="'$'.number_format($feesEarned, 2)" icon="wallet" tone="good"
               sub="cash, taken from clients" />
    <x-ui.stat label="Delivered" :value="$driver->deliveryOrders()->where('status', 'delivered')->count()" icon="check" />
    <x-ui.stat label="Cancellations" :value="$driver->cancellation_count ?? 0" icon="flag"
               :tone="($driver->cancellation_count ?? 0) > 2 ? 'warn' : 'neutral'" />
    <x-ui.stat label="Fee due" :value="$driver->subscription_due_at?->format('j M Y') ?? '—'" icon="receipt"
               :tone="$driver->subscriptionBlocked() ? 'crit' : (($subscriptionDaysLeft !== null && $subscriptionDaysLeft <= 7) ? 'warn' : 'neutral')"
               :sub="$driver->subscription_due_at
                   ? '$'.number_format($monthlyFee, 2).' a month'
                   : 'starts when verified'" />
    <x-ui.stat label="Fees paid" :value="'$'.number_format($subscriptionsPaid, 2)" icon="check"
               :sub="$subscriptionHistory->count().' month(s) recorded'" />
</div>

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:items-start">
    <div class="flex flex-col gap-4">
        <x-ui.panel title="Recent orders" flush>
            @if ($orders->isEmpty())
                <x-ui.empty icon="list" title="No orders yet" />
            @else
                <x-ui.scroll>
                    <table class="w-full text-sm">
                        <thead class="bg-ground">
                            <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                                <th class="px-4 py-3 text-start">Order</th>
                                <th class="px-4 py-3 text-start">Shop</th>
                                <th class="px-4 py-3 text-end">Fee</th>
                                <th class="px-4 py-3 text-start">Status</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($orders as $order)
                                <tr>
                                    <td class="px-4 py-3 font-bold tnum">#{{ $order->id }}</td>
                                    <td class="px-4 py-3">{{ $order->shop?->shop_name }}</td>
                                    <td class="px-4 py-3 text-end tnum">${{ number_format((float) $order->delivery_cost, 2) }}</td>
                                    <td class="px-4 py-3"><x-ui.status :status="$order->status" /></td>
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

        <x-ui.panel title="Monthly fees" :count="$subscriptionHistory->count().' recorded'" flush>
            @if ($subscriptionHistory->isEmpty())
                <x-ui.empty icon="receipt" title="No monthly fee recorded"
                            body="Each $10 month received is listed here with the period it covered." />
            @else
                <x-ui.scroll>
                    <table class="w-full text-sm">
                        <thead class="bg-ground">
                            <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                                <th class="px-4 py-3 text-start">Period covered</th>
                                <th class="px-4 py-3 text-end">Amount</th>
                                <th class="px-4 py-3 text-start">Reference</th>
                                <th class="px-4 py-3 text-start">Recorded by</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($subscriptionHistory as $period)
                                <tr>
                                    <td class="px-4 py-3 whitespace-nowrap tnum">{{ $period->periodLabel() }}</td>
                                    <td class="px-4 py-3 text-end tnum">${{ number_format((float) $period->amount, 2) }}</td>
                                    <td class="px-4 py-3 text-ink-2">{{ $period->reference ?? '—' }}</td>
                                    <td class="px-4 py-3 text-ink-2">{{ $period->recordedBy?->name ?? 'system' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-ui.scroll>
            @endif
        </x-ui.panel>

        <x-ui.panel title="Past payouts" flush>
            <x-slot:actions>
                <x-ui.button :href="route('admin.payouts')" variant="quiet" size="sm">Payout screen</x-ui.button>
            </x-slot:actions>

            @if ($payouts->isEmpty())
                <x-ui.empty icon="wallet" title="Nothing paid out yet"
                            body="Record a payout from the Driver payouts screen." />
            @else
                <ul class="divide-y divide-line">
                    @foreach ($payouts as $payout)
                        <li class="flex items-center gap-3 px-4 py-3">
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold tnum">
                                    {{ $payout->period_start->format('j M') }} – {{ $payout->period_end->format('j M Y') }}
                                </span>
                                <span class="block text-xs text-ink-3">
                                    {{ $payout->orders_count }} deliveries · {{ $payout->reference }}
                                </span>
                            </span>
                            <span class="text-sm font-bold tnum shrink-0">${{ number_format((float) $payout->amount, 2) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>
    </div>

    <div class="flex flex-col gap-4">
        <x-ui.panel title="The account">
            <dl class="grid gap-3 text-sm">
                <div>
                    <dt class="text-xs text-ink-3">Email</dt>
                    <dd class="font-semibold truncate">{{ $driver->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-3">Phone</dt>
                    <dd><a href="tel:{{ $driver->phone }}" class="font-semibold text-brand">{{ $driver->phone }}</a></dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-3">Licence number</dt>
                    <dd class="font-semibold tnum">{{ $driver->license_number ?? 'not recorded' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-3">Verification</dt>
                    <dd>
                        @if ($driver->verified)
                            <x-ui.chip tone="good">Verified</x-ui.chip>
                        @else
                            <x-ui.chip tone="warn">Not verified</x-ui.chip>
                        @endif
                    </dd>
                </div>
                @if ($driver->id_document_path)
                    <div>
                        <dt class="text-xs text-ink-3">Identity document</dt>
                        <dd class="mt-1">
                            <x-ui.button :href="route('documents.show', $driver)" variant="ghost" size="sm"
                                         icon="eye" target="_blank">View the document</x-ui.button>
                        </dd>
                    </div>
                @endif
            </dl>
        </x-ui.panel>

        <x-ui.panel title="Actions">
            {{--
            <div class="flex flex-col gap-2">
                @if ($driver->verified)
                    <x-ui.dialog id="disable-driver" title="Disable {{ $driver->name }}" trigger="Disable the driver"
                                 trigger-variant="ghost" trigger-icon="x" trigger-size="md">
                        <form action="{{ route('admin.drivers.disable', $driver) }}" method="POST" class="flex flex-col gap-4">
                            @csrf
                            <p class="text-sm text-ink-2">They keep their history but cannot accept new orders.</p>
                            <x-ui.field label="Reason" name="reason" required>
                                <x-ui.input name="reason" required autofocus />
                            </x-ui.field>
                            <x-ui.button variant="danger">Disable</x-ui.button>
                        </form>
                    </x-ui.dialog>
                @else
                    <form action="{{ route('admin.drivers.verify', $driver) }}" method="POST">
                        @csrf
                        <x-ui.button icon="check" class="w-full">Verify the driver</x-ui.button>
                    </form>
                @endif

                @if ($driver->isOnCooldown() || ($driver->cancellation_count ?? 0) > 0)
                    <x-ui.dialog id="release" title="Release {{ $driver->name }}" trigger="Release the cooldown"
                                 trigger-variant="ghost" trigger-icon="refresh" trigger-size="md">
                        <form action="{{ route('admin.drivers.release-cooldown', $driver) }}" method="POST" class="flex flex-col gap-4">
                            @csrf
                            <p class="text-sm text-ink-2">
                                Clears the lockout so they can accept orders again. Until this existed, a driver
                                locked out by mistake needed someone with database access to recover.
                            </p>
                            <x-ui.field label="Reason" name="reason" required>
                                <x-ui.input name="reason" required autofocus
                                            placeholder="Cancelled because the shop was closed" />
                            </x-ui.field>
                            <label class="flex items-start gap-2.5 text-sm text-ink-2">
                                <input type="checkbox" name="reset_count" value="1"
                                       class="mt-0.5 size-4 rounded border-line text-brand focus:ring-brand">
                                <span>Also reset the cancellation count to zero — otherwise the next cancellation
                                    starts from {{ $driver->cancellation_count }} again.</span>
                            </label>
                            <x-ui.button icon="refresh">Release</x-ui.button>
                        </form>
                    </x-ui.dialog>
                @endif

                <x-ui.dialog id="notify-driver" title="Message {{ $driver->name }}" trigger="Send a message"
                             trigger-variant="ghost" trigger-icon="bell" trigger-size="md">
                    <form action="{{ route('admin.drivers.notify', $driver) }}" method="POST" class="flex flex-col gap-4">
                        @csrf
                        <x-ui.field label="Subject" name="title" required>
                            <x-ui.input name="title" required autofocus />
                        </x-ui.field>
                        <x-ui.field label="Message" name="message" required>
                            <x-ui.textarea name="message" rows="4" required></x-ui.textarea>
                        </x-ui.field>
                        <x-ui.button icon="bell">Send it</x-ui.button>
                    </form>
                </x-ui.dialog>

                <form action="{{ route('admin.drivers.reset-password', $driver) }}" method="POST"
                      data-confirm="Issue a new temporary password? Their current password stops working immediately.">
                    @csrf
                    <x-ui.button variant="ghost" icon="key" class="w-full">Reset their password</x-ui.button>
                </form>
            </div>
            --}}

            <x-admin-readonly-note action="Verifying, disabling, messaging a driver and releasing a cooldown"
                                   route="admin.drivers.*" />
        </x-ui.panel>
    </div>
</div>
@endsection
