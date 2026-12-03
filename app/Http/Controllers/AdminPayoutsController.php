<?php

namespace App\Http\Controllers;

use App\Models\DriverPayout;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Money out.
 *
 * Points come in from shops; delivery fees are owed out to drivers. Nothing
 * tracked the second half, so there was no way to answer "what do I owe
 * Ahmad?" — only "what did the platform theoretically earn".
 *
 * A payout covers a period and the orders delivered inside it. Fees already
 * covered by a payout are excluded from the outstanding figure, so marking one
 * paid twice cannot double-count.
 */
class AdminPayoutsController extends Controller
{
    public function index(Request $request)
    {
        $from = $request->filled('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->startOfMonth();

        $to = $request->filled('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        $drivers = User::where('role', 'delivery')
            ->withCount(['deliveryOrders as delivered_in_period' => fn ($q) => $q
                ->where('status', 'delivered')
                ->whereBetween('delivery_verified_at', [$from, $to])])
            ->withSum(['deliveryOrders as fees_in_period' => fn ($q) => $q
                ->where('status', 'delivered')
                ->whereBetween('delivery_verified_at', [$from, $to])], 'delivery_cost')
            ->orderByDesc('fees_in_period')
            ->get()
            ->map(function (User $driver) use ($from, $to) {
                $driver->already_paid = (float) DriverPayout::where('driver_id', $driver->id)
                    ->whereNotNull('paid_at')
                    ->where('period_start', '>=', $from->toDateString())
                    ->where('period_end', '<=', $to->toDateString())
                    ->sum('amount');

                $driver->outstanding = max(0, round((float) $driver->fees_in_period - $driver->already_paid, 2));

                return $driver;
            });

        return view('admin.payouts', [
            'drivers' => $drivers,
            'from' => $from,
            'to' => $to,
            'recentPayouts' => DriverPayout::with(['driver', 'paidBy'])->latest()->take(20)->get(),
            'totalOutstanding' => round($drivers->sum('outstanding'), 2),
        ]);
    }

    /** Record that a driver has been paid for a period. */
    public function store(Request $request, User $user)
    {
        abort_unless($user->isDelivery(), 404);

        $validated = $request->validate([
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'amount' => 'required|numeric|min:0.01',
            'reference' => 'required|string|max:120',
            'note' => 'nullable|string|max:255',
        ]);

        $from = Carbon::parse($validated['period_start'])->startOfDay();
        $to = Carbon::parse($validated['period_end'])->endOfDay();

        $ordersCount = Order::where('delivery_id', $user->id)
            ->where('status', 'delivered')
            ->whereBetween('delivery_verified_at', [$from, $to])
            ->count();

        $payout = DB::transaction(function () use ($user, $validated, $from, $to, $ordersCount) {
            $payout = DriverPayout::create([
                'driver_id' => $user->id,
                'paid_by' => Auth::id(),
                'period_start' => $from->toDateString(),
                'period_end' => $to->toDateString(),
                'orders_count' => $ordersCount,
                'amount' => $validated['amount'],
                'reference' => $validated['reference'],
                'note' => $validated['note'] ?? null,
                'paid_at' => now(),
            ]);

            AuditLogger::record('payout.record', $payout, [
                'amount' => ['from' => null, 'to' => $validated['amount']],
            ], $validated['reference']);

            return $payout;
        });

        return back()->with('success', sprintf(
            'Recorded $%s paid to %s for %d deliver%s.',
            number_format((float) $payout->amount, 2),
            $user->name,
            $ordersCount,
            $ordersCount === 1 ? 'y' : 'ies'
        ));
    }
}
