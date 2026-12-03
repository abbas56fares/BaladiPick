{{--
    The navigation, defined once and rendered twice: in the desktop rail and in
    the mobile drawer. Grouped the way the work is grouped — Accounts,
    Operations, Money — so orders stop being a top-level browse.
--}}
@php
    $user = auth()->user();

    $groups = [];

    if ($user?->isAdmin()) {
        $pendingVerification = \App\Models\User::whereIn('role', ['shop', 'delivery'])
            ->where('verified', false)->where('is_demo', false)->count();
        $lowBalance = \App\Models\Shop::lowBalance()->count();
        $onCooldown = \App\Models\User::where('role', 'delivery')
            ->where('cooldown_all_until', '>', now())->count();

        $groups = [
            null => [
                ['admin.dashboard', 'Overview', 'grid', null],
            ],
            'Accounts' => [
                ['admin.accounts', 'Shops', 'store', $lowBalance ?: null],
                ['admin.drivers', 'Drivers', 'truck', null],
                ['admin.verification', 'Verification', 'shield', $pendingVerification ?: null],
                ['admin.cooldowns', 'Cooldowns', 'clock', $onCooldown ?: null],
            ],
            'Operations' => [
                ['admin.orders', 'Find an order', 'search', null],
            ],
            'Money' => [
                ['admin.points', 'Points ledger', 'coins', null],
                ['admin.payouts', 'Driver payouts', 'wallet', null],
                ['admin.reports', 'Reports', 'chart', null],
            ],
            'System' => [
                ['admin.settings', 'Settings', 'settings', null],
                ['admin.audit', 'Audit log', 'list', null],
                ['admin.system', 'Health', 'info', null],
            ],
        ];
    } elseif ($user?->isShop()) {
        $balance = (int) ($user->shop?->point_balance ?? 0);

        $groups = [
            null => [
                ['shop.dashboard', 'Dashboard', 'grid', null],
                ['shop.orders.create', 'New order', 'plus', null],
            ],
            'Orders' => [
                ['shop.orders', 'My orders', 'list', null],
                ['shop.orders.map', 'Map', 'map', null],
            ],
            'Account' => [
                ['shop.points', 'Points', 'coins', $balance <= 0 ? '0' : null],
                ['shop.profile', 'Shop profile', 'store', null],
            ],
        ];
    } elseif ($user?->isDelivery()) {
        $groups = [
            null => [
                ['delivery.dashboard', 'Dashboard', 'grid', null],
            ],
            'Work' => [
                ['delivery.map', 'Available orders', 'map', null],
                ['delivery.accepted.orders.map', 'My route', 'pin', null],
                ['delivery.orders.my', 'Order history', 'list', null],
            ],
            'Account' => [
                ['delivery.earnings', 'Earnings', 'wallet', null],
                ['delivery.settings', 'Settings', 'settings', null],
            ],
        ];
    }
@endphp

<nav class="flex flex-col gap-5" aria-label="Main">
    @foreach ($groups as $heading => $items)
        <div class="flex flex-col gap-0.5">
            @if ($heading)
                <p class="px-3 pb-1 text-[10px] font-bold uppercase tracking-[0.12em] text-rail-ink/45">{{ $heading }}</p>
            @endif

            @foreach ($items as [$route, $label, $icon, $badge])
                @php $active = request()->routeIs($route) || request()->routeIs($route.'.*'); @endphp
                <a href="{{ route($route) }}"
                   @if ($active) aria-current="page" @endif
                   class="flex items-center gap-2.5 min-h-touch px-3 rounded-control text-sm font-medium
                          {{ $active
                              ? 'bg-rail-active text-white font-semibold'
                              : 'text-rail-ink/80 hover:bg-rail-active/60 hover:text-white' }}">
                    <x-icon :name="$icon" class="size-4 shrink-0 {{ $active ? 'text-saffron' : '' }}" />
                    <span class="truncate">{{ $label }}</span>

                    @if ($badge)
                        {{-- Hidden from assistive technology on purpose: folded
                             into the link's name it reads as "Shops 1", which
                             is ambiguous. The count is a glance aid, and the
                             screen it leads to states it properly. --}}
                        <span aria-hidden="true"
                              class="ms-auto min-w-5 px-1.5 py-0.5 text-[11px] font-bold tnum text-center rounded-full
                                     bg-saffron text-rail">{{ $badge }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    @endforeach
</nav>
