@extends('layouts.app')

@section('title', 'Change password')

@section('content')
<div class="mx-auto w-full max-w-md flex flex-col gap-4">
    <x-ui.page-header title="Change password" />

    <x-ui.panel>
        <form action="{{ route('delivery.update-password') }}" method="POST" class="flex flex-col gap-4">
            @csrf

            <x-ui.field label="Current password" name="current_password" required>
                <x-ui.input type="password" name="current_password" required autocomplete="current-password" />
            </x-ui.field>

            <x-ui.field label="New password" name="new_password" required hint="At least 8 characters.">
                <x-ui.input type="password" name="new_password" required autocomplete="new-password" />
            </x-ui.field>

            <x-ui.field label="Repeat the new password" name="new_password_confirmation" required>
                <x-ui.input type="password" name="new_password_confirmation" required autocomplete="new-password" />
            </x-ui.field>

            <div class="flex gap-2">
                <x-ui.button icon="key">Change it</x-ui.button>
                <x-ui.button :href="route('delivery.settings')" variant="ghost">Back</x-ui.button>
            </div>
        </form>
    </x-ui.panel>
</div>
@endsection
