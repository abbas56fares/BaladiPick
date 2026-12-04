<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>BaladiPick report</title>
    <style>
        /*
         * DomPDF renders this, and it understands neither Tailwind's build
         * output nor a webfont — so this one view keeps its own plain CSS and a
         * system serif/sans stack. The palette still matches direction B.
         */
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; color: #14241b; font-size: 10px; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 2px; letter-spacing: -0.5px; }
        .meta { color: #4e6356; font-size: 10px; margin-bottom: 14px; }
        .bar { background: #10261c; color: #fff; padding: 10px 12px; margin-bottom: 14px; }
        .bar strong { color: #f2c14e; }
        .stats { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .stats td { border: 1px solid #dce3db; padding: 7px 9px; width: 25%; vertical-align: top; }
        .stats .label { color: #7f9387; font-size: 8px; text-transform: uppercase; letter-spacing: 0.6px; display: block; }
        .stats .value { font-size: 15px; font-weight: bold; }
        table.orders { width: 100%; border-collapse: collapse; }
        table.orders th { background: #f4f5f1; border-bottom: 1.5px solid #0f5132; text-align: left;
                          padding: 6px 7px; font-size: 8px; text-transform: uppercase; letter-spacing: 0.6px; color: #4e6356; }
        table.orders td { border-bottom: 1px solid #dce3db; padding: 6px 7px; }
        .num { text-align: right; }
        .footer { margin-top: 16px; color: #7f9387; font-size: 8px; }
    </style>
</head>
<body>
    <div class="bar">
        <h1>BaladiPick <strong>·</strong> order report</h1>
    </div>

    <p class="meta">
        {{ $from->format('j F Y') }} – {{ $to->format('j F Y') }}
        · generated {{ now()->format('j F Y, H:i') }}
    </p>

    <table class="stats">
        <tr>
            <td><span class="label">Points sold</span><span class="value">{{ number_format($pointsSold) }}</span></td>
            <td><span class="label">Points used</span><span class="value">{{ number_format($pointsConsumed) }}</span></td>
            <td><span class="label">Orders</span><span class="value">{{ number_format($counts['orders_in_period']) }}</span></td>
            <td><span class="label">Delivered</span><span class="value">{{ number_format($counts['delivered_in_period']) }}</span></td>
        </tr>
    </table>

    @if ($orders->isEmpty())
        <p>No orders were created in this period.</p>
    @else
        <table class="orders">
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Shop</th>
                    <th>Client</th>
                    <th>Driver</th>
                    <th>Vehicle</th>
                    <th class="num">Km</th>
                    <th class="num">Fee</th>
                    <th>Status</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td>#{{ $order->id }}</td>
                        <td>{{ $order->shop?->shop_name }}</td>
                        <td>{{ $order->client_name }}</td>
                        <td>{{ $order->delivery?->name ?? '—' }}</td>
                        <td>{{ ucfirst($order->vehicle_type) }}</td>
                        <td class="num">{{ $order->distance_km }}</td>
                        <td class="num">${{ number_format((float) $order->delivery_cost, 2) }}</td>
                        <td>{{ ucfirst(str_replace('_', ' ', $order->status)) }}</td>
                        <td>{{ $order->created_at->format('j M Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="footer">
        Points sold is money received. Delivery fees are what is owed out to drivers, before any payout.
    </p>
</body>
</html>
