@extends('layouts.app')

@section('title', 'Confirm your email')

@section('content')
<div class="mx-auto w-full max-w-md flex flex-col gap-4">
    <x-ui.page-header title="Confirm your email"
                      sub="Step 2 of 3. Nothing is created until this code is confirmed." />

    <x-ui.panel>
        <p class="text-sm text-ink-2">
            We sent a six-digit code to <strong class="text-ink">{{ $pending->maskedEmail() }}</strong>.
            It expires {{ $pending->code_expires_at->diffForHumans() }}.
        </p>

        <form action="{{ route('register.verify') }}" method="POST" class="mt-4 flex flex-col gap-4">
            @csrf

            <x-ui.field label="Your code" name="code" required>
                {{-- `one-time-code` is what lets iOS and Android offer the code
                     from the notification instead of making people switch apps. --}}
                <x-ui.input name="code" required autofocus inputmode="numeric" autocomplete="one-time-code"
                            maxlength="6" pattern="[0-9]{6}" placeholder="000000"
                            class="text-center text-xl font-bold tracking-[0.4em]" />
            </x-ui.field>

            <x-ui.button>Confirm and continue</x-ui.button>
        </form>
    </x-ui.panel>

    <x-ui.panel title="No code?">
        <p class="text-sm text-ink-2">
            Check the spam folder first — it arrives from BaladiPick. If it is not there, ask for a new
            one; the previous code stops working straight away.
        </p>

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <form action="{{ route('register.resend') }}" method="POST">
                @csrf
                <x-ui.button variant="ghost" size="sm">Send a new code</x-ui.button>
            </form>

            <a href="{{ route('register') }}" class="text-sm font-semibold text-brand">Use a different address</a>
        </div>
    </x-ui.panel>
</div>
@endsection
