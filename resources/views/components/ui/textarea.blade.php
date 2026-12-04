@props(['name' => null, 'rows' => 3])

<textarea
    @if ($name) name="{{ $name }}" id="{{ $name }}" @endif
    rows="{{ $rows }}"
    {{ $attributes->merge([
        'class' => 'w-full bg-surface border border-line rounded-control px-3 py-2.5 text-sm text-ink
                    placeholder:text-ink-3 focus:border-brand focus:outline-none',
    ]) }}
>{{ $slot }}</textarea>
