@props([
    'id' => 'map-picker',
    'latName' => 'latitude',
    'lngName' => 'longitude',
    'lat' => null,
    'lng' => null,
    'label' => 'Pin the location',
    'hint' => 'Tap the map, or search for a place.',
    'shopLat' => null,
    'shopLng' => null,
    'ranges' => null,
    'vehicleSelect' => null,
])

{{--
    Pick a point on a map, with a place search.

    Shared by the shop profile and both order forms, which each had their own
    near-identical copy of this Leaflet setup. The range circle is drawn from
    the real `*_max_distance` settings passed in from PHP rather than numbers
    hardcoded in the script.
--}}
<div class="flex flex-col gap-2.5" data-picker="{{ $id }}">
    <div>
        <p class="text-xs font-semibold text-ink-2">{{ $label }}</p>
        <p class="text-xs text-ink-3">{{ $hint }}</p>
    </div>

    <div class="flex gap-2">
        <x-ui.input id="{{ $id }}-search" placeholder="Search a place — “Hamra, Beirut”"
                    class="flex-1" autocomplete="off" />
        <x-ui.button type="button" variant="ghost" icon="search" id="{{ $id }}-search-btn">
            <span class="sr-only sm:not-sr-only">Search</span>
        </x-ui.button>
    </div>

    <div id="{{ $id }}-results" hidden
         class="border border-line rounded-control divide-y divide-line overflow-hidden bg-surface"></div>

    <div id="{{ $id }}-map" class="h-[300px] sm:h-[360px] rounded-control border border-line z-0"></div>

    <div class="flex flex-wrap items-center gap-3">
        <p class="text-xs text-ink-3">
            Selected:
            <span id="{{ $id }}-readout" class="font-semibold text-ink-2 tnum">
                {{ $lat && $lng ? number_format((float) $lat, 5).', '.number_format((float) $lng, 5) : 'nothing yet' }}
            </span>
        </p>

        @if ($ranges)
            <p id="{{ $id }}-range-label" class="text-xs text-ink-3"></p>
            <button type="button" id="{{ $id }}-range-btn"
                    class="ms-auto text-xs font-semibold text-brand hover:text-rail">Hide the range circle</button>
        @endif
    </div>

    <input type="hidden" name="{{ $latName }}" id="{{ $id }}-lat" value="{{ $lat }}">
    <input type="hidden" name="{{ $lngName }}" id="{{ $id }}-lng" value="{{ $lng }}">
</div>

@once
    @push('styles')
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
              integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    @endpush
    @push('scripts')
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
                integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    @endpush
@endonce

