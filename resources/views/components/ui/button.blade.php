@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'icon' => null])

{{-- Hover and focus are an instant colour change. No transition, no scale, no
     shadow — motion is reserved for the drawer and live state. --}}
@php
    $base = 'inline-flex items-center justify-center gap-2 font-semibold rounded-control border select-none';

    $sizes = [
        'sm' => 'text-xs px-3 py-2 min-h-9',
        'md' => 'text-sm px-4 py-2.5 min-h-touch',
    ];

    $variants = [
        'primary' => 'bg-brand text-brand-ink border-brand hover:bg-rail-active focus-visible:bg-rail-active',
        'ghost' => 'bg-surface text-ink border-line hover:bg-sunken',
        'quiet' => 'bg-transparent text-ink-2 border-transparent hover:text-ink hover:bg-sunken',
        'danger' => 'bg-crit text-white border-crit hover:bg-ink',
        'saffron' => 'bg-saffron text-rail border-saffron hover:bg-ink hover:text-saffron',
    ];

    $classes = implode(' ', [$base, $sizes[$size] ?? $sizes['md'], $variants[$variant] ?? $variants['primary']]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-icon :name="$icon" class="size-4 shrink-0" />@endif
        {{ $slot }}
    </a>
@else
    <button {{ $attributes->merge(['class' => $classes, 'type' => 'submit']) }}>
        @if ($icon)<x-icon :name="$icon" class="size-4 shrink-0" />@endif
        {{ $slot }}
    </button>
@endif
