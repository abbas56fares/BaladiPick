@props(['name' => null])

<select
    @if ($name) name="{{ $name }}" id="{{ $name }}" @endif
    {{ $attributes->merge([
        'class' => 'w-full min-h-touch bg-surface border border-line rounded-control px-3 py-2.5 text-sm text-ink
                    focus:border-brand focus:outline-none',
    ]) }}
>{{ $slot }}</select>
