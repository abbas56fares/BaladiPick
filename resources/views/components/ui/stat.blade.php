@props(['label', 'value', 'sub' => null, 'tone' => 'neutral', 'icon' => null])

@php
    $valueTone = match ($tone) {
        'crit' => 'text-crit',
        'warn' => 'text-warn',
        'good' => 'text-good',
        default => 'text-ink',
    };

    $topLine = match ($tone) {
        'crit' => 'border-t-crit',
        'warn' => 'border-t-warn',
        'good' => 'border-t-good',
        default => 'border-t-line',
    };
@endphp

<div data-stat="{{ \Illuminate\Support\Str::slug($label) }}" {{ $attributes->merge([
    'class' => "bg-surface border border-line border-t-2 $topLine rounded-panel p-4 flex flex-col gap-1.5",
]) }}>
    <span class="text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ink-3 flex items-center gap-1.5">
        @if ($icon)<x-icon :name="$icon" class="size-3.5" />@endif
        {{ $label }}
    </span>
    <span data-stat-value class="text-3xl font-extrabold tracking-[-0.03em] leading-none tnum {{ $valueTone }}">{{ $value }}</span>
    @if ($sub)
        <span class="text-xs text-ink-2">{{ $sub }}</span>
    @endif
</div>