@push('scripts')
<script>
(function () {
    const id = @json($id);
    const start = {
        lat: @json($lat ? (float) $lat : null),
        lng: @json($lng ? (float) $lng : null),
    };
    const reference = {
        lat: @json($shopLat ? (float) $shopLat : null),
        lng: @json($shopLng ? (float) $shopLng : null),
    };
    const ranges = @json($ranges);
    const vehicleSelector = @json($vehicleSelect);

    // Beirut, as the fallback view when there is nothing to centre on.
    const fallback = { lat: 33.8938, lng: 35.5018 };
    const centre = {
        lat: start.lat ?? reference.lat ?? fallback.lat,
        lng: start.lng ?? reference.lng ?? fallback.lng,
    };

    const map = L.map(id + '-map').setView([centre.lat, centre.lng], start.lat || reference.lat ? 13 : 9);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: 'Map data © OpenStreetMap contributors',
    }).addTo(map);

    const rangeLabel = document.getElementById(id + '-range-label');
    const latField = document.getElementById(id + '-lat');
    const lngField = document.getElementById(id + '-lng');
    const readout = document.getElementById(id + '-readout');

    const pinIcon = L.divIcon({ className: 'map-pin-order', iconSize: [16, 16] });
    const shopIcon = L.divIcon({ className: 'map-pin-shop', iconSize: [22, 22] });

    let marker = null;
    let circle = null;
    let circleVisible = true;

    if (reference.lat && reference.lng) {
        L.marker([reference.lat, reference.lng], { icon: shopIcon })
            .bindPopup('<strong>Your shop</strong>')
            .addTo(map);
    }

    function drawRange() {
        if (!ranges || !reference.lat || !reference.lng) return;

        if (circle) {
            map.removeLayer(circle);
            circle = null;
        }

        if (!circleVisible) return;

        const vehicle = vehicleSelector ? document.querySelector(vehicleSelector)?.value : null;
        const km = ranges[vehicle] ?? Math.max(...Object.values(ranges));

        circle = L.circle([reference.lat, reference.lng], {
            radius: km * 1000,
            color: '#0F5132',
            fillColor: '#0F5132',
            fillOpacity: 0.07,
            weight: 1.5,
            dashArray: '4 4',
            // Not interactive, and no popup: the circle covers the whole area
            // someone needs to tap to place the pin, and an interactive shape
            // swallows that tap instead of letting it reach the map.
            interactive: false,
        }).addTo(map);

        if (rangeLabel) {
            rangeLabel.textContent = (vehicle ? vehicle.charAt(0).toUpperCase() + vehicle.slice(1) : 'Longest')
                + ' range: ' + km + ' km from the shop';
        }
    }

    function setPoint(lat, lng, recentre = true) {
        if (marker) {
            marker.setLatLng([lat, lng]);
        } else {
            marker = L.marker([lat, lng], { icon: pinIcon }).addTo(map);
        }

        latField.value = lat.toFixed(8);
        lngField.value = lng.toFixed(8);
        readout.textContent = lat.toFixed(5) + ', ' + lng.toFixed(5);

        if (recentre) {
            map.setView([lat, lng], Math.max(map.getZoom(), 13));
        }
    }

    if (start.lat && start.lng) {
        setPoint(start.lat, start.lng, false);
    }

    map.on('click', (event) => setPoint(event.latlng.lat, event.latlng.lng, false));

    // --- place search, through Nominatim ---
    const searchField = document.getElementById(id + '-search');
    const searchButton = document.getElementById(id + '-search-btn');
    const results = document.getElementById(id + '-results');

    function renderResults(items) {
        results.innerHTML = '';

        if (!items.length) {
            results.innerHTML = '<p class="px-3 py-2.5 text-sm text-ink-2">Nothing found for that.</p>';
            results.hidden = false;
            return;
        }

        items.forEach((item) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'block w-full text-start px-3 py-2.5 text-sm hover:bg-sunken';
            button.innerHTML = '<span class="font-semibold">' + (item.name || item.display_name) +
                '</span><br><span class="text-xs text-ink-3">' + item.display_name + '</span>';
            button.addEventListener('click', () => {
                setPoint(parseFloat(item.lat), parseFloat(item.lon));
                results.hidden = true;
                searchField.value = '';
            });
            results.append(button);
        });

        results.hidden = false;
    }

    function search() {
        const query = searchField.value.trim();

        if (!query) {
            results.hidden = true;
            return;
        }

        results.innerHTML = '<p class="px-3 py-2.5 text-sm text-ink-2">Searching…</p>';
        results.hidden = false;

        fetch('https://nominatim.openstreetmap.org/search?format=json&limit=5&q=' + encodeURIComponent(query))
            .then((response) => response.json())
            .then(renderResults)
            .catch(() => {
                results.innerHTML = '<p class="px-3 py-2.5 text-sm text-crit">The search service did not respond. Tap the map instead.</p>';
            });
    }

    searchButton.addEventListener('click', search);
    searchField.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            search();
        }
    });

    if (ranges) {
        drawRange();

        const rangeButton = document.getElementById(id + '-range-btn');
        rangeButton?.addEventListener('click', () => {
            circleVisible = !circleVisible;
            rangeButton.textContent = circleVisible ? 'Hide the range circle' : 'Show the range circle';

            if (!circleVisible && rangeLabel) {
                rangeLabel.textContent = '';
            }

            drawRange();
        });

        if (vehicleSelector) {
            document.querySelector(vehicleSelector)?.addEventListener('change', drawRange);
        }
    }
})();
</script>
@endpush
