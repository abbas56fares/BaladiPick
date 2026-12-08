@extends('layouts.app')

@section('title', $shop->shop_name)

@section('content')
@php $threshold = (int) \App\Models\Setting::get('low_balance_threshold', 20); @endphp

<x-ui.page-header :title="$shop->shop_name" :sub="$shop->address">
    <x-slot:actions>
        <x-ui.button :href="route('admin.accounts.edit', $shop)" variant="ghost" icon="pencil">Edit details</x-ui.button>
        <x-ui.button :href="route('admin.accounts.ledger', $shop)" variant="ghost" icon="list">Full ledger</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
    <x-ui.stat label="Points left" :value="$shop->point_balance" icon="coins"
               :tone="$shop->point_balance <= 0 ? 'crit' : ($shop->point_balance <= $threshold ? 'warn' : 'good')" />
    <x-ui.stat label="Bought" :value="$pointsBought" icon="arrow-up" />
    <x-ui.stat label="Used" :value="$pointsSpent" icon="arrow-down" />
    <x-ui.stat label="Last top-up" :value="$lastTopUp ? $lastTopUp->created_at->format('j M') : 'never'" icon="clock"
               :sub="$lastTopUp ? '+'.$lastTopUp->points.' points · '.$lastTopUp->reference : 'no top-up recorded'" />
