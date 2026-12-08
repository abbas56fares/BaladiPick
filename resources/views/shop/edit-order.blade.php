@extends('layouts.app')

@section('title', 'Edit order #'.$order->id)

@section('content')
@php
    $ranges = [
        'bike' => \App\Services\DeliveryCostCalculator::getMaxDistance('bike'),
        'car' => \App\Services\DeliveryCostCalculator::getMaxDistance('car'),
        'pickup' => \App\Services\DeliveryCostCalculator::getMaxDistance('pickup'),
    ];
@endphp

<x-ui.page-header :title="'Edit order #'.$order->id"
                  sub="Changing the destination or vehicle changes the fee — only the difference is charged or returned." />

<form action="{{ route('shop.orders.update', $order->id) }}" method="POST" class="flex flex-col gap-4">
    @csrf
    @method('PUT')

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:items-start">
        <div class="flex flex-col gap-4">
            <x-ui.panel title="Who is it going to">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Client name" name="client_name" required>
                        <x-ui.input name="client_name" value="{{ old('client_name', $order->client_name) }}" required />
                    </x-ui.field>

                    <x-ui.field label="Client phone" name="client_phone" required>
                        <x-ui.input name="client_phone" value="{{ old('client_phone', $order->client_phone) }}" required />
                    </x-ui.field>
                </div>
            </x-ui.panel>

            <x-ui.panel title="What is being delivered">
                <div class="flex flex-col gap-4">
                    <x-ui.field label="Contents" name="order_contents" required>
                        <x-ui.textarea name="order_contents" rows="3" required>{{ old('order_contents', $order->order_contents) }}</x-ui.textarea>
                    </x-ui.field>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field label="Value of the goods" name="order_price" required>
                            <x-ui.input type="number" name="order_price" step="0.01" min="0"
                                        value="{{ old('order_price', $order->order_price) }}" required />
                        </x-ui.field>

                        <x-ui.field label="Vehicle needed" name="vehicle_type" required>
                            <x-ui.select name="vehicle_type" required data-vehicle>
                                @foreach ($ranges as $type => $km)
                                    <option value="{{ $type }}" @selected(old('vehicle_type', $order->vehicle_type) === $type)>
                                        {{ ucfirst($type) }} — up to {{ $km }} km
                                    </option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                    </div>
                </div>
            </x-ui.panel>

            <x-ui.panel title="This order">
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-xs text-ink-3">Distance</dt>
                        <dd class="font-bold tnum">{{ $order->distance_km }} km</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-3">Delivery fee</dt>
                        <dd class="font-bold tnum">${{ number_format((float) $order->delivery_cost, 2) }}</dd>
                        <dd class="text-xs text-ink-3">client pays the driver</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-3">Cost to you</dt>
                        <dd class="font-bold tnum">{{ \App\Services\PointsService::perOrder() }} point</dd>
                        <dd class="text-xs text-ink-3">editing does not change it</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-3">Your balance</dt>
                        <dd class="font-bold tnum">{{ $shop->point_balance }}</dd>
                    </div>
                </dl>
            </x-ui.panel>
        </div>

        <x-ui.panel title="Where is it going">
            <x-map-picker id="client-location" lat-name="client_lat" lng-name="client_lng"
                          :lat="old('client_lat', $order->client_lat)" :lng="old('client_lng', $order->client_lng)"
                          :shop-lat="$shop->latitude" :shop-lng="$shop->longitude"
                          :ranges="$ranges" vehicle-select="[data-vehicle]"
                          label="The client's address" />
        </x-ui.panel>
    </div>

    <div class="flex flex-wrap gap-2">
        <x-ui.button icon="check">Save the changes</x-ui.button>
        <x-ui.button :href="route('shop.orders.show', $order->id)" variant="ghost">Cancel</x-ui.button>
    </div>
</form>
@endsection
