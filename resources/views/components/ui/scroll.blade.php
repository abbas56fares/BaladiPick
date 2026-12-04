{{-- Wide content scrolls inside its own box so the page body never moves
     sideways. Every table in the application is wrapped in this. --}}
<div {{ $attributes->merge(['class' => 'overflow-x-auto']) }}>
    {{ $slot }}
</div>
