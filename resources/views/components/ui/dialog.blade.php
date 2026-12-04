@props(['id', 'title', 'trigger' => null, 'triggerVariant' => 'ghost', 'triggerIcon' => null, 'triggerSize' => 'sm'])

{{-- A native <dialog>. Opening it is user-triggered, which is the only kind of
     motion allowed here, and it needs no library. --}}
@if ($trigger)
    <x-ui.button :variant="$triggerVariant" :size="$triggerSize" :icon="$triggerIcon"
                 type="button" onclick="document.getElementById('{{ $id }}').showModal()">
        {{ $trigger }}
    </x-ui.button>
@endif

<dialog id="{{ $id }}" class="w-[min(32rem,calc(100vw-2rem))] bg-surface rounded-panel border border-line p-0
                              backdrop:bg-rail/50 text-ink">
    <form method="dialog" class="flex items-center gap-3 px-5 py-4 border-b border-line bg-ground">
        <h2 class="text-sm font-bold tracking-tight">{{ $title }}</h2>
        <button class="ms-auto grid place-items-center size-8 rounded-control text-ink-2 hover:bg-sunken"
                aria-label="Close">
            <x-icon name="x" class="size-4" />
        </button>
    </form>

    <div class="p-5">{{ $slot }}</div>
</dialog>