</div>

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:items-start">
    <div class="flex flex-col gap-4">
        <x-ui.panel title="Move points">
            {{--
            <div class="flex flex-wrap gap-2">
                <x-ui.dialog id="top-up" title="Top up {{ $shop->shop_name }}" trigger="Top up" trigger-variant="primary"
                             trigger-icon="plus" trigger-size="md">
                    <form action="{{ route('admin.accounts.top-up', $shop) }}" method="POST" class="flex flex-col gap-4">
                        @csrf

                        <x-ui.field label="Points to add" name="points" required
                                    hint="One point is worth ${{ number_format((float) \App\Models\Setting::get('point_price_usd', 1), 2) }}.">
                            <x-ui.input type="number" name="points" min="1" max="100000" required autofocus />
                        </x-ui.field>

                        <x-ui.field label="Payment reference" name="reference" required
                                    hint="The OMT, Whish or bank reference. Required — a credit nobody can trace back is a credit nobody can check.">
                            <x-ui.input name="reference" required placeholder="OMT-123456" />
                        </x-ui.field>

                        <x-ui.field label="Note" name="note">
                            <x-ui.input name="note" placeholder="Optional" />
                        </x-ui.field>

                        <x-ui.field label="Your password" name="operator_password" required
                                    hint="Confirms it is you moving money.">
                            <x-ui.input type="password" name="operator_password" required autocomplete="current-password" />
                        </x-ui.field>

                        <x-ui.button icon="coins">Add the points</x-ui.button>
                    </form>
                </x-ui.dialog>

                <x-ui.dialog id="adjust" title="Adjust {{ $shop->shop_name }}" trigger="Correction"
                             trigger-variant="ghost" trigger-icon="refresh" trigger-size="md">
                    <form action="{{ route('admin.accounts.adjust', $shop) }}" method="POST" class="flex flex-col gap-4">
                        @csrf

                        <p class="text-sm text-ink-2">
                            For goodwill, or to undo a mistake. It is written as a new ledger row — nothing is edited
                            or removed.
                        </p>

                        <x-ui.field label="Direction" name="direction" required>
                            <x-ui.select name="direction" required>
                                <option value="credit">Credit — give points</option>
                                <option value="debit">Debit — take points back</option>
                            </x-ui.select>
                        </x-ui.field>

                        <x-ui.field label="Points" name="points" required>
                            <x-ui.input type="number" name="points" min="1" max="100000" required />
                        </x-ui.field>

                        <x-ui.field label="Reason" name="note" required hint="Required. This is what the ledger shows.">
                            <x-ui.input name="note" required placeholder="Goodwill after order #412 went wrong" />
                        </x-ui.field>

                        <x-ui.field label="Your password" name="operator_password" required>
                            <x-ui.input type="password" name="operator_password" required autocomplete="current-password" />
                        </x-ui.field>

                        <x-ui.button icon="refresh">Write the correction</x-ui.button>
                    </form>
                </x-ui.dialog>
            </div>
            --}}

            <x-admin-readonly-note action="Moving points" route="admin.accounts.top-up / admin.accounts.adjust" />
        </x-ui.panel>

        <x-ui.panel title="Recent point movements" flush>
            <x-slot:actions>
                <x-ui.button :href="route('admin.accounts.ledger', $shop)" variant="quiet" size="sm">Full ledger</x-ui.button>
            </x-slot:actions>

            @if ($transactions->isEmpty())
                <x-ui.empty icon="coins" title="Nothing recorded yet"
                            body="Top this account up and the first row appears here." />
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
                            @foreach ($transactions as $transaction)
                                <tr>
                                    <td class="px-4 py-3 text-ink-2 whitespace-nowrap tnum">{{ $transaction->created_at->format('j M, H:i') }}</td>
                                    <td class="px-4 py-3">
                                        <span class="font-semibold">{{ $transaction->reasonLabel() }}</span>
                                        @if ($transaction->reference)
                                            <span class="block text-xs text-ink-3">{{ $transaction->reference }}</span>
                                        @endif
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

        <x-ui.panel title="Recent orders" flush>
            @if ($orders->isEmpty())
                <x-ui.empty icon="receipt" title="No orders yet" />
            @else
                <x-ui.scroll>
                    <table class="w-full text-sm">
                        <thead class="bg-ground">
                            <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                                <th class="px-4 py-3 text-start">Order</th>
                                <th class="px-4 py-3 text-start">Client</th>
                                <th class="px-4 py-3 text-start">Driver</th>
                                <th class="px-4 py-3 text-end">Fee</th>
                                <th class="px-4 py-3 text-start">Status</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($orders as $order)
                                <tr>
                                    <td class="px-4 py-3 font-bold tnum">#{{ $order->id }}</td>
                                    <td class="px-4 py-3">{{ $order->client_name }}</td>
                                    <td class="px-4 py-3 text-ink-2">{{ $order->delivery?->name ?? '—' }}</td>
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
    </div>

    <div class="flex flex-col gap-4">
        <x-ui.panel title="The account">
            <dl class="grid gap-3 text-sm">
                <div>
                    <dt class="text-xs text-ink-3">Owner</dt>
                    <dd class="font-semibold">{{ $shop->user?->name }}</dd>
                    <dd class="text-xs text-ink-2">{{ $shop->user?->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-3">Phone</dt>
                    <dd><a href="tel:{{ $shop->phone }}" class="font-semibold text-brand">{{ $shop->phone }}</a></dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-3">Verification</dt>
                    <dd>
                        @if ($shop->is_verified)
                            <x-ui.chip tone="good">Verified</x-ui.chip>
                        @else
                            <x-ui.chip tone="warn">Not verified</x-ui.chip>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-3">Location</dt>
                    <dd class="tnum text-ink-2">
                        {{ $shop->hasLocation() ? number_format((float) $shop->latitude, 5).', '.number_format((float) $shop->longitude, 5) : 'not pinned' }}
                    </dd>
                </div>
                @if ($shop->user?->id_document_path)
                    <div>
                        <dt class="text-xs text-ink-3">Identity document</dt>
                        <dd class="mt-1">
                            <x-ui.button :href="route('documents.show', $shop->user)" variant="ghost" size="sm"
                                         icon="eye" target="_blank">View the document</x-ui.button>
                        </dd>
                    </div>
                @endif
            </dl>
        </x-ui.panel>

        <x-ui.panel title="Actions">
            {{--
            <div class="flex flex-col gap-2">
                @if ($shop->is_verified)
                    <x-ui.dialog id="disable" title="Disable {{ $shop->shop_name }}" trigger="Disable the account"
                                 trigger-variant="ghost" trigger-icon="x" trigger-size="md">
                        <form action="{{ route('admin.accounts.disable', $shop) }}" method="POST" class="flex flex-col gap-4">
                            @csrf
                            <p class="text-sm text-ink-2">They keep their account and their points but cannot create
                                orders until verified again.</p>
                            <x-ui.field label="Reason" name="reason" required hint="Recorded in the audit log.">
                                <x-ui.input name="reason" required autofocus />
                            </x-ui.field>
                            <x-ui.button variant="danger">Disable</x-ui.button>
                        </form>
                    </x-ui.dialog>
                @else
                    <form action="{{ route('admin.accounts.verify', $shop) }}" method="POST">
                        @csrf
                        <x-ui.button icon="check" class="w-full">Verify the account</x-ui.button>
                    </form>
                @endif

                <x-ui.dialog id="notify" title="Message {{ $shop->user?->name }}" trigger="Send a message"
                             trigger-variant="ghost" trigger-icon="bell" trigger-size="md">
                    <form action="{{ route('admin.accounts.notify', $shop) }}" method="POST" class="flex flex-col gap-4">
                        @csrf
                        <x-ui.field label="Subject" name="title" required>
                            <x-ui.input name="title" required autofocus placeholder="Your balance is running low" />
                        </x-ui.field>
                        <x-ui.field label="Message" name="message" required>
                            <x-ui.textarea name="message" rows="4" required></x-ui.textarea>
                        </x-ui.field>
                        <x-ui.button icon="bell">Send it</x-ui.button>
                    </form>
                </x-ui.dialog>

                <form action="{{ route('admin.accounts.reset-password', $shop) }}" method="POST"
                      data-confirm="Issue a new temporary password? Their current password stops working immediately.">
                    @csrf
                    <x-ui.button variant="ghost" icon="key" class="w-full">Reset their password</x-ui.button>
                </form>

                <x-ui.dialog id="close" title="Close {{ $shop->shop_name }}" trigger="Close the account"
                             trigger-variant="ghost" trigger-icon="alert" trigger-size="md">
                    <form action="{{ route('admin.accounts.close', $shop) }}" method="POST" class="flex flex-col gap-4">
                        @csrf
                        <p class="text-sm text-crit">
                            This retires the login and drops their identity document. Orders and the point ledger are
                            kept, because they are the business record. It is refused while the balance is above zero
                            or an order is still in progress.
                        </p>
                        <x-ui.field label="Reason" name="reason" required>
                            <x-ui.input name="reason" required autofocus />
                        </x-ui.field>
                        <x-ui.field label="Your password" name="operator_password" required>
                            <x-ui.input type="password" name="operator_password" required autocomplete="current-password" />
                        </x-ui.field>
                        <x-ui.button variant="danger">Close it permanently</x-ui.button>
                    </form>
                </x-ui.dialog>
            </div>
            --}}

            <x-admin-readonly-note action="Verifying, disabling, messaging and closing an account"
                                   route="admin.accounts.*" />
        </x-ui.panel>
    </div>
</div>
@endsection
