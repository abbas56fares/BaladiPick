@extends('layouts.app')

@section('title', 'Shop profile')

@section('content')
<x-ui.page-header title="Shop profile"
                  sub="Your shop's location is the start of every delivery, so the fee depends on getting it right." />

@unless ($shop)
    <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-warn bg-warn-bg border-warn-line">
        <x-icon name="info" class="size-4 mt-0.5 shrink-0" />
        <p>Fill this in to finish setting up. You cannot create orders until your shop has a pinned location.</p>
    </div>
@endunless

<form action="{{ route('shop.profile.update') }}" method="POST" class="flex flex-col gap-4">
    @csrf

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:items-start">
        <div class="flex flex-col gap-4">
            <x-ui.panel title="Shop details">
                <div class="flex flex-col gap-4">
                    <x-ui.field label="Shop name" name="shop_name" required
                                hint="This is what drivers and the operator see.">
                        <x-ui.input name="shop_name" value="{{ old('shop_name', $shop->shop_name ?? '') }}" required />
                    </x-ui.field>

                    <x-ui.field label="Phone" name="phone" required hint="Drivers call this when they arrive.">
                        <x-ui.input name="phone" value="{{ old('phone', $shop->phone ?? auth()->user()->phone) }}" required />
                    </x-ui.field>

                    <x-ui.field label="Address" name="address" required>
                        <x-ui.textarea name="address" rows="3" required>{{ old('address', $shop->address ?? '') }}</x-ui.textarea>
                    </x-ui.field>
                </div>
            </x-ui.panel>

            <x-ui.panel title="Your account">
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-xs text-ink-3">Signed in as</dt>
                        <dd class="font-semibold truncate">{{ auth()->user()->email }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-3">Verification</dt>
                        <dd>
                            @if (auth()->user()->verified)
                                <x-ui.chip tone="good">Verified</x-ui.chip>
                            @else
                                <x-ui.chip tone="warn">Waiting on the operator</x-ui.chip>
                            @endif
                        </dd>
                    </div>
                </dl>

                <div class="mt-4">
                    <x-ui.button :href="route('shop.change-password')" variant="ghost" size="sm" icon="key">
                        Change password
                    </x-ui.button>
                </div>
            </x-ui.panel>
        </div>

        <x-ui.panel title="Shop location">
            <x-map-picker id="shop-location"
                          :lat="old('latitude', $shop->latitude ?? null)"
                          :lng="old('longitude', $shop->longitude ?? null)"
                          label="Pin your shop"
                          hint="Every delivery fee is measured from this point, so place it on the actual door." />
        </x-ui.panel>
    </div>

    <div>
        <x-ui.button icon="check">Save the profile</x-ui.button>
    </div>
</form>
@endsection
