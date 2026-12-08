@props(['action' => 'This action', 'route' => null])

{{--
    Stands where an operator form used to be.

    The write routes in the admin block of `routes/web.php` are commented out on
    the public deployment, which means the forms that posted to them had to be
    commented out too — `route()` throws the moment a name stops existing. An
    empty gap would read as a broken screen, so this says what is missing and
    why, and names the route to uncomment.

    This is the one thing added rather than commented. Remove it when the routes
    come back.
--}}
<div class="flex items-start gap-2.5 px-4 py-3 rounded-panel border text-sm text-ink-2 bg-ground border-line">
    <x-icon name="shield" class="size-4 mt-0.5 shrink-0 text-ink-3" />
    <div>
        <p><span class="font-semibold text-ink">{{ $action }} is disabled here.</span>
            This deployment publishes the admin area read-only, so the routes that change accounts,
            balances and prices are commented out rather than merely guarded.</p>
        @if ($route)
            <p class="mt-1 text-xs text-ink-3">
                To restore it, uncomment <code class="font-semibold">{{ $route }}</code> in
                <code>routes/web.php</code> and the form in this view.
            </p>
        @endif
    </div>
</div>
