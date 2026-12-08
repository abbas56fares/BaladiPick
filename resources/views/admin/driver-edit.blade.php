@extends('layouts.app')

@section('title', 'Edit '.$driver->name)

@section('content')
<x-ui.page-header :title="'Edit '.$driver->name"
                  sub="Every change is recorded with its old value." />

{{--
<form action="{{ route('admin.drivers.update', $driver) }}" method="POST" class="flex flex-col gap-4 max-w-2xl">
    @csrf
    @method('PUT')

    <x-ui.panel title="Driver details">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field label="Name" name="name" required class="sm:col-span-2">
                <x-ui.input name="name" value="{{ old('name', $driver->name) }}" required />
            </x-ui.field>

            <x-ui.field label="Email" name="email" required hint="This is what they sign in with.">
                <x-ui.input type="email" name="email" value="{{ old('email', $driver->email) }}" required />
            </x-ui.field>

            <x-ui.field label="Phone" name="phone" required>
                <x-ui.input name="phone" value="{{ old('phone', $driver->phone) }}" required />
            </x-ui.field>

            <x-ui.field label="Vehicle" name="vehicle_type" required
                        hint="Changes which orders they are offered.">
                <x-ui.select name="vehicle_type" required>
                    @foreach (['bike', 'car', 'pickup'] as $type)
                        <option value="{{ $type }}" @selected(old('vehicle_type', $driver->vehicle_type) === $type)>
                            {{ ucfirst($type) }}
                        </option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field label="Licence number" name="license_number">
                <x-ui.input name="license_number" value="{{ old('license_number', $driver->license_number) }}" />
            </x-ui.field>
        </div>
    </x-ui.panel>

    <div class="flex flex-wrap gap-2">
        <x-ui.button icon="check">Save the changes</x-ui.button>
        <x-ui.button :href="route('admin.drivers.show', $driver)" variant="ghost">Cancel</x-ui.button>
    </div>
</form>
--}}

<x-admin-readonly-note action="Editing driver details" route="admin.drivers.update" />
@endsection
