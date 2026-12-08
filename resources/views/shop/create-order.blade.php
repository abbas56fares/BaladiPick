@extends('layouts.app')

@section('title', 'New order')

@section('content')
@php
    $ranges = [
        'bike' => \App\Services\DeliveryCostCalculator::getMaxDistance('bike'),
        'car' => \App\Services\DeliveryCostCalculator::getMaxDistance('car'),
        'pickup' => \App\Services\DeliveryCostCalculator::getMaxDistance('pickup'),
    ];
@endphp

<x-ui.page-header title="New order"
                  :sub="$freeRemaining > 0
                      ? $freeRemaining.' of today\'s '.$freeLimit.' free orders left, then 1 point each. Balance: '.$shop->point_balance.' points.'
                      : 'Today\'s '.$freeLimit.' free orders are used. This one costs 1 point of your '.$shop->point_balance.'.'" />

<form action="{{ route('shop.orders.store') }}" method="POST" class="flex flex-col gap-4">
    @csrf

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:items-start">
        <div class="flex flex-col gap-4">
            <x-ui.panel title="Who is it going to">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Client name" name="client_name" required>
                        <x-ui.input name="client_name" value="{{ old('client_name') }}" required />
                    </x-ui.field>

                    <x-ui.field label="Client phone" name="client_phone" required
                                hint="The driver calls this number on arrival.">
                        <x-ui.input name="client_phone" value="{{ old('client_phone') }}" required />
                    </x-ui.field>
                </div>
            </x-ui.panel>

            <x-ui.panel title="What is being delivered">
                <div class="flex flex-col gap-4">
                    <x-ui.field label="Contents" name="order_contents" required
                                hint="What the driver is carrying, so they know what to collect.">
                        <x-ui.textarea name="order_contents" rows="3" required>{{ old('order_contents') }}</x-ui.textarea>
                    </x-ui.field>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field label="Value of the goods" name="order_price" required
                                    hint="Collected from the client in cash, not in points.">
                            <x-ui.input type="number" name="order_price" step="0.01" min="0"
                                        value="{{ old('order_price') }}" required />
                        </x-ui.field>

                        <x-ui.field label="Vehicle needed" name="vehicle_type" required>
                            <x-ui.select name="vehicle_type" required data-vehicle>
                                <option value="">Choose a vehicle…</option>
                                @foreach ($ranges as $type => $km)
                                    <option value="{{ $type }}" @selected(old('vehicle_type') === $type)>
                                        {{ ucfirst($type) }} — up to {{ $km }} km
                                    </option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                    </div>
                </div>
            </x-ui.panel>

            <x-ui.panel title="What this costs">
                <ul class="text-sm text-ink-2 space-y-2">
                    <li class="flex gap-2"><x-icon name="coins" class="size-4 mt-0.5 shrink-0 text-ink-3" />
                        One order costs <strong class="text-ink">one point</strong> — the same whatever
                        it is worth and however far it goes.</li>
                    <li class="flex gap-2"><x-icon name="store" class="size-4 mt-0.5 shrink-0 text-ink-3" />
                        The first <strong class="text-ink">{{ $freeLimit }} orders each day are free</strong>.
                        Unused ones are not carried over, so tomorrow starts at {{ $freeLimit }} again.</li>
                    <li class="flex gap-2"><x-icon name="pin" class="size-4 mt-0.5 shrink-0 text-ink-3" />
                        The distance to the pin sets the <strong class="text-ink">delivery fee the client
                        pays the driver in cash</strong>. It is not taken from your points.</li>
                    <li class="flex gap-2"><x-icon name="refresh" class="size-4 mt-0.5 shrink-0 text-ink-3" />
                        Cancel before a driver picks it up and the point — or the free order — comes
                        straight back.</li>
                </ul>
            </x-ui.panel>
        </div>

        <x-ui.panel title="Where is it going">
            <x-map-picker id="client-location" lat-name="client_lat" lng-name="client_lng"
                          :lat="old('client_lat')" :lng="old('client_lng')"
                          :shop-lat="$shop->latitude" :shop-lng="$shop->longitude"
                          :ranges="$ranges" vehicle-select="[data-vehicle]"
                          label="Pin the client's address"
                          hint="Tap the map or search for the street. The circle is how far the chosen vehicle may go." />
        </x-ui.panel>
    </div>

    <div class="flex flex-wrap gap-2">
        <x-ui.button icon="plus">Create the order</x-ui.button>
        <x-ui.button :href="route('shop.orders')" variant="ghost">Cancel</x-ui.button>
    </div>
</form>
@endsection
