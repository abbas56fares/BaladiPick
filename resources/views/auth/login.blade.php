@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
<div class="mx-auto w-full max-w-md flex flex-col gap-4">
    <x-ui.page-header title="Sign in" sub="Shops, drivers and the operator all sign in here." />

    <x-ui.panel>
        <form action="{{ route('login') }}" method="POST" class="flex flex-col gap-4">
            @csrf

            <x-ui.field label="Email" name="email" required>
                <x-ui.input type="email" name="email" value="{{ old('email') }}" required autofocus
                            autocomplete="email" placeholder="you@example.com" />
            </x-ui.field>

            <x-ui.field label="Password" name="password" required>
                <x-ui.input type="password" name="password" required autocomplete="current-password" />
            </x-ui.field>

            <label class="flex items-center gap-2.5 text-sm text-ink-2">
                <input type="checkbox" name="remember" value="1"
                       class="size-4 rounded border-line text-brand focus:ring-brand">
                Keep me signed in on this device
            </label>

            <x-turnstile />

            <x-ui.button>Sign in</x-ui.button>
        </form>
    </x-ui.panel>

    <p class="text-sm text-ink-2 text-center">
        No account yet?
        <a href="{{ route('register') }}" class="font-semibold text-brand">Register a shop or as a driver</a>
    </p>

    <x-ui.panel title="Just looking?">
        <p class="text-sm text-ink-2">Sign in to a read-only demo account instead — nothing in them can be changed.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ([['shop', 'Shop', 'store'], ['delivery', 'Driver', 'truck'], ['admin', 'Operator', 'shield']] as [$role, $label, $icon])
                <form action="{{ route('demo.login', $role) }}" method="POST">
                    @csrf
                    <x-ui.button variant="ghost" size="sm" :icon="$icon">{{ $label }}</x-ui.button>
                </form>
            @endforeach
        </div>
    </x-ui.panel>
</div>
@endsection
