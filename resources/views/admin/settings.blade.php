@extends('layouts.app')

@section('title', 'Settings')

@section('content')
@php
    $descriptions = [
        'bike_base_fee' => 'Fixed part of a bike delivery fee (USD)',
        'bike_rate_per_km' => 'Added per kilometre, bike (USD)',
        'bike_min_charge' => 'A bike delivery never costs less than this (USD)',
        'bike_max_distance' => 'Furthest a bike order may be, in km',
        'car_base_fee' => 'Fixed part of a car delivery fee (USD)',
        'car_rate_per_km' => 'Added per kilometre, car (USD)',
        'car_min_charge' => 'A car delivery never costs less than this (USD)',
        'car_max_distance' => 'Furthest a car order may be, in km',
        'pickup_base_fee' => 'Fixed part of a pickup delivery fee (USD)',
        'pickup_rate_per_km' => 'Added per kilometre, pickup (USD)',
        'pickup_min_charge' => 'A pickup delivery never costs less than this (USD)',
        'pickup_max_distance' => 'Furthest a pickup order may be, in km',
        'fuel_adjustment' => 'Multiplies every fee — 1.00 leaves prices as they are',
        'point_price_usd' => 'What one point costs a shop (USD)',
        'low_balance_threshold' => 'A balance at or below this is flagged on the overview',
        'stuck_available_minutes' => 'Minutes waiting for a driver before an order is flagged',
        'stuck_in_transit_minutes' => 'Minutes in transit before an order is flagged',
        'otp_lifetime_hours' => 'How long a delivery code stays valid after pickup',
        'max_cancellations_before_lockout' => 'Cancellations before a driver needs releasing by hand',
    ];
@endphp

<x-ui.page-header title="Settings"
                  sub="Pricing is money: every change is recorded with its old and new value." />

<div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-ink-2 bg-surface border-line">
    <x-icon name="info" class="size-4 mt-0.5 shrink-0 text-ink-3" />
    <p>
        A fee is <span class="font-semibold">(base + distance × per-km) × fuel adjustment</span>, never less than the
        minimum charge. The points an order costs is that fee rounded up to the next whole point.
    </p>
</div>

{{--
<form action="{{ route('admin.settings.update') }}" method="POST" class="flex flex-col gap-4">
    @csrf
    @method('PUT')

    @foreach ($groups as $group => $keys)
        <x-ui.panel :title="$group">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($keys as $key)
                    <x-ui.field :label="ucfirst(str_replace('_', ' ', $key))" :name="$key"
                                :hint="$descriptions[$key] ?? null">
                        <x-ui.input type="number" :name="$key" step="0.01"
                                    value="{{ old($key, $settings[$key]->value ?? '') }}" required />
                    </x-ui.field>
                @endforeach
            </div>
        </x-ui.panel>
    @endforeach

    <div>
        <x-ui.button icon="check">Save the settings</x-ui.button>
    </div>
</form>
--}}

<x-admin-readonly-note action="Changing prices and thresholds" route="admin.settings.update" />

<x-ui.panel title="Recent changes" :count="$history->count()" flush>
    @if ($history->isEmpty())
        <x-ui.empty icon="list" title="Nothing has been changed yet"
                    body="Once a setting is edited, what changed and who changed it is recorded here." />
    @else
        <ul class="divide-y divide-line">
            @foreach ($history as $entry)
                <li class="px-4 py-3">
                    <p class="text-xs text-ink-3 tnum">
                        {{ $entry->created_at->format('j M Y, H:i') }} · {{ $entry->user?->name ?? 'unknown' }}
                    </p>
                    <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        @foreach ($entry->changes ?? [] as $key => $change)
                            <li class="tnum">
                                <span class="text-ink-2">{{ str_replace('_', ' ', $key) }}:</span>
                                <span class="text-ink-3 line-through">{{ $change['from'] ?? '—' }}</span>
                                <span class="font-semibold">{{ $change['to'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.panel>
@endsection
