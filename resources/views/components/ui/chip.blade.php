@props(['tone' => 'neutral'])

@php
    $tones = [
        'good' => 'text-good bg-good-bg border-good-line',
        'warn' => 'text-warn bg-warn-bg border-warn-line',
        'crit' => 'text-crit bg-crit-bg border-crit-line',
        'neutral' => 'text-ink-2 bg-sunken border-line',
        'brand' => 'text-brand bg-brand-soft border-good-line',
    ];
@endphp

<span {{ $attributes->merge([
    'class' => 'inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full border whitespace-nowrap '
        .($tones[$tone] ?? $tones['neutral']),
]) }}>{{ $slot }}</span>
