@extends('layouts.app')

@section('title', 'Shop accounts')

@section('content')
<x-ui.page-header title="Shop accounts"
                  :sub="$shops->total().' shops · sorted by the ones closest to running out'" />

<x-ui.panel flush>
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2 w-full">
            <x-ui.input name="search" value="{{ request('search') }}" placeholder="Shop, owner, phone or address"
                        class="w-full sm:w-64" />

            <x-ui.select name="state" class="w-auto">
                <option value="">Any state</option>
                <option value="blocked" @selected($state === 'blocked')>Out of points</option>
                <option value="low" @selected($state === 'low')>Low balance</option>
                <option value="pending" @selected($state === 'pending')>Not verified</option>
                <option value="verified" @selected($state === 'verified')>Verified</option>
            </x-ui.select>

            <x-ui.select name="sort" class="w-auto">
                <option value="balance" @selected($sort === 'balance')>Lowest balance first</option>
                <option value="name" @selected($sort === 'name')>By name</option>
                <option value="orders" @selected($sort === 'orders')>Busiest this month</option>
            </x-ui.select>

            <x-ui.button variant="ghost" size="sm" icon="search">Filter</x-ui.button>

            @if (request()->hasAny(['search', 'state', 'sort']))
                <x-ui.button :href="route('admin.accounts')" variant="quiet" size="sm">Clear</x-ui.button>
            @endif
        </form>
    </x-slot:actions>

    @if ($shops->isEmpty())
        <x-ui.empty icon="store" title="No accounts match that"
                    body="Try a different search, or clear the filters." />
    @else
        <x-ui.scroll>
            <table class="w-full text-sm">
                <thead class="bg-ground">
                    <tr class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3">
                        <th class="px-4 py-3 text-start">Shop</th>
                        <th class="px-4 py-3 text-end">Balance</th>
                        <th class="px-4 py-3 text-end">Bought</th>
                        <th class="px-4 py-3 text-end">Used</th>
                        <th class="px-4 py-3 text-end">Orders this month</th>
                        <th class="px-4 py-3 text-start">State</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($shops as $shop)
                        @php
                            $bought = (int) $shop->pointTransactions()->where('points', '>', 0)->sum('points');
                            $used = abs((int) $shop->pointTransactions()->where('points', '<', 0)->sum('points'));
                            $tone = $shop->point_balance <= 0 ? 'crit' : ($shop->point_balance <= $lowBalanceThreshold ? 'warn' : null);
                        @endphp
                        <tr>
                            <td class="px-4 py-3">
                                <span class="flex items-center gap-2.5">
                                    <span class="grid place-items-center size-8 rounded-control bg-sunken text-ink-2 text-[11px] font-bold shrink-0">
                                        {{ $shop->user?->initials() ?? '—' }}
                                    </span>
                                    <span class="min-w-0">
                                        <a href="{{ route('admin.accounts.show', $shop) }}"
                                           class="block font-semibold truncate hover:text-brand">{{ $shop->shop_name }}</a>
                                        <span class="block text-xs text-ink-3 truncate">{{ $shop->user?->email }}</span>
                                    </span>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-end">
                                <span class="font-bold text-base tnum
                                             {{ $tone === 'crit' ? 'text-crit' : ($tone === 'warn' ? 'text-warn' : '') }}">
                                    {{ $shop->point_balance }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-end tnum text-ink-2">{{ $bought }}</td>
                            <td class="px-4 py-3 text-end tnum text-ink-2">{{ $used }}</td>
                            <td class="px-4 py-3 text-end tnum text-ink-2">{{ $shop->orders_this_month }}</td>
                            <td class="px-4 py-3">
                                @if (! $shop->is_verified)
                                    <x-ui.chip tone="warn">Not verified</x-ui.chip>
                                @elseif ($shop->point_balance <= 0)
                                    <x-ui.chip tone="crit">Blocked — no points</x-ui.chip>
                                @else
                                    <x-ui.chip tone="good">Trading</x-ui.chip>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end">
                                <x-ui.button :href="route('admin.accounts.show', $shop)" variant="ghost" size="sm">Open</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.scroll>
    @endif
</x-ui.panel>

{{ $shops->links() }}
@endsection
