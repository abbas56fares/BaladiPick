@props(['order'])

{{--
    The whole handover on one list: created, accepted, pickup confirmed, code
    verified — who did it and when. This is what answers "the shop says the
    order never arrived", and it is the same component on the shop, driver and
    operator screens so all three see the same account of events.
--}}
@php
    $steps = [
        [
            'label' => 'Order created',
            'done' => true,
            'at' => $order->created_at,
            'detail' => $order->shop?->shop_name,
        ],
        [
            'label' => 'Driver accepted',
            'done' => $order->delivery_id !== null,
            'at' => $order->logs->firstWhere('status', 'pending')?->created_at,
            'detail' => $order->delivery?->name ?? 'Waiting for a driver',
        ],
        [
            'label' => 'Shop confirmed the pickup',
            'done' => (bool) $order->qr_verified,
            'at' => $order->qr_verified_at,
            'detail' => $order->qr_verified ? 'QR code scanned by the shop' : 'The shop scans the driver’s code',
        ],
        [
            'label' => 'Client’s code verified',
            'done' => (bool) $order->delivery_verified,
            'at' => $order->delivery_verified_at,
            'detail' => $order->delivery_verified ? 'Delivered' : 'The driver enters the client’s six-digit code',
        ],
    ];

    $cancelled = $order->status === 'cancelled';
@endphp

<ol class="flex flex-col">
    @foreach ($steps as $index => $step)
        <li class="flex gap-3">
            <div class="flex flex-col items-center shrink-0">
                <span class="grid place-items-center size-7 rounded-full border-2 text-[11px] font-bold tnum
                             {{ $step['done']
                                 ? 'bg-brand border-brand text-brand-ink'
                                 : 'bg-surface border-line text-ink-3' }}">
                    @if ($step['done'])
                        <x-icon name="check" class="size-3.5" />
                    @else
                        {{ $index + 1 }}
                    @endif
                </span>

                @unless ($loop->last)
                    <span class="w-0.5 flex-1 min-h-6 {{ $step['done'] ? 'bg-brand/40' : 'bg-line' }}"></span>
                @endunless
            </div>

            <div class="pb-5 min-w-0">
                <p class="text-sm font-semibold {{ $step['done'] ? '' : 'text-ink-3' }}">{{ $step['label'] }}</p>
                <p class="text-xs text-ink-2">{{ $step['detail'] }}</p>
                @if ($step['at'])
                    <p class="text-xs text-ink-3 tnum">{{ $step['at']->format('j M Y, H:i') }}</p>
                @endif
            </div>
        </li>
    @endforeach

    @if ($cancelled)
        <li class="flex gap-3">
            <span class="grid place-items-center size-7 rounded-full border-2 bg-crit-bg border-crit-line text-crit shrink-0">
                <x-icon name="x" class="size-3.5" />
            </span>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-crit">Cancelled</p>
                @php $cancellation = $order->logs->firstWhere('status', 'cancelled'); @endphp
                @if ($cancellation)
                    <p class="text-xs text-ink-2">{{ $cancellation->note }}</p>
                    <p class="text-xs text-ink-3 tnum">{{ $cancellation->created_at->format('j M Y, H:i') }}</p>
                @endif
            </div>
        </li>
    @endif
</ol>
