<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#10261C">
    <title>@yield('title', 'BaladiPick') — BaladiPick</title>

    {{-- Archivo is the one webfont, and it is the typeface the design is built
         on rather than decoration. A real fallback stack covers the load. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;500;600;800&display=swap">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="min-h-dvh">
<div class="min-h-dvh flex flex-col lg:flex-row">

    {{-- Mobile bar. The drawer button is the only navigation control here;
         nothing expands downward from this header. --}}
    <header class="lg:hidden sticky top-0 z-20 flex items-center gap-3 px-4 h-14 bg-rail border-b border-rail-active">
        <x-brand />

        @auth
            <button type="button" data-drawer-open aria-label="Open navigation"
                    class="ms-auto grid place-items-center size-11 -me-2 rounded-control text-rail-ink">
                <x-icon name="menu" class="size-5" />
            </button>
        @else
            <a href="{{ route('login') }}" class="ms-auto text-sm font-semibold text-saffron">Sign in</a>
        @endauth
    </header>

    {{-- Desktop rail --}}
    @auth
        {{-- The wrapper carries the colour so the column stays cedar for the
             whole page; the rail itself sticks to the top of the viewport. --}}
        <div class="hidden lg:block w-[216px] shrink-0 bg-rail border-e border-rail-active">
            <aside class="sticky top-0 h-dvh flex flex-col gap-6 p-4 overflow-y-auto">
            <x-brand class="px-1 py-1" />

            @include('layouts.partials.nav-items')

            <div class="mt-auto pt-4 border-t border-rail-active/70 flex flex-col gap-2">
                <a href="{{ auth()->user()->isAdmin() ? route('admin.profile') : (auth()->user()->isShop() ? route('shop.profile') : route('delivery.settings')) }}"
                   class="flex items-center gap-2.5 px-2 py-1.5 rounded-control text-rail-ink/85 hover:bg-rail-active hover:text-white">
                    <span class="grid place-items-center size-8 rounded-full bg-rail-active text-white text-[11px] font-bold shrink-0">
                        {{ auth()->user()->initials() }}
                    </span>
                    <span class="min-w-0">
                        <span class="block text-xs font-semibold truncate">{{ auth()->user()->name }}</span>
                        <span class="block text-[11px] text-rail-ink/55 capitalize">
                            {{ auth()->user()->isDemo() ? 'demo · read only' : auth()->user()->role }}
                        </span>
                    </span>
                </a>

                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button class="flex items-center gap-2.5 w-full min-h-touch px-3 rounded-control
                                   text-sm font-medium text-rail-ink/70 hover:bg-rail-active hover:text-white">
                        <x-icon name="logout" class="size-4" />
                        Sign out
                    </button>
                </form>
                </div>
            </aside>
        </div>
    @endauth

    <main class="flex-1 min-w-0 flex flex-col gap-4 p-4 sm:gap-5 sm:p-6 lg:p-7">
        @auth
            @if (auth()->user()->isDemo())
                <div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm
                            text-warn bg-warn-bg border-warn-line">
                    <x-icon name="info" class="size-4 mt-0.5 shrink-0" />
                    <p>You are signed in to a demo account. Everything is visible; nothing can be changed.</p>
                </div>
            @endif
        @endauth

        @if (session('success'))
            <div data-dismissable class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm
                        text-good bg-good-bg border-good-line">
                <x-icon name="check" class="size-4 mt-0.5 shrink-0" />
                <p class="flex-1">{{ session('success') }}</p>
                <button data-dismiss type="button" aria-label="Dismiss" class="shrink-0 text-good/70 hover:text-good">
                    <x-icon name="x" class="size-4" />
                </button>
            </div>
        @endif

        @if (session('error'))
            <div data-dismissable class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm
                        text-crit bg-crit-bg border-crit-line">
                <x-icon name="alert" class="size-4 mt-0.5 shrink-0" />
                <p class="flex-1">{{ session('error') }}</p>
                <button data-dismiss type="button" aria-label="Dismiss" class="shrink-0 text-crit/70 hover:text-crit">
                    <x-icon name="x" class="size-4" />
                </button>
            </div>
        @endif

        @if ($errors->any() && ! $errors->has('__none'))
            <div class="px-4 py-3 rounded-panel border text-sm text-crit bg-crit-bg border-crit-line">
                <p class="font-semibold">{{ $errors->count() === 1 ? 'There is a problem with what was entered:' : 'There are '.$errors->count().' problems with what was entered:' }}</p>
                <ul class="mt-1.5 list-disc ps-5 space-y-1">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')

        {{-- The agreement people accepted when they registered, reachable from
             every screen rather than only from the registration form. --}}
        <footer class="mt-2 pt-4 border-t border-line flex flex-wrap items-center gap-x-4 gap-y-1
                       text-xs text-ink-3">
            <span>BaladiPick</span>
            <a href="{{ route('terms') }}" class="font-semibold hover:text-ink">Terms of service</a>
            <a href="{{ route('privacy') }}" class="font-semibold hover:text-ink">Privacy policy</a>
        </footer>
    </main>
</div>

{{-- Mobile drawer: slides in over the content with a scrim. --}}
@auth
    <div data-drawer-scrim class="drawer-scrim lg:hidden fixed inset-0 z-30 bg-rail/60"></div>

    <aside data-drawer aria-hidden="true"
           class="drawer lg:hidden fixed inset-y-0 start-0 z-40 w-[270px] max-w-[85vw] flex flex-col gap-6 p-4
                  bg-rail overflow-y-auto">
        <div class="flex items-center gap-3">
            <x-brand />
            <button type="button" data-drawer-close aria-label="Close navigation"
                    class="ms-auto grid place-items-center size-11 -me-2 rounded-control text-rail-ink">
                <x-icon name="x" class="size-5" />
            </button>
        </div>

        @include('layouts.partials.nav-items')

        <div class="mt-auto pt-4 border-t border-rail-active/70">
            <p class="px-1 pb-2 text-xs text-rail-ink/60">
                {{ auth()->user()->name }} · {{ auth()->user()->isDemo() ? 'demo' : auth()->user()->role }}
            </p>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button class="flex items-center gap-2.5 w-full min-h-touch px-3 rounded-control
                               text-sm font-medium text-rail-ink/80 hover:bg-rail-active hover:text-white">
                    <x-icon name="logout" class="size-4" />
                    Sign out
                </button>
            </form>
        </div>
    </aside>
@endauth

@include('layouts.partials.realtime')
@stack('scripts')
</body>
</html>
