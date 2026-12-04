@props(['name' => null, 'type' => 'text'])

<input
    type="{{ $type }}"
    @if ($name) name="{{ $name }}" id="{{ $name }}" @endif
    {{ $attributes->merge([
        'class' => 'w-full min-h-touch bg-surface border border-line rounded-control px-3 py-2.5 text-sm text-ink
                    placeholder:text-ink-3 focus:border-brand focus:outline-none tnum',
    ]) }}
>
