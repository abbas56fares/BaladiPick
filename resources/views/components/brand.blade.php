@props(['class' => ''])

<a href="/" {{ $attributes->merge(['class' => 'flex items-center gap-2.5 text-white font-extrabold tracking-[-0.02em] '.$class]) }}>
    <span class="grid place-items-center size-7 rounded-control bg-saffron text-rail text-xs font-extrabold shrink-0">BP</span>
    <span class="text-base">BaladiPick</span>
</a>
