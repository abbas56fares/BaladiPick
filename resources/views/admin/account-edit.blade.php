@extends('layouts.app')

@section('title', 'Edit '.$shop->shop_name)

@section('content')
<x-ui.page-header :title="'Edit '.$shop->shop_name"
                  sub="Correct what was typed wrong at registration. Every change is recorded with its old value." />

{{--
<form action="{{ route('admin.accounts.update', $shop) }}" method="POST" class="flex flex-col gap-4">
    @csrf
    @method('PUT')

    <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
        <x-ui.panel title="The shop">
            <div class="flex flex-col gap-4">
                <x-ui.field label="Shop name" name="shop_name" required>
                    <x-ui.input name="shop_name" value="{{ old('shop_name', $shop->shop_name) }}" required />
                </x-ui.field>

                <x-ui.field label="Shop phone" name="phone" required>
                    <x-ui.input name="phone" value="{{ old('phone', $shop->phone) }}" required />
                </x-ui.field>

                <x-ui.field label="Address" name="address" required>
                    <x-ui.textarea name="address" rows="3" required>{{ old('address', $shop->address) }}</x-ui.textarea>
                </x-ui.field>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Latitude" name="latitude" hint="Delivery fees are measured from here.">
                        <x-ui.input name="latitude" value="{{ old('latitude', $shop->latitude) }}" />
                    </x-ui.field>

                    <x-ui.field label="Longitude" name="longitude">
                        <x-ui.input name="longitude" value="{{ old('longitude', $shop->longitude) }}" />
                    </x-ui.field>
                </div>
            </div>
        </x-ui.panel>

        <x-ui.panel title="The owner">
            <div class="flex flex-col gap-4">
                <x-ui.field label="Name" name="owner_name" required>
                    <x-ui.input name="owner_name" value="{{ old('owner_name', $shop->user?->name) }}" required />
                </x-ui.field>

                <x-ui.field label="Email" name="owner_email" required
                            hint="This is what they sign in with — changing it changes their login.">
                    <x-ui.input type="email" name="owner_email" value="{{ old('owner_email', $shop->user?->email) }}" required />
                </x-ui.field>

                <x-ui.field label="Personal phone" name="owner_phone">
                    <x-ui.input name="owner_phone" value="{{ old('owner_phone', $shop->user?->phone) }}" />
                </x-ui.field>
            </div>
        </x-ui.panel>
    </div>

    <div class="flex flex-wrap gap-2">
        <x-ui.button icon="check">Save the changes</x-ui.button>
        <x-ui.button :href="route('admin.accounts.show', $shop)" variant="ghost">Cancel</x-ui.button>
    </div>
</form>
--}}

<x-admin-readonly-note action="Editing account details" route="admin.accounts.update" />
@endsection
