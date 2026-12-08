@extends('layouts.app')

@section('title', 'Register')

@section('content')
@php
    // Grouped rather than every zone PHP knows: the list is for people in this
    // region, with a handful of others and UTC as the fallback.
    $timezones = [
        'Middle East' => [
            'Asia/Beirut' => 'Lebanon (UTC+2/+3)',
            'Asia/Amman' => 'Jordan (UTC+2/+3)',
            'Asia/Baghdad' => 'Iraq (UTC+3)',
            'Asia/Dubai' => 'UAE (UTC+4)',
        ],
        'Africa' => [
            'Africa/Cairo' => 'Egypt (UTC+2)',
            'Africa/Lagos' => 'Nigeria (UTC+1)',
            'Africa/Nairobi' => 'Kenya (UTC+3)',
        ],
        'Europe' => [
            'Europe/London' => 'United Kingdom',
            'Europe/Paris' => 'France',
            'Europe/Berlin' => 'Germany',
            'Europe/Istanbul' => 'Turkey',
        ],
        'Americas' => [
            'America/New_York' => 'USA — East',
            'America/Chicago' => 'USA — Central',
            'America/Los_Angeles' => 'USA — West',
            'America/Toronto' => 'Canada',
        ],
        'Elsewhere' => [
            'Asia/Kolkata' => 'India',
            'Australia/Sydney' => 'Australia — Sydney',
            'UTC' => 'UTC',
        ],
    ];
@endphp

<div class="mx-auto w-full max-w-2xl flex flex-col gap-4">
    <x-ui.page-header title="Register"
                      sub="Step 1 of 3. We email you a code to confirm the address, then ask for your ID." />

    <form action="{{ route('register') }}" method="POST" class="flex flex-col gap-4">
        @csrf

        <x-ui.panel title="About you">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field label="Your name" name="name" required class="sm:col-span-2">
                    <x-ui.input name="name" value="{{ old('name') }}" required autofocus autocomplete="name" />
                </x-ui.field>

                <x-ui.field label="Email" name="email" required>
                    <x-ui.input type="email" name="email" value="{{ old('email') }}" required autocomplete="email" />
                </x-ui.field>

                <x-ui.field label="Phone" name="phone" required hint="Include the country code.">
                    <x-ui.input name="phone" value="{{ old('phone') }}" required autocomplete="tel"
                                placeholder="+961 1 234567" />
                </x-ui.field>

                <x-ui.field label="Your timezone" name="timezone" required
                            hint="Order and cooldown times are shown in this zone." class="sm:col-span-2">
                    <x-ui.select name="timezone" required>
                        <option value="">Choose a timezone…</option>
                        @foreach ($timezones as $group => $zones)
                            <optgroup label="{{ $group }}">
                                @foreach ($zones as $value => $label)
                                    <option value="{{ $value }}" @selected(old('timezone') === $value)>{{ $label }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            </div>
        </x-ui.panel>

        <x-ui.panel title="What you are registering as">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field label="Account type" name="role" required>
                    <x-ui.select name="role" required data-role-select>
                        <option value="">Choose one…</option>
                        <option value="shop" @selected(old('role') === 'shop')>A shop sending deliveries</option>
                        <option value="delivery" @selected(old('role') === 'delivery')>A driver making deliveries</option>
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Your vehicle" name="vehicle_type" data-vehicle-field
                            hint="Sets which orders you are offered, and how they are priced."
                            class="{{ old('role') === 'delivery' ? '' : 'hidden' }}">
                    <x-ui.select name="vehicle_type">
                        <option value="">Choose a vehicle…</option>
                        <option value="bike" @selected(old('vehicle_type') === 'bike')>Bike — up to 10 km</option>
                        <option value="car" @selected(old('vehicle_type') === 'car')>Car — up to 90 km</option>
                        <option value="pickup" @selected(old('vehicle_type') === 'pickup')>Pickup — up to 90 km</option>
                    </x-ui.select>
                </x-ui.field>
            </div>
        </x-ui.panel>

        <x-ui.panel title="Password">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field label="Password" name="password" required hint="At least 8 characters.">
                    <x-ui.input type="password" name="password" required autocomplete="new-password" />
                </x-ui.field>

                <x-ui.field label="Repeat the password" name="password_confirmation" required>
                    <x-ui.input type="password" name="password_confirmation" required autocomplete="new-password" />
                </x-ui.field>
            </div>
        </x-ui.panel>

        <x-ui.panel title="Before we send the code">
            <div class="flex flex-col gap-4">
                <x-ui.field name="terms">
                    <label class="flex items-start gap-2.5 text-sm text-ink-2">
                        <input type="checkbox" name="terms" value="1" required @checked(old('terms'))
                               class="mt-0.5 size-4 shrink-0 rounded border-line text-brand focus:ring-brand">
                        <span>
                            I agree to the
                            <a href="{{ route('terms') }}" target="_blank" rel="noopener"
                               class="font-semibold text-brand">terms of service</a>
                            and the
                            <a href="{{ route('privacy') }}" target="_blank" rel="noopener"
                               class="font-semibold text-brand">privacy policy</a>.
                        </span>
                    </label>
                </x-ui.field>

                <x-turnstile />

                <p class="text-xs text-ink-3">
                    Nothing is saved as an account yet. We hold these details only until the code is
                    confirmed, and delete them if it never is.
                </p>
            </div>
        </x-ui.panel>

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button>Email me a code</x-ui.button>
            <p class="text-sm text-ink-2">
                Already registered? <a href="{{ route('login') }}" class="font-semibold text-brand">Sign in</a>
            </p>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    // The vehicle field only applies to drivers, so it is shown when that is
    // what someone picked rather than sitting there confusing shop owners.
    (function () {
        const role = document.querySelector('[data-role-select]');
        const vehicle = document.querySelector('[data-vehicle-field]');

        if (!role || !vehicle) return;

        role.addEventListener('change', () => {
            vehicle.classList.toggle('hidden', role.value !== 'delivery');
        });
    })();
</script>
@endpush
