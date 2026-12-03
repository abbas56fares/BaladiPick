@props(['label' => null, 'name' => null, 'hint' => null, 'required' => false])

{{--
    A labelled control.

    The required marker sits outside the <label> rather than inside it, so the
    label's text is exactly the field's name. Inside, it would make the
    accessible name "Email *" — awkward read aloud, and awkward to address from
    a test.
--}}
<div {{ $attributes->only('class')->merge(['class' => 'flex flex-col gap-1.5']) }}>
    @if ($label)
        <span class="flex items-baseline gap-1">
            <label @if ($name) for="{{ $name }}" @endif
                   class="text-xs font-semibold text-ink-2">{{ $label }}</label>
            @if ($required)
                <span class="text-xs font-semibold text-crit" aria-hidden="true">*</span>
            @endif
        </span>
    @endif

    {{ $slot }}

    @if ($hint)
        <p class="text-xs text-ink-3">{{ $hint }}</p>
    @endif

    @if ($name)
        @error($name)
            <p class="text-xs text-crit font-medium">{{ $message }}</p>
        @enderror
    @endif
</div>
