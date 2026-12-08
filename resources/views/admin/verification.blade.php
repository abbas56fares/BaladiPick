@extends('layouts.app')

@section('title', 'Verification queue')

@section('content')
<x-ui.page-header title="Verification queue"
                  :sub="$pending->isEmpty() ? 'Nothing waiting.' : $pending->count().' accounts waiting, oldest first'" />

@if ($pending->isEmpty())
    <x-ui.panel>
        <x-ui.empty icon="shield" title="Nothing to approve"
                    body="Every shop and driver on the platform has been through this queue." />
    </x-ui.panel>
@else
    <div class="flex flex-col gap-3">
        @foreach ($pending as $account)
            <x-ui.panel>
                <div class="flex flex-wrap items-start gap-4">
                    <span class="grid place-items-center size-11 rounded-control bg-sunken text-ink-2 text-sm font-bold shrink-0">
                        {{ $account->initials() }}
                    </span>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-bold tracking-tight">
                                {{ $account->shop?->shop_name ?? $account->name }}
                            </h2>
                            <x-ui.chip tone="neutral">{{ $account->role === 'shop' ? 'Shop' : 'Driver' }}</x-ui.chip>
                            @if ($account->vehicle_type)
                                <x-ui.chip tone="neutral" class="capitalize">{{ $account->vehicle_type }}</x-ui.chip>
                            @endif
                            <x-ui.chip :tone="$account->id_document_path ? 'warn' : 'crit'">
                                {{ $account->id_document_path ? 'Document uploaded' : 'No document' }}
                            </x-ui.chip>
                        </div>

                        <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            <div><dt class="text-xs text-ink-3">Contact</dt><dd>{{ $account->name }}</dd></div>
                            <div><dt class="text-xs text-ink-3">Email</dt><dd class="truncate">{{ $account->email }}</dd></div>
                            <div><dt class="text-xs text-ink-3">Phone</dt><dd class="tnum">{{ $account->phone ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-ink-3">Waiting since</dt>
                                <dd class="tnum">{{ $account->created_at->format('j M Y') }}
                                    <span class="text-ink-3">({{ $account->created_at->diffForHumans() }})</span></dd></div>
                        </dl>

                        @if ($account->role === 'shop' && ! $account->shop)
                            <p class="mt-2 text-sm text-warn">
                                This shop has not filled in its profile yet, so there is no address or location to check.
                            </p>
                        @elseif ($account->role === 'shop' && ! $account->shop->hasLocation())
                            <p class="mt-2 text-sm text-warn">
                                No location is pinned, so delivery fees cannot be calculated. Verifying is fine, but
                                they still cannot create orders until they pin it.
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto">
                        @if ($account->id_document_path)
                            <x-ui.button :href="route('documents.show', $account)" variant="ghost" size="sm"
                                         icon="eye" target="_blank">Document</x-ui.button>
                        @endif

                        <x-ui.button :href="$account->role === 'shop' && $account->shop
                                        ? route('admin.accounts.show', $account->shop)
                                        : route('admin.drivers.show', $account)"
                                     variant="ghost" size="sm">Open the account</x-ui.button>

                        @if ($account->role === 'shop' && $account->shop)
                            {{--
                            <form action="{{ route('admin.accounts.verify', $account->shop) }}" method="POST">
                                @csrf
                                <x-ui.button size="sm" icon="check">Verify</x-ui.button>
                            </form>
                            --}}
                        @elseif ($account->role === 'delivery')
                            {{--
                            <form action="{{ route('admin.drivers.verify', $account) }}" method="POST">
                                @csrf
                                <x-ui.button size="sm" icon="check">Verify</x-ui.button>
                            </form>
                            --}}
                        @endif
                    </div>
                </div>
            </x-ui.panel>
        @endforeach
    </div>
@endif
@endsection
