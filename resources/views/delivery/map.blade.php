@extends('layouts.app')

@section('title', 'Available orders')

@section('content')
@php $user = auth()->user(); @endphp

<x-ui.page-header title="Available orders"
                  :sub="'Only '.($user->vehicle_type ?? 'your vehicle').' orders within its range are shown.'">
    <x-slot:actions>
        <x-ui.button :href="route('delivery.accepted.orders.map')" variant="ghost" icon="pin">My route</x-ui.button>
        <x-ui.button :href="route('delivery.orders.my')" variant="ghost" icon="list">History</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if ($user->isOnCooldown())
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
        <x-icon name="clock" class="size-4 mt-0.5 shrink-0" />
        <p>You are on cooldown until {{ $user->cooldown_all_until->format('H:i') }} and cannot accept orders yet.</p>
    </div>
@endif

<div class="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:items-start">
    <x-ui.panel flush>
        <div id="jobs-map" class="h-[55vh] min-h-[320px] lg:h-[560px] z-0"></div>
        <div class="flex flex-wrap items-center gap-3 px-4 py-2.5 border-t border-line">
            <p id="map-summary" class="text-xs text-ink-3">Loading the map…</p>
            <button type="button" id="reset-view" hidden
                    class="ms-auto text-xs font-semibold text-brand hover:text-rail">Show every shop</button>
        </div>
    </x-ui.panel>

    <div class="flex flex-col gap-4">
        <x-ui.panel title="Open to you" flush>
            <div id="available-list" class="divide-y divide-line">
                <p class="px-4 py-6 text-sm text-ink-2 text-center">Loading…</p>
            </div>
        </x-ui.panel>

        <x-ui.panel title="Already yours" flush>
            <div id="accepted-list" class="divide-y divide-line">
                <p class="px-4 py-6 text-sm text-ink-2 text-center">Loading…</p>
            </div>
        </x-ui.panel>
    </div>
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
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const map = L.map('jobs-map').setView([33.8938, 35.5018], 9);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: 'Map data © OpenStreetMap contributors',
    }).addTo(map);

    // featureGroup, not layerGroup: only a featureGroup can report the
    // bounds the map is fitted to.
    const pins = L.featureGroup().addTo(map);
    const summary = document.getElementById('map-summary');
    const resetButton = document.getElementById('reset-view');
    const availableList = document.getElementById('available-list');
    const acceptedList = document.getElementById('accepted-list');

    const shopIcon = L.divIcon({ className: 'map-pin-shop', iconSize: [22, 22] });
    const orderIcon = L.divIcon({ className: 'map-pin-order', iconSize: [16, 16] });
    const selfIcon = L.divIcon({ className: 'map-pin-self', iconSize: [20, 20] });

    let data = null;
    let selfMarker = null;
    let shopFilter = null;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (c) =>
            ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function money(value) {
        return '$' + Number(value || 0).toFixed(2);
    }

    // The driver's own position is asked for once, not watched, and the map
    // works perfectly well without it.
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            selfMarker = L.marker([coords.latitude, coords.longitude], { icon: selfIcon })
                .bindPopup('<strong>You are here</strong>')
                .addTo(map);
        }, () => {}, { timeout: 8000 });
    }

    function acceptForm(id, label) {
        return `
            <form method="POST" action="/delivery/orders/${id}/accept" class="contents">
                <input type="hidden" name="_token" value="${token}">
                <button class="inline-flex items-center justify-center min-h-9 px-3 text-xs font-semibold
                               rounded-control border bg-brand text-white border-brand hover:bg-rail-active">
                    ${label}
                </button>
            </form>`;
    }

    function renderAvailable(input) {
        // Tolerate either an array or a keyed object: a JSON shape change
        // should not blank the screen.
        const orders = Array.isArray(input) ? input : Object.values(input ?? {});

        if (!orders.length) {
            availableList.innerHTML = '<p class="px-4 py-6 text-sm text-ink-2 text-center">Nothing available for your vehicle right now.</p>';
            return;
        }

        availableList.innerHTML = orders.map((order) => `
            <div class="px-4 py-3 flex flex-wrap items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold truncate">${escapeHtml(order.shop ? order.shop.shop_name : 'Unknown shop')}</p>
                    <p class="text-xs text-ink-3 truncate">
                        #${order.id} · ${escapeHtml(order.client_name)} · ${order.distance_km ?? '?'} km
                    </p>
                </div>
                <p class="text-sm font-bold tnum">${money(order.delivery_cost)}</p>
                ${acceptForm(order.id, 'Accept')}
            </div>
        `).join('');
    }

    function renderAccepted(input) {
        const orders = Array.isArray(input) ? input : Object.values(input ?? {});

        if (!orders.length) {
            acceptedList.innerHTML = '<p class="px-4 py-6 text-sm text-ink-2 text-center">You have not accepted anything yet.</p>';
            return;
        }

        const labels = { pending: 'Collect from the shop', in_transit: 'Out for delivery' };

        acceptedList.innerHTML = orders.map((order) => `
            <a href="/delivery/orders/${order.id}" class="block px-4 py-3 hover:bg-sunken">
                <span class="flex items-center gap-2">
                    <span class="text-sm font-semibold truncate">${escapeHtml(order.shop ? order.shop.shop_name : '')}</span>
                    <span class="ms-auto text-sm font-bold tnum shrink-0">${money(order.delivery_cost)}</span>
                </span>
                <span class="block text-xs text-ink-3 truncate">
                    #${order.id} · ${escapeHtml(labels[order.status] || order.status)} · ${escapeHtml(order.client_name)}
                </span>
            </a>
        `).join('');
    }

    function renderMap() {
        pins.clearLayers();

        if (!data) return;

        const shops = Array.isArray(data.shops) ? data.shops : Object.values(data.shops ?? {});
        const allOrders = Array.isArray(data.orders) ? data.orders : Object.values(data.orders ?? {});
        const orders = allOrders.filter((order) => !shopFilter || order.shop_id === shopFilter);

        shops.forEach((shop) => {
            if (!shop.latitude || !shop.longitude) return;

            L.marker([shop.latitude, shop.longitude], { icon: shopIcon })
                .bindPopup(`
                    <strong>${escapeHtml(shop.shop_name)}</strong><br>
                    ${escapeHtml(shop.shop_phone || '')}<br>
                    ${shop.available_orders_count} order(s) waiting<br>
                    <button type="button" data-shop="${shop.shop_id}">Show only this shop</button>
                `)
                .addTo(pins);
        });

        orders.forEach((order) => {
            if (!order.client_lat || !order.client_lng) return;

            L.marker([order.client_lat, order.client_lng], { icon: orderIcon })
                .bindPopup(`
                    <strong>Order #${order.id}</strong><br>
                    ${escapeHtml(order.client_name)}<br>
                    ${order.distance_km ?? '?'} km · ${money(order.delivery_cost)}<br>
                    <form method="POST" action="/delivery/orders/${order.id}/accept">
                        <input type="hidden" name="_token" value="${token}">
                        <button>Accept this order</button>
                    </form>
                `)
                .addTo(pins);
        });

        const bounds = pins.getBounds();
        if (bounds.isValid()) {
            map.fitBounds(bounds.pad(0.25));
        }

        const totalWaiting = shops.reduce((sum, shop) => sum + (shop.available_orders_count || 0), 0);

        summary.textContent = shopFilter
            ? orders.length + ' order(s) from the shop you picked. Every shop is still pinned.'
            : shops.length + ' shop(s) with ' + totalWaiting + ' order(s) waiting.';

        resetButton.hidden = !shopFilter;
    }

    // Popups are injected by Leaflet outside our markup, so the filter button
    // inside one is handled by delegation.
    map.getContainer().addEventListener('click', (event) => {
        const shopId = event.target.closest('[data-shop]')?.dataset.shop;

        if (shopId) {
            shopFilter = Number(shopId);
            const forShop = (Array.isArray(data.orders) ? data.orders : Object.values(data.orders ?? {}))
                .filter((order) => order.shop_id === shopFilter);
            renderAvailable(forShop);
            renderMap();
        }
    });

    resetButton.addEventListener('click', () => {
        shopFilter = null;
        renderAvailable(data?.orders ?? []);
        renderMap();
    });

    function loadAvailable() {
        return fetch(@json(route('delivery.orders.available')), { headers: { Accept: 'application/json' } })
            .then((response) => response.json())
            .then((payload) => {
                data = payload;

                if (payload.message) {
                    summary.textContent = payload.message;
                }

                const list = Array.isArray(payload.orders) ? payload.orders : Object.values(payload.orders ?? {});

                renderAvailable(shopFilter
                    ? list.filter((order) => order.shop_id === shopFilter)
                    : list);
                renderMap();
            })
            .catch((error) => {
                console.error(error);
                summary.textContent = 'Could not load the map. Reload the page to try again.';
                availableList.innerHTML = '<p class="px-4 py-6 text-sm text-crit text-center">Could not load available orders.</p>';
            });
    }

    function loadAccepted() {
        return fetch(@json(route('delivery.orders.accepted')), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((response) => response.json())
            .then((payload) => renderAccepted(payload.orders))
            .catch((error) => {
                console.error(error);
                acceptedList.innerHTML = '<p class="px-4 py-6 text-sm text-crit text-center">Could not load your orders.</p>';
            });
    }

    loadAvailable();
    loadAccepted();

    // Fifteen seconds: fresh enough to catch a new job, and a tenth of what the
    // endpoint's rate limit allows. The previous version polled every five.
    window.setInterval(() => {
        loadAvailable();
        loadAccepted();
    }, 15000);
})();
</script>
@endpush
