@props(['title' => null, 'count' => null, 'flush' => false])

{{-- A bordered surface. Hairline border rather than a shadow: lighter, and it
     holds its edge against the limestone ground. --}}
<section {{ $attributes->merge(['class' => 'bg-surface border border-line rounded-panel overflow-hidden']) }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-center gap-3 px-4 py-3.5 sm:px-5 bg-ground border-b border-line">
            @if ($title)
                <h2 class="text-sm font-bold tracking-tight">{{ $title }}</h2>
            @endif

            @if (! is_null($count))
                <span class="text-xs text-ink-3 tnum">{{ $count }}</span>
            @endif

            @isset($actions)
                <div class="ms-auto flex items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    <div class="{{ $flush ? '' : 'p-4 sm:p-5' }}">
        {{ $slot }}
    </div>
</section>
