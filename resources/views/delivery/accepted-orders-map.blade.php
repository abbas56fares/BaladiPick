@extends('layouts.app')

@section('title', 'My route')

@section('content')
<x-ui.page-header title="My route" sub="The orders you are carrying, and where they have to go.">
    <x-slot:actions>
        <x-ui.button :href="route('delivery.map')" variant="ghost" icon="map">Available orders</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:items-start">
    <x-ui.panel flush>
        <div id="route-map" class="h-[55vh] min-h-[320px] lg:h-[560px] z-0"></div>
        <p id="route-summary" class="px-4 py-2.5 text-xs text-ink-3 border-t border-line">Loading your orders…</p>
    </x-ui.panel>

    <x-ui.panel title="What you are carrying" flush>
        <div id="route-list" class="divide-y divide-line">
            <p class="px-4 py-6 text-sm text-ink-2 text-center">Loading…</p>
        </div>
    </x-ui.panel>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
      integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(function () {
    const map = L.map('route-map').setView([33.8938, 35.5018], 9);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: 'Map data © OpenStreetMap contributors',
    }).addTo(map);

    // featureGroup, not layerGroup: only a featureGroup can report the
    // bounds the map is fitted to.
    const pins = L.featureGroup().addTo(map);
    const summary = document.getElementById('route-summary');
    const list = document.getElementById('route-list');

    const shopIcon = L.divIcon({ className: 'map-pin-shop', iconSize: [22, 22] });
    const clientIcon = L.divIcon({ className: 'map-pin-order', iconSize: [16, 16] });
    const selfIcon = L.divIcon({ className: 'map-pin-self', iconSize: [20, 20] });

    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            L.marker([coords.latitude, coords.longitude], { icon: selfIcon })
                .bindPopup('<strong>You are here</strong>')
                .addTo(map);
        }, () => {}, { timeout: 8000 });
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (c) =>
            ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function render(input) {
        const orders = Array.isArray(input) ? input : Object.values(input ?? {});

        pins.clearLayers();

        if (!orders.length) {
            list.innerHTML = '<p class="px-4 py-6 text-sm text-ink-2 text-center">Nothing accepted right now.</p>';
            summary.textContent = 'No orders to plot.';
            return;
        }

        const labels = { pending: 'Collect from the shop', in_transit: 'Out for delivery' };

        list.innerHTML = orders.map((order) => `
            <a href="/delivery/orders/${order.id}" class="block px-4 py-3 hover:bg-sunken">
                <span class="flex items-center gap-2">
                    <span class="text-sm font-semibold truncate">${escapeHtml(order.shop ? order.shop.shop_name : '')}</span>
                    <span class="ms-auto text-sm font-bold tnum shrink-0">$${Number(order.delivery_cost || 0).toFixed(2)}</span>
                </span>
                <span class="block text-xs text-ink-3 truncate">
                    #${order.id} · ${escapeHtml(labels[order.status] || order.status)} · ${escapeHtml(order.client_name)}
                </span>
            </a>
        `).join('');

        orders.forEach((order) => {
            // Before pickup the driver needs the shop; after it, the client.
            const goingToShop = order.status === 'pending';

            if (goingToShop && order.shop_lat && order.shop_lng) {
                L.marker([order.shop_lat, order.shop_lng], { icon: shopIcon })
                    .bindPopup(`<strong>Collect — ${escapeHtml(order.shop ? order.shop.shop_name : '')}</strong><br>
                                Order #${order.id}<br><a href="/delivery/orders/${order.id}">Open the order</a>`)
                    .addTo(pins);
            }

            if (order.client_lat && order.client_lng) {
                L.marker([order.client_lat, order.client_lng], { icon: clientIcon })
                    .bindPopup(`<strong>Deliver — ${escapeHtml(order.client_name)}</strong><br>
                                Order #${order.id}<br>
                                <a href="tel:${escapeHtml(order.client_phone)}">${escapeHtml(order.client_phone)}</a><br>
                                <a href="/delivery/orders/${order.id}">Open the order</a>`)
                    .addTo(pins);
            }
        });

        const bounds = pins.getBounds();
        if (bounds.isValid()) {
            map.fitBounds(bounds.pad(0.25));
        }

        summary.textContent = orders.length + ' order(s) on your route.';
    }

    function load() {
        fetch(@json(route('delivery.orders.accepted')), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((response) => response.json())
            .then((payload) => render(payload.orders || []))
            .catch((error) => {
                console.error(error);
                summary.textContent = 'Could not load your orders. Reload the page to try again.';
                list.innerHTML = '<p class="px-4 py-6 text-sm text-crit text-center">Could not load your orders.</p>';
            });
    }

    load();
    window.setInterval(load, 20000);
})();
</script>
@endpush
