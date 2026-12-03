@extends('layouts.app')

@section('title', 'Order #'.$order->id)

@section('content')
<x-ui.page-header :title="'Order #'.$order->id" :sub="'Created '.$order->created_at->format('j M Y, H:i')">
    <x-slot:actions>
        <x-ui.status :status="$order->status" />
        <x-ui.button :href="route('shop.orders')" variant="ghost">All orders</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:items-start">
    <div class="flex flex-col gap-4">
        <x-ui.panel title="The order">
            <x-order-facts :order="$order" show-points />
        </x-ui.panel>

        @if ($order->status === 'pending')
            <x-ui.panel title="Confirm the pickup">
                <p class="text-sm text-ink-2">
                    {{ $order->delivery?->name ?? 'A driver' }} has accepted this order. Scan the code on their screen
                    — or type it in — to hand the goods over. This is what moves the order into transit; the driver
                    cannot do it from their side.
                </p>

                <form action="{{ route('shop.orders.verify-pickup', $order->id) }}" method="POST"
                      class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf

                    <x-ui.field label="Driver's code" name="qr_code" class="flex-1">
                        <x-ui.input name="qr_code" id="qr_code" required autofocus
                                    placeholder="ORDER-{{ $order->id }}-…" autocomplete="off" />
                    </x-ui.field>

                    <div class="flex gap-2">
                        <x-ui.button type="button" variant="ghost" icon="qr"
                                     onclick="document.getElementById('scanner').showModal()">Scan</x-ui.button>
                        <x-ui.button icon="check">Confirm</x-ui.button>
                    </div>
                </form>
            </x-ui.panel>
        @endif

        @if ($order->status === 'in_transit')
            <x-ui.panel title="On its way">
                <p class="text-sm text-ink-2">
                    {{ $order->delivery?->name }} collected this order
                    {{ $order->qr_verified_at?->diffForHumans() }}. The client was given a six-digit code at pickup;
                    the driver enters it to close the delivery.
                </p>
            </x-ui.panel>
        @endif
    </div>

    <div class="flex flex-col gap-4">
        <x-ui.panel title="Progress">
            <x-order-timeline :order="$order" />
        </x-ui.panel>

        @if ($order->delivery)
            <x-ui.panel title="Driver">
                <div class="flex items-center gap-3">
                    <span class="grid place-items-center size-10 rounded-full bg-sunken text-ink-2 text-xs font-bold">
                        {{ $order->delivery->initials() }}
                    </span>
                    <div class="min-w-0">
                        <p class="font-semibold truncate">{{ $order->delivery->name }}</p>
                        <p class="text-xs text-ink-3 capitalize">{{ $order->delivery->vehicle_type }}</p>
                    </div>
                    <a href="tel:{{ $order->delivery->phone }}" class="ms-auto">
                        <x-ui.button variant="ghost" size="sm" icon="phone">Call</x-ui.button>
                    </a>
                </div>
            </x-ui.panel>
        @endif

        @if (in_array($order->status, ['available', 'pending'], true))
            <x-ui.panel title="Change or cancel">
                <div class="flex flex-col gap-2">
                    <x-ui.button :href="route('shop.orders.edit', $order->id)" variant="ghost" icon="pencil">
                        Edit this order
                    </x-ui.button>

                    <form action="{{ route('shop.orders.cancel', $order->id) }}" method="POST"
                          data-confirm="Cancel order #{{ $order->id }}? The points charged for it come back.">
                        @csrf
                        <x-ui.button variant="danger" icon="x" class="w-full">Cancel the order</x-ui.button>
                    </form>

                    <p class="text-xs text-ink-3">
                        Cancelling before pickup returns the points in full. Once a driver has collected the goods it
                        can no longer be cancelled here.
                    </p>
                </div>
            </x-ui.panel>
        @endif
    </div>
</div>

@if ($order->status === 'pending')
    <dialog id="scanner" class="w-[min(28rem,calc(100vw-2rem))] bg-surface rounded-panel border border-line p-0 backdrop:bg-rail/50">
        <form method="dialog" class="flex items-center gap-3 px-5 py-4 border-b border-line bg-ground">
            <h2 class="text-sm font-bold tracking-tight">Scan the driver's code</h2>
            <button class="ms-auto grid place-items-center size-8 rounded-control text-ink-2 hover:bg-sunken"
                    aria-label="Close" data-stop-scanner>
                <x-icon name="x" class="size-4" />
            </button>
        </form>

        <div class="p-5">
            <div id="scanner-target" class="rounded-control overflow-hidden"></div>
            <p id="scanner-status" class="mt-3 text-sm text-ink-2 text-center">Allow camera access to start scanning.</p>
        </div>
    </dialog>
@endif
@endsection

@if ($order->status === 'pending')
    @push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.4/dist/html5-qrcode.min.js"></script>
    <script>
        (function () {
            const dialog = document.getElementById('scanner');
            const status = document.getElementById('scanner-status');
            const field = document.getElementById('qr_code');
            let scanner = null;

            function stop() {
                if (!scanner) return;

                scanner.stop().catch(() => {}).finally(() => {
                    scanner.clear();
                    scanner = null;
                });
            }

            // The camera is only ever started by someone opening this dialog,
            // and is stopped the moment it closes.
            new MutationObserver(() => {
                if (!dialog.open) {
                    stop();
                    return;
                }

                if (scanner) return;

                status.textContent = 'Starting the camera…';
                scanner = new Html5Qrcode('scanner-target');

                scanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: { width: 240, height: 240 } },
                    (decoded) => {
                        field.value = decoded;
                        status.textContent = 'Code read. Confirming…';
                        dialog.close();
                        field.form.requestSubmit();
                    },
                    () => {}
                ).then(() => {
                    status.textContent = 'Point the camera at the code on the driver’s screen.';
                }).catch(() => {
                    status.textContent = 'The camera is not available. Type the code in instead.';
                    scanner = null;
                });
            }).observe(dialog, { attributes: true, attributeFilter: ['open'] });

            dialog.addEventListener('close', stop);
        })();
    </script>
    @endpush
@endif
