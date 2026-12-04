@extends('layouts.app')

@section('title', 'Local delivery for Lebanese shops')

@section('content')
<div class="flex flex-col gap-10 sm:gap-14">

    <section class="grid gap-8 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] lg:items-center">
        <div class="flex flex-col gap-5">
            <x-ui.chip tone="brand" class="self-start">Built in Lebanon, for Lebanese shops</x-ui.chip>

            <h1 class="text-4xl sm:text-5xl font-extrabold tracking-[-0.035em] leading-[1.05]">
                Your own delivery network, without the international commission.
            </h1>

            <p class="text-base text-ink-2 max-w-[58ch]">
                BaladiPick connects independent shops with local bike, car and pickup drivers. Every handover is
                verified twice — the shop scans the driver's code at pickup, the client's code confirms the drop-off —
                so you always know where an order is and who has it.
            </p>

            <div class="flex flex-wrap gap-2.5">
                <x-ui.button :href="route('register')" icon="store">Register your shop</x-ui.button>
                <x-ui.button :href="route('login')" variant="ghost">Sign in</x-ui.button>
            </div>

            <div class="pt-2">
                <p class="text-xs font-semibold uppercase tracking-[0.1em] text-ink-3">Or look around first</p>
                <div class="mt-2.5 flex flex-wrap gap-2">
                    @foreach ([['shop', 'As a shop', 'store'], ['delivery', 'As a driver', 'truck'], ['admin', 'As the operator', 'shield']] as [$role, $label, $icon])
                        <form action="{{ route('demo.login', $role) }}" method="POST">
                            @csrf
                            <x-ui.button variant="ghost" size="sm" :icon="$icon">{{ $label }}</x-ui.button>
                        </form>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-ink-3">Demo accounts are read-only. Nothing you do in them changes anything.</p>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.panel class="sm:col-span-2">
                <div class="flex items-start gap-3">
                    <span class="grid place-items-center size-10 rounded-control bg-brand-soft text-brand shrink-0">
                        <x-icon name="coins" class="size-5" />
                    </span>
                    <div>
                        <h2 class="font-bold tracking-tight">You pay in order points</h2>
                        <p class="mt-1 text-sm text-ink-2">
                            Buy points up front; each delivery uses one point per dollar of delivery fee. No invoices,
                            no end-of-month surprise, and your balance and every charge are on one screen.
                        </p>
                    </div>
                </div>
            </x-ui.panel>

            @foreach ([
                ['store', 'Shops', 'Create an order, pin the client on the map, and see the fee before you commit. Confirm the pickup by scanning the driver\'s code.'],
                ['truck', 'Drivers', 'See only the jobs your vehicle can take, within the range it is priced for. Accept, navigate, and close the delivery with the client\'s code.'],
            ] as [$icon, $title, $body])
                <x-ui.panel>
                    <span class="grid place-items-center size-10 rounded-control bg-sunken text-brand">
                        <x-icon :name="$icon" class="size-5" />
                    </span>
                    <h2 class="mt-3 font-bold tracking-tight">{{ $title }}</h2>
                    <p class="mt-1 text-sm text-ink-2">{{ $body }}</p>
                </x-ui.panel>
            @endforeach
        </div>
    </section>

    <section class="flex flex-col gap-4">
        <div>
            <h2 class="text-2xl font-extrabold tracking-[-0.03em]">How a delivery runs</h2>
            <p class="mt-1 text-sm text-ink-2 max-w-[62ch]">
                Four steps, and the order cannot skip one. The numbering is the sequence — each step can only happen
                after the one before it.
            </p>
        </div>

        <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['The shop creates the order', 'The client is pinned on the map, the distance sets the fee, and the points are charged there and then.'],
                ['A driver accepts it', 'Only drivers with the right vehicle, within its range, and not on a cancellation cooldown can see it.'],
                ['The shop scans the driver', 'A QR code generated at acceptance. Scanning it is what moves the order into transit — the driver cannot do this alone.'],
                ['The client\'s code closes it', 'A six-digit code given to the client at pickup. The driver enters it to mark the order delivered.'],
            ] as $index => [$title, $body])
                <li class="bg-surface border border-line rounded-panel p-4 flex flex-col gap-2">
                    <span class="grid place-items-center size-7 rounded-full bg-rail text-saffron text-xs font-extrabold tnum">
                        {{ $index + 1 }}
                    </span>
                    <h3 class="font-bold text-sm tracking-tight">{{ $title }}</h3>
                    <p class="text-sm text-ink-2">{{ $body }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    <footer class="pt-6 border-t border-line text-xs text-ink-3 flex flex-wrap gap-x-4 gap-y-1">
        <span>BaladiPick — local delivery management.</span>
        <a href="{{ route('login') }}" class="font-semibold text-ink-2 hover:text-brand">Sign in</a>
        <a href="{{ route('register') }}" class="font-semibold text-ink-2 hover:text-brand">Register</a>
    </footer>
</div>
@endsection
