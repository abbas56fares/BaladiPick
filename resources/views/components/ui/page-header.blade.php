@props(['title', 'sub' => null])

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-end gap-3']) }}>
    <div class="min-w-0">
        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-[-0.03em] leading-tight">{{ $title }}</h1>
        @if ($sub)<p class="mt-1 text-sm text-ink-2">{{ $sub }}</p>@endif
    </div>

    @isset($actions)
        <div class="sm:ms-auto flex flex-wrap items-center gap-2 w-full sm:w-auto">{{ $actions }}</div>
    @endisset
</div>
