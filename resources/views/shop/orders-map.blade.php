@extends('layouts.app')

@section('title', 'Order map')

@section('content')
<x-ui.page-header title="Where your orders are"
                  sub="Every order still in progress, pinned at its delivery address.">
    <x-slot:actions>
        <x-ui.button :href="route('shop.orders')" variant="ghost" icon="list">List view</x-ui.button>
        <x-ui.button :href="route('shop.orders.create')" icon="plus">New order</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] lg:items-start">
    <x-ui.panel flush>
        <div id="shop-orders-map" class="h-[55vh] min-h-[340px] lg:h-[620px] z-0"></div>
    </x-ui.panel>

    <x-ui.panel title="In progress" flush>
        <div id="order-list" class="divide-y divide-line">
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
    const shop = { lat: @json((float) $shop->latitude), lng: @json((float) $shop->longitude) };
    const map = L.map('shop-orders-map').setView([shop.lat || 33.8938, shop.lng || 35.5018], 12);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: 'Map data © OpenStreetMap contributors',
    }).addTo(map);

    // featureGroup, not layerGroup: only a featureGroup can report the
    // bounds the map is fitted to.
    const pins = L.featureGroup().addTo(map);
    const list = document.getElementById('order-list');

    if (shop.lat && shop.lng) {
        L.marker([shop.lat, shop.lng], { icon: L.divIcon({ className: 'map-pin-shop', iconSize: [22, 22] }) })
            .bindPopup('<strong>{{ addslashes($shop->shop_name) }}</strong>')
            .addTo(map);
    }

    const statusLabels = {
        available: 'Waiting for a driver',
        pending: 'Driver assigned',
        in_transit: 'In transit',
    };

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (c) =>
            ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function render(input) {
        const orders = Array.isArray(input) ? input : Object.values(input ?? {});

        pins.clearLayers();

        if (!orders.length) {
            list.innerHTML = '<p class="px-4 py-6 text-sm text-ink-2 text-center">Nothing in progress right now.</p>';
            return;
        }

        list.innerHTML = orders.map((order) => `
            <a href="/shop/orders/${order.id}" class="block px-4 py-3 hover:bg-sunken">
                <span class="flex items-center gap-2">
                    <span class="font-semibold text-sm">${escapeHtml(order.client_name)}</span>
                    <span class="ms-auto text-xs text-ink-3 tnum">#${order.id}</span>
                </span>
                <span class="block text-xs text-ink-2">${escapeHtml(statusLabels[order.status] || order.status)}${
                    order.delivery ? ' · ' + escapeHtml(order.delivery) : ''}</span>
            </a>
        `).join('');

        orders.forEach((order) => {
            if (!order.lat || !order.lng) return;

            L.marker([order.lat, order.lng], { icon: L.divIcon({ className: 'map-pin-order', iconSize: [16, 16] }) })
                .bindPopup(`
                    <strong>Order #${order.id}</strong><br>
                    ${escapeHtml(order.client_name)}<br>
                    ${escapeHtml(statusLabels[order.status] || order.status)}<br>
                    <a href="/shop/orders/${order.id}">Open the order</a>
                `)
                .addTo(pins);
        });

        const bounds = pins.getBounds();
        if (bounds.isValid()) {
            map.fitBounds(bounds.pad(0.25));
        }
    }

    function load() {
        fetch(@json(route('shop.orders.map.data')), { headers: { Accept: 'application/json' } })
            .then((response) => response.json())
            .then(render)
            .catch((error) => {
                console.error(error);
                list.innerHTML = '<p class="px-4 py-6 text-sm text-crit text-center">Could not load your orders. Reload the page to try again.</p>';
            });
    }

    load();

    // Half a minute is enough for a shop watching deliveries go out, and keeps
    // this well inside the endpoint's rate limit.
    window.setInterval(load, 30000);
})();
</script>
@endpush
