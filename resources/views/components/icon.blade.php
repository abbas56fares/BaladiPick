@props(['name', 'class' => 'size-4'])

{{--
    Inline SVG, replacing the Bootstrap Icons webfont — a ~100 KB CDN download
    for the twenty or so glyphs this application actually uses. Stroke icons on
    a 24 grid, inheriting currentColor so they take the colour of their context.
--}}
@php
    $paths = match ($name) {
        'grid' => '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6"/>',
        'store' => '<path d="M3 9.5 5 4h14l2 5.5M4 9.5h16V20H4zM9 20v-5h6v5"/>',
        'truck' => '<path d="M3 7h11v9H3zM14 11h4l3 3v2h-7M6.5 19a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3M17.5 19a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3"/>',
        'bike' => '<path d="M5.5 18a3 3 0 1 0 0-6 3 3 0 0 0 0 6M18.5 18a3 3 0 1 0 0-6 3 3 0 0 0 0 6M8 15h5l3-7h-3M13 8l-2-3M15 6h3"/>',
        'car' => '<path d="M5 15h14M4 15l1.5-5.5A2 2 0 0 1 7.4 8h9.2a2 2 0 0 1 1.9 1.5L20 15v4h-3v-2H7v2H4zM7.5 12h9"/>',
        'users' => '<path d="M15 20v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M8.5 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M17 4.5a3.5 3.5 0 0 1 0 6.9M22 20v-2a4 4 0 0 0-3-3.8"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
        'coins' => '<path d="M9 13.5a6 6 0 1 0 0-12 6 6 0 0 0 0 12M15.5 7.6a6 6 0 1 1-6.2 10.7"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H3"/>',
        'settings' => '<path d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2 2 2 0 1 1-4 0 1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.7 1.7 0 0 0 3 15a2 2 0 1 1 0-4 1.7 1.7 0 0 0 1.4-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.7 1.7 0 0 0 10 3a2 2 0 1 1 4 0 1.7 1.7 0 0 0 2.9 1.4l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1A1.7 1.7 0 0 0 21 11a2 2 0 1 1 0 4 1.7 1.7 0 0 0-1.6 0"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.5-3.2 7.9-8 9-4.8-1.1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'search' => '<path d="M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14M20 20l-4.2-4.2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'check' => '<path d="M4 12.5 9 17.5 20 6.5"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'alert' => '<path d="M12 3.5 2.5 20h19zM12 9.5v5M12 17.5h.01"/>',
        'clock' => '<path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 7.5V12l3.5 2"/>',
        'pin' => '<path d="M12 21s7-5.8 7-11a7 7 0 1 0-14 0c0 5.2 7 11 7 11M12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'chevron-right' => '<path d="M9 5l7 7-7 7"/>',
        'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 16l-4-4 4-4M16 12H6"/>',
        'user' => '<path d="M19 20v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/>',
        'qr' => '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2v2h-2zM14 18h2v2h-2zM18 18h2v2h-2z"/>',
        'key' => '<path d="M14.5 10.5a4 4 0 1 0-3.6 3.98L9 16.4V19h2.6l.9-.9h1.6v-1.6l.9-.9v-1.6h1.5l1.5-1.5"/>',
        'download' => '<path d="M12 4v10M8 11l4 4 4-4M4 19h16"/>',
        'bell' => '<path d="M18 9a6 6 0 1 0-12 0c0 5-2 6-2 6h16s-2-1-2-6M10.5 20a2 2 0 0 0 3 0"/>',
        'pencil' => '<path d="M4 20h4l11-11-4-4L4 16zM14 6l4 4"/>',
        'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12S18 18.5 12 18.5 2.5 12 2.5 12"/><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/>',
        'refresh' => '<path d="M20 11A8 8 0 0 0 6.3 6.3L4 8.5M4 13a8 8 0 0 0 13.7 4.7L20 15.5M4 4v4.5h4.5M20 20v-4.5h-4.5"/>',
        'phone' => '<path d="M16.5 21a16 16 0 0 1-13.5-13.5L4.5 4h4l1.5 4-2 1.5a12 12 0 0 0 4.5 4.5L14 12l4 1.5v4z"/>',
        'map' => '<path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2zM9 4v14M15 6v14"/>',
        'wallet' => '<path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H18v3M3 7.5V18a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7H5.5A2.5 2.5 0 0 1 3 8.5zM17 15h.01"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9.5 8h5M9.5 12h5"/>',
        'flag' => '<path d="M5 21V4h9l-1 3h6l-1.5 5 1.5 5h-9l-1-3H5"/>',
        'info' => '<path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 11v5M12 8h.01"/>',
        'arrow-up' => '<path d="M12 19V5M6 11l6-6 6 6"/>',
        'arrow-down' => '<path d="M12 5v14M6 13l6 6 6-6"/>',
        default => '<path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18"/>',
    };
@endphp

<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 24 24" fill="none"
     stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"
     aria-hidden="true" focusable="false">{!! $paths !!}</svg>
