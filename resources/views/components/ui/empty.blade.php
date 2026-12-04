@props(['icon' => 'info', 'title', 'body' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center text-center gap-2 px-4 py-10']) }}>
    <span class="grid place-items-center size-10 rounded-full bg-sunken text-ink-3">
        <x-icon :name="$icon" class="size-5" />
    </span>
    <p class="font-semibold text-sm">{{ $title }}</p>
    @if ($body)<p class="text-sm text-ink-2 max-w-[48ch]">{{ $body }}</p>@endif
    @isset($action)<div class="mt-2">{{ $action }}</div>@endisset
</div>
