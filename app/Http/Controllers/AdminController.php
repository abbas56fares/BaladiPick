<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderLog;
use App\Models\PointTransaction;
use App\Models\Shop;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FreePointAllowance;
use App\Services\OperationsSnapshot;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function __construct(
        private readonly PointsService $points,
        private readonly FreePointAllowance $allowance,
    ) {}

    /**
     * The overview.
     *
     * Rebuilt around what needs a decision. The old version led with all-time
     * counts and a "total revenue" figure that was the sum of delivery fees on
     * delivered orders — a number nobody had ever been paid. Money in is now
     * points actually sold.
     */
    public function dashboard(Request $request)
    {
        $snapshot = $this->snapshotFor($request);

        return view('admin.dashboard', [
            'snapshot' => $snapshot,
            'pointsSold' => $snapshot->pointsSold(),
            'pointsSoldPrevious' => $snapshot->pointsSoldPreviousPeriod(),
            'pointsConsumed' => $snapshot->pointsConsumed(),
            'pointsOutstanding' => $snapshot->pointsOutstanding(),
            'lowBalanceShops' => $snapshot->lowBalanceShops(),
            'lowBalanceThreshold' => $snapshot->lowBalanceThreshold(),
            'verificationQueue' => $snapshot->verificationQueue(),
            'stuckOrders' => $snapshot->stuckOrders(),
            'driversOnCooldown' => $snapshot->driversOnCooldown(),
            'counts' => $snapshot->counts(),
            'unpaidDriverFees' => $snapshot->unpaidDriverFees(),
        ]);
    }

    /**
     * Order search.
     *
     * Orders are no longer a top-level browse: a list of everything that ever
     * happened is a log, not something to act on. What is kept is the ability to
     * find one order when a shop asks about it.
     */
    public function orders(Request $request)
    {
        $query = Order::with(['shop', 'delivery']);

        if ($search = trim((string) $request->input('search'))) {
            // A bare number is almost always someone pasting an order number.
            if (ctype_digit($search)) {
                $query->where('id', $search);
            } else {
                $query->where(function ($q) use ($search) {
                    $q->where('client_name', 'like', "%{$search}%")
                        ->orWhere('client_phone', 'like', "%{$search}%")
                        ->orWhereHas('shop', fn ($s) => $s->where('shop_name', 'like', "%{$search}%"))
                        ->orWhereHas('delivery', fn ($d) => $d->where('name', 'like', "%{$search}%"));
                });
            }
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($vehicle = $request->input('vehicle')) {
            $query->where('vehicle_type', $vehicle);
        }

        $hasFilters = $request->hasAny(['search', 'status', 'vehicle'])
            && $request->anyFilled(['search', 'status', 'vehicle']);

        /*
         * With nothing searched for, this returns nothing on purpose. A list of
         * every order that ever existed is a log, not something to act on — the
         * empty state says what to type instead. Anything that genuinely needs
         * watching is on the overview.
         */
        return view('admin.orders', [
            'orders' => $query
                ->when(! $hasFilters, fn ($q) => $q->whereRaw('0 = 1'))
                ->latest()
                ->paginate(20)
                ->withQueryString(),
            'hasFilters' => $hasFilters,
        ]);
    }

    /**
     * One order, with the whole handover on the same screen: who accepted it,
     * when the shop confirmed pickup, when the code was verified, and what it
     * cost in points. This is what answers "the shop says #412 never arrived".
     */
    public function showOrder($id)
    {
        $order = Order::with(['shop.user', 'delivery', 'logs.changedBy', 'pointTransactions'])->findOrFail($id);

        return view('admin.order-details', [
            'order' => $order,
            'refundable' => $this->points->refundableFor($order),
        ]);
    }

    /**
     * Cancel an order and decide its points.
     *
     * An order that was never picked up is refunded automatically. One already
     * in transit is not: the driver has done the work, so the refund is the
     * operator's call and is recorded either way.
     */
    public function cancelOrder(Request $request, $id)
    {
        $order = Order::with('shop')->findOrFail($id);

        if (in_array($order->status, ['delivered', 'cancelled'], true)) {
            return back()->with('error', 'This order is already '.$order->status.'.');
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'refund' => 'nullable|boolean',
        ]);

        $wasPickedUp = $order->status === 'in_transit';
        $refundable = $this->points->refundableFor($order);
        $shouldRefund = $wasPickedUp
            ? $request->boolean('refund')
            : true;

        // A free order has no point to return; what goes back is the use, to
        // the day it was taken from. The operator's refund decision applies the
        // same way to both.
        $wasFreeOrder = $this->allowance->wasFree($order);

        DB::beginTransaction();

        try {
            $previousStatus = $order->status;
            $order->update(['status' => 'cancelled']);

            $refunded = 0;
            $freeUseReturned = false;

            if ($shouldRefund && $wasFreeOrder) {
                $freeUseReturned = $this->allowance->release($order);
            }

            if ($shouldRefund && $refundable > 0) {
                $this->points->refund(
                    $order->shop,
                    $refundable,
                    $order,
                    Auth::user(),
                    'Order #'.$order->id.' cancelled by operator: '.$validated['reason']
                );
                $refunded = $refundable;
            }

            OrderLog::create([
                'order_id' => $order->id,
                'changed_by' => Auth::id(),
                'status' => 'cancelled',
                'note' => 'Cancelled by operator: '.$validated['reason'],
            ]);

            AuditLogger::record('order.cancel', $order, [
                'status' => ['from' => $previousStatus, 'to' => 'cancelled'],
                'points_refunded' => ['from' => 0, 'to' => $refunded],
                'free_order_returned' => ['from' => false, 'to' => $freeUseReturned],
            ], $validated['reason']);

            DB::commit();

            return back()->with('success', match (true) {
                $freeUseReturned => sprintf('Order cancelled and the free order returned to %s.', $order->shop->shop_name),
                $refunded > 0 => sprintf('Order cancelled and %d point%s returned to %s.', $refunded, $refunded === 1 ? '' : 's', $order->shop->shop_name),
                default => 'Order cancelled. Nothing was returned.',
            });
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()->with('error', 'The order could not be cancelled. Nothing was changed.');
        }
    }

    /**
     * Reports over a chosen period, with the points columns the old version
     * could not have had.
     */
    public function reports(Request $request)
    {
        $snapshot = $this->snapshotFor($request);
        [$from, $to] = [$snapshot->from(), $snapshot->to()];

        $ordersByStatus = Order::select('status', DB::raw('count(*) as count'))
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('status')
            ->pluck('count', 'status');

        $ordersByVehicle = Order::select('vehicle_type', DB::raw('count(*) as count'))
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('vehicle_type')
            ->pluck('count', 'vehicle_type');

        $topShops = Shop::withCount(['orders' => fn ($q) => $q->where('status', 'delivered')->whereBetween('created_at', [$from, $to])])
            ->withSum(['pointTransactions as points_bought' => fn ($q) => $q->where('reason', PointTransaction::REASON_TOP_UP)->whereBetween('created_at', [$from, $to])], 'points')
            ->orderByDesc('orders_count')
            ->take(10)
            ->get();

        $topDrivers = User::where('role', 'delivery')
            ->withCount(['deliveryOrders' => fn ($q) => $q->where('status', 'delivered')->whereBetween('created_at', [$from, $to])])
            ->withSum(['deliveryOrders as fees_earned' => fn ($q) => $q->where('status', 'delivered')->whereBetween('created_at', [$from, $to])], 'delivery_cost')
            ->orderByDesc('delivery_orders_count')
            ->take(10)
            ->get();

        return view('admin.reports', [
            'snapshot' => $snapshot,
            'pointsSold' => $snapshot->pointsSold(),
            'pointsConsumed' => $snapshot->pointsConsumed(),
            'pointsOutstanding' => $snapshot->pointsOutstanding(),
            'counts' => $snapshot->counts(),
            'ordersByStatus' => $ordersByStatus,
            'ordersByVehicle' => $ordersByVehicle,
            'topShops' => $topShops,
            'topDrivers' => $topDrivers,
            'unpaidDriverFees' => $snapshot->unpaidDriverFees(),
        ]);
    }

    /**
     * Export the period's orders as CSV.
     */
    public function exportReport(Request $request)
    {
        $snapshot = $this->snapshotFor($request);

        $orders = Order::with(['shop', 'delivery', 'pointTransactions'])
            ->whereBetween('created_at', [$snapshot->from(), $snapshot->to()])
            ->orderBy('id')
            ->get();

        $filename = 'baladipick-orders-'.$snapshot->from()->format('Y-m-d').'-to-'.$snapshot->to()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($orders) {
            $file = fopen('php://output', 'w');

            fputcsv($file, [
                'Order', 'Shop', 'Client', 'Client phone', 'Driver', 'Vehicle',
                'Distance km', 'Delivery fee', 'Points charged', 'Order value',
                'Status', 'Created', 'Delivered',
            ]);

            foreach ($orders as $order) {
                $charged = abs((int) $order->pointTransactions->sum('points'));

                fputcsv($file, [
                    $order->id,
                    $order->shop?->shop_name,
                    $order->client_name,
                    $order->client_phone,
                    $order->delivery?->name ?? '',
                    $order->vehicle_type,
                    $order->distance_km,
                    $order->delivery_cost,
                    $charged,
                    $order->order_price,
                    $order->status,
                    $order->created_at->format('Y-m-d H:i'),
                    $order->delivery_verified_at?->format('Y-m-d H:i') ?? '',
                ]);
            }

            fclose($file);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Export the period as PDF.
     */
    public function exportReportPdf(Request $request)
    {
        $snapshot = $this->snapshotFor($request);

        $orders = Order::with(['shop', 'delivery'])
            ->whereBetween('created_at', [$snapshot->from(), $snapshot->to()])
            ->orderBy('id')
            ->get();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.reports-pdf', [
            'orders' => $orders,
            'from' => $snapshot->from(),
            'to' => $snapshot->to(),
            'pointsSold' => $snapshot->pointsSold(),
            'pointsConsumed' => $snapshot->pointsConsumed(),
            'counts' => $snapshot->counts(),
        ]);

        return $pdf->download('baladipick-report-'.$snapshot->from()->format('Y-m-d').'.pdf');
    }

    /**
     * Every operator action, newest first. `order_logs` covers what happened to
     * orders; this covers what the operator did — including the things that
     * touch no order at all, like a price change or a top-up.
     */
    public function audit(Request $request)
    {
        $query = AuditLog::with('user');

        if ($action = $request->input('action')) {
            $query->where('action', 'like', $action.'%');
        }

        return view('admin.audit', [
            'logs' => $query->latest()->paginate(40)->withQueryString(),
            'actionGroups' => AuditLog::select('action')->distinct()->pluck('action')
                ->map(fn ($a) => explode('.', $a)[0])->unique()->sort()->values(),
        ]);
    }

    /**
     * Queue health. A broadcast or notification that fails is invisible
     * otherwise — the `failed_jobs` table has always existed and nothing has
     * ever shown it.
     */
    public function system()
    {
        $failed = DB::table('failed_jobs')->orderByDesc('failed_at')->limit(50)->get();

        $drifted = Shop::all()->filter(fn ($shop) => $this->points->isDrifted($shop))->values();

        return view('admin.system', [
            'failedJobs' => $failed,
            'pendingJobs' => DB::table('jobs')->count(),
            'driftedShops' => $drifted,
            'phpVersion' => PHP_VERSION,
            'laravelVersion' => app()->version(),
            'database' => config('database.default'),
            'queue' => config('queue.default'),
            'broadcaster' => config('broadcasting.default'),
        ]);
    }

    public function profile()
    {
        return view('admin.profile', ['admin' => Auth::user()]);
    }

    public function updateProfile(Request $request)
    {
        $admin = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,'.$admin->id,
            'phone' => 'nullable|string|max:20',
            'timezone' => 'nullable|timezone',
            'password' => 'nullable|min:8|confirmed',
        ]);

        $admin->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? $admin->phone,
            'timezone' => $validated['timezone'] ?? $admin->timezone,
        ]);

        $changes = AuditLogger::diff($admin, ['name', 'email', 'phone', 'timezone']);
        $admin->save();

        if (! empty($validated['password'])) {
            $admin->update(['password' => bcrypt($validated['password'])]);
            $changes['password'] = ['from' => '(hidden)', 'to' => '(changed)'];
        }

        if ($changes) {
            AuditLogger::record('admin.profile_update', $admin, $changes);
        }

        return redirect()->route('admin.profile')->with('success', 'Profile updated.');
    }

    /**
     * Read the period off the request, defaulting to this month. Shared by the
     * overview, the reports screen and both exports so they never disagree.
     */
    private function snapshotFor(Request $request): OperationsSnapshot
    {
        $from = $request->input('from');
        $to = $request->input('to');

        if ($from && $to) {
            try {
                return OperationsSnapshot::forRange(Carbon::parse($from), Carbon::parse($to));
            } catch (\Exception) {
                // An unparseable date falls back to the default rather than 500.
            }
        }

        return OperationsSnapshot::forMonth();
    }
}
