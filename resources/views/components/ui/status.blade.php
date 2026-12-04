@props(['status'])

{{-- One place decides what an order status looks like, so the five states read
     the same on every screen. --}}
@php
    [$tone, $label] = match ($status) {
        'available' => ['warn', 'Waiting for a driver'],
        'pending' => ['brand', 'Driver assigned'],
        'in_transit' => ['brand', 'In transit'],
        'delivered' => ['good', 'Delivered'],
        'cancelled' => ['crit', 'Cancelled'],
        default => ['neutral', ucfirst(str_replace('_', ' ', (string) $status))],
    };
@endphp

<x-ui.chip :tone="$tone" {{ $attributes }}>{{ $label }}</x-ui.chip>
