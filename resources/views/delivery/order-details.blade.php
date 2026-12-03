@extends('layouts.app')

@section('title', 'Order #'.$order->id)

@section('content')
<x-ui.page-header :title="'Order #'.$order->id" :sub="$order->shop?->shop_name">
    <x-slot:actions>
        <x-ui.status :status="$order->status" />
        <x-ui.button :href="route('delivery.orders.my')" variant="ghost">All my orders</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:items-start">
    <div class="flex flex-col gap-4">
        <x-ui.panel title="The job">
            <x-order-facts :order="$order" />

            <div class="mt-4 flex flex-wrap gap-2">
                <x-ui.button variant="ghost" size="sm" icon="phone" :href="'tel:'.$order->client_phone">
                    Call the client
                </x-ui.button>

                @if ($order->shop?->phone)
                    <x-ui.button variant="ghost" size="sm" icon="store" :href="'tel:'.$order->shop->phone">
                        Call the shop
                    </x-ui.button>
                @endif

                @if ($order->client_lat && $order->client_lng)
                    <x-ui.button variant="ghost" size="sm" icon="pin" target="_blank" rel="noopener"
                                 :href="'https://www.google.com/maps/dir/?api=1&destination='.$order->client_lat.','.$order->client_lng">
                        Open in maps
                    </x-ui.button>
                @endif
            </div>
        </x-ui.panel>

        @if ($order->status === 'pending')
            <x-ui.panel title="Show this at the shop">
                <p class="text-sm text-ink-2">
                    The shop scans this code to hand the goods over. Only the shop can confirm a pickup — that is what
                    stops an order being marked collected without anyone visiting the shop.
                </p>

                <div class="mt-4 flex flex-col items-center gap-2">
                    <div class="p-4 bg-white border border-line rounded-panel">
                        {!! \SimpleSoftwareIO\QrCode\Facades\QrCode::size(190)->margin(0)->generate($order->qr_code) !!}
                    </div>
                    <code class="text-xs text-ink-3 tnum">{{ $order->qr_code }}</code>
                    <p class="text-xs text-ink-3">If the camera will not read it, the shop can type that in.</p>
                </div>
            </x-ui.panel>
        @endif

        @if ($order->status === 'in_transit')
            <x-ui.panel title="Close the delivery">
                <p class="text-sm text-ink-2">
                    The client was given a six-digit code when you collected the order. Enter it to mark this
                    delivered.
                </p>

                <form action="{{ route('delivery.orders.verify-otp', $order->id) }}" method="POST"
                      class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf

                    <x-ui.field label="The client's code" name="otp" class="flex-1">
                        <x-ui.input name="otp" inputmode="numeric" pattern="[0-9]*" maxlength="6" required autofocus
                                    autocomplete="one-time-code" placeholder="000000"
                                    class="text-lg font-bold tracking-[0.3em]" />
                    </x-ui.field>

                    <x-ui.button icon="check">Mark delivered</x-ui.button>
                </form>

                <form action="{{ route('delivery.orders.generate-otp', $order->id) }}" method="POST" class="mt-4"
                      data-confirm="Issue a new code? The one the client already has will stop working.">
                    @csrf
                    <x-ui.button variant="quiet" size="sm" icon="refresh">
                        The client never got the code — issue a new one
                    </x-ui.button>
                </form>

                @if ($order->delivery_otp_expires_at)
                    <p class="mt-2 text-xs text-ink-3">
                        The current code is valid until {{ $order->delivery_otp_expires_at->format('j M, H:i') }}.
                    </p>
                @endif
            </x-ui.panel>
        @endif
    </div>

    <div class="flex flex-col gap-4">
        <x-ui.panel title="Progress">
            <x-order-timeline :order="$order" />
        </x-ui.panel>

        @if ($order->status === 'pending')
            <x-ui.panel title="Cannot take this one?">
                <form action="{{ route('delivery.orders.cancel', $order->id) }}" method="POST"
                      data-confirm="Give this order back? It returns to the pool and you will be on a short cooldown.">
                    @csrf
                    <x-ui.button variant="danger" icon="x" class="w-full">Give the order back</x-ui.button>
                </form>

                <p class="mt-2 text-xs text-ink-3">
                    The order goes back to the pool and you are blocked from accepting anything for a short period,
                    which grows with each cancellation.
                </p>
            </x-ui.panel>
        @endif

        @if ($order->client_lat && $order->client_lng)
            <x-ui.panel title="Route" flush>
                <div id="route-map" class="h-[300px] z-0"></div>
                <p id="route-status" class="px-4 py-2.5 text-xs text-ink-3 border-t border-line">
                    Allow location access to draw the route from where you are.
                </p>
            </x-ui.panel>
        @endif
    </div>
