@props(['order', 'showPoints' => false, 'charged' => null, 'wasFree' => null])

{{-- The numbers on an order, laid out the same way everywhere they appear. --}}
<dl class="grid grid-cols-2 sm:grid-cols-3 gap-4 text-sm">
    <div>
        <dt class="text-xs text-ink-3">Client</dt>
        <dd class="font-semibold">{{ $order->client_name }}</dd>
        <dd><a href="tel:{{ $order->client_phone }}" class="text-xs font-semibold text-brand">{{ $order->client_phone }}</a></dd>
    </div>

    <div>
        <dt class="text-xs text-ink-3">Vehicle</dt>
        <dd class="font-semibold capitalize">{{ $order->vehicle_type }}</dd>
    </div>

    <div>
        <dt class="text-xs text-ink-3">Distance</dt>
        <dd class="font-semibold tnum">{{ $order->distance_km }} km</dd>
    </div>

    <div>
        <dt class="text-xs text-ink-3">Delivery fee</dt>
        <dd class="font-semibold tnum">${{ number_format((float) $order->delivery_cost, 2) }}</dd>
        {{-- Stated everywhere the fee appears: it is cash between the client and
             the driver, and never passes through the platform or the points. --}}
        <dd class="text-xs text-ink-3">client pays the driver in cash</dd>
    </div>

    <div>
        <dt class="text-xs text-ink-3">Value of the goods</dt>
        <dd class="font-semibold tnum">${{ number_format((float) $order->order_price, 2) }}</dd>
        <dd class="text-xs text-ink-3">cash on delivery</dd>
    </div>

    @if ($showPoints)
        @php
            // One point per order. `wasFree` is passed by the screens that have
            // already looked it up; the rest ask, since it is one indexed row.
            $free = $wasFree ?? app(\App\Services\FreePointAllowance::class)->wasFree($order);
        @endphp

        <div>
            <dt class="text-xs text-ink-3">Cost to you</dt>
            @if ($free)
                <dd class="font-semibold">Free order</dd>
                <dd class="text-xs text-ink-3">from that day's allowance</dd>
            @else
                <dd class="font-semibold tnum">{{ $charged ?? \App\Services\PointsService::perOrder() }} point</dd>
            @endif
        </div>
    @endif

    @if ($order->order_contents)
        <div class="col-span-2 sm:col-span-3">
            <dt class="text-xs text-ink-3">Contents</dt>
            <dd class="mt-1 text-sm whitespace-pre-wrap bg-ground border border-line rounded-control px-3 py-2">{{ $order->order_contents }}</dd>
        </div>
    @endif
</dl>
