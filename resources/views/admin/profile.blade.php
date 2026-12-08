@extends('layouts.app')

@section('title', 'My profile')

@section('content')
<x-ui.page-header title="My profile" sub="The operator account. There is only one." />

{{--
<form action="{{ route('admin.profile.update') }}" method="POST" class="flex flex-col gap-4 max-w-2xl">
    @csrf

    <x-ui.panel title="Details">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field label="Name" name="name" required class="sm:col-span-2">
                <x-ui.input name="name" value="{{ old('name', $admin->name) }}" required />
            </x-ui.field>

            <x-ui.field label="Email" name="email" required hint="This is what you sign in with.">
                <x-ui.input type="email" name="email" value="{{ old('email', $admin->email) }}" required />
            </x-ui.field>

            <x-ui.field label="Phone" name="phone">
                <x-ui.input name="phone" value="{{ old('phone', $admin->phone) }}" />
            </x-ui.field>

            <x-ui.field label="Timezone" name="timezone" required
                        hint="Every time on every screen is shown in this zone." class="sm:col-span-2">
                <x-ui.select name="timezone" required>
                    @foreach (['Asia/Beirut', 'Asia/Amman', 'Asia/Dubai', 'Europe/London', 'Europe/Paris', 'UTC'] as $zone)
                        <option value="{{ $zone }}" @selected(old('timezone', $admin->timezone) === $zone)>{{ $zone }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
        </div>
    </x-ui.panel>

    <x-ui.panel title="Password">
        <p class="text-sm text-ink-2">
            This password also confirms every top-up, correction, payout and account closure, so it is worth keeping
            long. Leave both fields empty to keep the one you have.
        </p>

        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-ui.field label="New password" name="password" hint="At least 8 characters.">
                <x-ui.input type="password" name="password" autocomplete="new-password" />
            </x-ui.field>

            <x-ui.field label="Repeat it" name="password_confirmation">
                <x-ui.input type="password" name="password_confirmation" autocomplete="new-password" />
            </x-ui.field>
        </div>
    </x-ui.panel>

    <div>
        <x-ui.button icon="check">Save</x-ui.button>
    </div>
</form>
--}}

<x-admin-readonly-note action="Editing the operator profile" route="admin.profile.update" />
@endsection