</div>
@endsection

@if ($order->client_lat && $order->client_lng)
    @push('styles')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    @endpush

    @push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
    (function () {
        const client = { lat: @json((float) $order->client_lat), lng: @json((float) $order->client_lng) };
        const shop = { lat: @json((float) $order->shop_lat), lng: @json((float) $order->shop_lng) };
        const status = document.getElementById('route-status');

        const map = L.map('route-map').setView([client.lat, client.lng], 13);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: 'Map data © OpenStreetMap contributors',
        }).addTo(map);

        const points = [];

        L.marker([client.lat, client.lng], { icon: L.divIcon({ className: 'map-pin-order', iconSize: [16, 16] }) })
            .bindPopup('<strong>Client</strong><br>{{ addslashes($order->client_name) }}')
            .addTo(map);
        points.push([client.lat, client.lng]);

        if (shop.lat && shop.lng) {
            L.marker([shop.lat, shop.lng], { icon: L.divIcon({ className: 'map-pin-shop', iconSize: [22, 22] }) })
                .bindPopup('<strong>{{ addslashes($order->shop?->shop_name) }}</strong>')
                .addTo(map);
            points.push([shop.lat, shop.lng]);
        }

        map.fitBounds(L.latLngBounds(points).pad(0.3));

        // The route is only drawn once, when the driver opens the page and the
        // browser hands over a position. Nothing polls.
        if (!navigator.geolocation) {
            status.textContent = 'This browser cannot share your location, so no route is drawn.';
            return;
        }

        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                L.marker([coords.latitude, coords.longitude], {
                    icon: L.divIcon({ className: 'map-pin-self', iconSize: [20, 20] }),
                }).bindPopup('<strong>You are here</strong>').addTo(map);

                const url = 'https://router.project-osrm.org/route/v1/driving/' +
                    coords.longitude + ',' + coords.latitude + ';' + client.lng + ',' + client.lat +
                    '?overview=full&geometries=geojson';

                fetch(url)
                    .then((response) => response.json())
                    .then((data) => {
                        const route = data?.routes?.[0];

                        const line = route
                            ? L.geoJSON({ type: 'Feature', geometry: route.geometry },
                                { style: { color: '#0F5132', weight: 4 } })
                            : L.polyline([[coords.latitude, coords.longitude], [client.lat, client.lng]],
                                { color: '#0F5132', weight: 4, dashArray: '6 6' });

                        line.addTo(map);
                        map.fitBounds(line.getBounds().pad(0.2));

                        status.textContent = route
                            ? 'About ' + (route.distance / 1000).toFixed(1) + ' km by road, roughly ' +
                              Math.round(route.duration / 60) + ' minutes.'
                            : 'Routing was unavailable, so this is a straight line.';
                    })
                    .catch(() => {
                        status.textContent = 'Routing was unavailable. The pins still show where to go.';
                    });
            },
            () => {
                status.textContent = 'Location was not shared, so the route starts from the shop instead.';
            },
            { timeout: 8000 }
        );
    })();
    </script>
    @endpush
@endif
