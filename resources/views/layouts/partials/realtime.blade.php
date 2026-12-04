{{--
    Order state changes arrive over Pusher. The key comes from config rather than
    env() so a config-cached deploy does not silently ship an empty key, and the
    whole block is skipped when no key is configured — which is the normal local
    case.
--}}
@php $pusherKey = config('broadcasting.connections.pusher.key'); @endphp

@auth
    @if ($pusherKey)
        <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
        <script>
            (function () {
                const pusher = new Pusher(@json($pusherKey), {
                    cluster: @json(config('broadcasting.connections.pusher.options.cluster', 'mt')),
                    forceTLS: true,
                });

                const channel = pusher.subscribe('orders');

                // Refreshing under someone's cursor loses what they were typing,
                // so a reload waits for the page to be idle and is skipped
                // entirely while a dialog is open or a field has focus.
                let interacting = false;
                ['pointerdown', 'keydown'].forEach((event) =>
                    document.addEventListener(event, () => { interacting = true; }));
                ['pointerup', 'keyup'].forEach((event) =>
                    document.addEventListener(event, () => { interacting = false; }));

                function safeToReload() {
                    const focused = document.activeElement;
                    const typing = focused && ['INPUT', 'TEXTAREA', 'SELECT'].includes(focused.tagName);

                    return !interacting && !typing && !document.querySelector('dialog[open]');
                }

                ['order.accepted', 'order.cancelled', 'order.verified'].forEach((event) => {
                    channel.bind(event, (data) => {
                        // Never reload the detail page of the order that changed:
                        // whoever is on it is mid-handover.
                        if (window.location.pathname.endsWith('/orders/' + data.id)) {
                            return;
                        }

                        if (safeToReload()) {
                            window.setTimeout(() => window.location.reload(), 400);
                        }
                    });
                });

                window.baladipick = { pusher, channel, safeToReload };
            })();
        </script>
    @endif
@endauth
