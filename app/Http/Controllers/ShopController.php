<?php

namespace App\Http\Controllers;

use App\Events\OrderCancelled;
use App\Models\Order;
use App\Models\OrderLog;
use App\Models\PointTransaction;
use App\Models\Shop;
use App\Services\DeliveryCostCalculator;
use App\Services\FreePointAllowance;
use App\Services\InsufficientPointsException;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ShopController extends Controller
{
    public function __construct(
        private readonly PointsService $points,
        private readonly FreePointAllowance $allowance,
    ) {}

    /**
     * Show shop dashboard
     */
    public function dashboard()
    {
        $shop = Auth::user()->shop;

        if (! $shop) {
            return redirect()->route('shop.profile')->with('error', 'Please complete your shop profile first.');
        }

        $totalOrders = $shop->orders()->count();
        $deliveredOrders = $shop->orders()->where('status', 'delivered')->count();
        $pendingOrders = $shop->orders()->whereIn('status', ['available', 'pending', 'in_transit'])->count();
        $cancelledOrders = $shop->orders()->where('status', 'cancelled')->count();

        $totalEarnings = $shop->orders()
            ->where('status', 'delivered')
            ->sum('profit');

        $recentOrders = $shop->orders()
            ->with('delivery')
            ->latest()
            ->take(10)
            ->get();

        $pointsSpent = abs((int) $shop->pointTransactions()
            ->where('reason', PointTransaction::REASON_SPEND)
            ->sum('points'));

        $recentPointTransactions = $shop->pointTransactions()->take(5)->get();

        return view('shop.dashboard', [
            ...compact(
                'shop',
                'totalOrders',
                'deliveredOrders',
                'pendingOrders',
                'cancelledOrders',
                'totalEarnings',
                'recentOrders',
                'pointsSpent',
                'recentPointTransactions'
            ),
            'freeUsedToday' => $this->allowance->usedToday($shop),
            'freeLimit' => $this->allowance->dailyLimit(),
        ]);
    }

    /**
     * The shop's own point ledger — what they bought, what each order cost,
     * and what is left. A prepaid model is only acceptable if the shop can see
     * exactly where their credit went.
     */
    public function points()
    {
        $shop = Auth::user()->shop;

        if (! $shop) {
            return redirect()->route('shop.profile')->with('error', 'Please complete your shop profile first.');
        }

        return view('shop.points', [
            'shop' => $shop,
            'transactions' => $shop->pointTransactions()->with('order')->paginate(25),
            'pointsBought' => (int) $shop->pointTransactions()->where('points', '>', 0)->sum('points'),
            'pointsSpent' => abs((int) $shop->pointTransactions()->where('points', '<', 0)->sum('points')),
            'pointPrice' => (float) \App\Models\Setting::get('point_price_usd', 1.00),
            'lowBalanceThreshold' => (int) \App\Models\Setting::get('low_balance_threshold', 20),
            'freeUsedToday' => $this->allowance->usedToday($shop),
            'freeLimit' => $this->allowance->dailyLimit(),
        ]);
    }

    /**
     * Show shop profile form
     */
    public function profile()
    {
        $shop = Auth::user()->shop;

        return view('shop.profile', compact('shop'));
    }

    /**
     * Update shop profile
     */
    public function updateProfile(Request $request)
    {
        $validated = $request->validate([
            'shop_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $shop = Auth::user()->shop;

        if ($shop) {
            $shop->update($validated);
        } else {
            Shop::create([
                'user_id' => Auth::id(),
                'shop_name' => $validated['shop_name'],
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
            ]);
        }

        return redirect()->route('shop.dashboard')->with('success', 'Shop profile updated successfully.');
    }

    /**
     * Show order creation form
     */
    public function createOrder()
    {
        $user = Auth::user();
        $shop = $user->shop;

        if (! $user->verified) {
            return redirect()->route('shop.dashboard')->with('error', 'Your account is not verified yet. Please wait for admin approval. (Will be verified within 2 days)');
        }

        if (! $shop || ! $shop->hasLocation()) {
            return redirect()->route('shop.profile')->with('error', 'Please set your shop location first.');
        }

        /*
         * The form is open while the shop can pay for an order *somehow* —
         * out of today's free allowance or out of bought points. Only a shop
         * with neither is turned away.
         */
        if (! $this->allowance->hasFreeOrderToday($shop) && ! $shop->canAfford(PointsService::perOrder())) {
            return redirect()->route('shop.dashboard')->with(
                'error',
                "You have used today's free orders and your point balance is empty. ".
                'Top up, or create the order tomorrow when the free orders reset.'
            );
        }

        return view('shop.create-order', [
            'shop' => $shop,
            'freeRemaining' => $this->allowance->remainingToday($shop),
            'freeLimit' => $this->allowance->dailyLimit(),
        ]);
    }

    /**
     * Store new order
     */
    public function storeOrder(Request $request)
    {
        $user = Auth::user();

        if (! $user->verified) {
            return back()->with('error', 'Your account is not verified yet. Please wait for admin approval. (Will be verified within 2 days)');
        }

        $shop = $user->shop;

        if (! $shop || ! $shop->latitude || ! $shop->longitude) {
            return back()->with('error', 'Please set your shop location first.');
        }

        $validated = $request->validate([
            'client_name' => 'required|string|max:255',
            'client_phone' => 'required|string|max:20',
            'client_lat' => 'required|numeric|between:-90,90',
            'client_lng' => 'required|numeric|between:-180,180',
            'order_contents' => 'required|string',
            'order_price' => 'required|numeric|min:0',
            'vehicle_type' => 'required|in:bike,car,pickup',
        ]);

        // Calculate distance and delivery cost
        $calculator = new DeliveryCostCalculator;
        $distance = $calculator->calculateDistance(
            $shop->latitude,
            $shop->longitude,
            $validated['client_lat'],
            $validated['client_lng']
        );

        // Check if distance is within range for selected vehicle type
        if (! $calculator->isWithinRange($validated['vehicle_type'], $distance)) {
            $maxDistance = $calculator->getMaxDistance($validated['vehicle_type']);

            return back()->withInput()->with('error', "Distance ({$distance} km) exceeds maximum range for {$validated['vehicle_type']} ({$maxDistance} km).");
        }

        /*
         * The delivery fee is still calculated and still stored on the order,
         * but it is no longer what the shop is charged — the client pays it to
         * the driver in cash. What the shop pays is one point per order, and
         * the first `free_points_per_day` orders each day cost nothing at all.
         */
        $deliveryCost = $calculator->calculate($validated['vehicle_type'], $distance);
        $pointCost = PointsService::perOrder();

        // Fail before writing anything if neither the free allowance nor the
        // balance can cover the order. The authoritative check is made again
        // below under a row lock; this one exists so the shop gets the numbers
        // in the message.
        if (! $this->allowance->hasFreeOrderToday($shop) && ! $shop->canAfford($pointCost)) {
            return back()->withInput()->with('error', sprintf(
                'You have used all %d free orders today and have no points left. '.
                'Top up, or create this order tomorrow.',
                $this->allowance->dailyLimit()
            ));
        }

        // Shop profit equals the order value
        $shopProfit = $validated['order_price'];

        DB::beginTransaction();

        try {
            $order = Order::create([
                'shop_id' => $shop->id,
                'client_name' => $validated['client_name'],
                'client_phone' => $validated['client_phone'],
                'client_lat' => $validated['client_lat'],
                'client_lng' => $validated['client_lng'],
                'shop_lat' => $shop->latitude,
                'shop_lng' => $shop->longitude,
                'order_contents' => $validated['order_contents'],
                'order_price' => $validated['order_price'],
                'vehicle_type' => $validated['vehicle_type'],
                'distance_km' => $distance,
                'delivery_cost' => $deliveryCost,
                'profit' => $shopProfit,
                'status' => 'available',
            ]);

            /*
             * Charge the order. Same transaction as the order itself, so an
             * order never exists without its charge and vice versa.
             *
             * The lock is taken before the allowance is counted, and it is the
             * same `shops` row `PointsService` locks — so two orders submitted
             * at the same instant serialise here, and cannot both take the last
             * free use or the last point.
             */
            Shop::where('id', $shop->id)->lockForUpdate()->firstOrFail();

            $usedFreeOrder = $this->allowance->hasFreeOrderToday($shop);

            if ($usedFreeOrder) {
                $this->allowance->consume($shop, $order);
            } else {
                $this->points->spend($shop, $pointCost, $order, $user);
            }

            // Log order creation
            OrderLog::create([
                'order_id' => $order->id,
                'changed_by' => Auth::id(),
                'status' => 'available',
                'note' => 'Order created',
            ]);

            DB::commit();

            return redirect()->route('shop.orders')->with('success', $usedFreeOrder
                ? sprintf(
                    'Order created with a free order — %d of today\'s %d left. '.
                    '%s km, and the client pays the driver $%s in cash.',
                    $this->allowance->remainingToday($shop),
                    $this->allowance->dailyLimit(),
                    $distance,
                    $deliveryCost
                )
                : sprintf(
                    'Order created. One point used, %d left. '.
                    '%s km, and the client pays the driver $%s in cash.',
                    $shop->point_balance,
                    $distance,
                    $deliveryCost
                ));
        } catch (InsufficientPointsException $e) {
            DB::rollBack();

            return back()->withInput()->with('error', $e->getMessage().' Top up to create this order.');
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()->withInput()->with('error', 'The order could not be created. Nothing was charged.');
        }
    }

    /**
     * Show all orders for this shop
     */
    public function orders()
    {
        $shop = Auth::user()->shop;

        if (! $shop) {
            return redirect()->route('shop.profile')->with('error', 'Please complete your shop profile first.');
        }

        $orders = $shop->orders()
            ->with('delivery')
            ->latest()
            ->paginate(15);

        return view('shop.orders', compact('orders'));
    }

    /**
     * Show single order details
     */
    public function showOrder($id)
    {
        $shop = Auth::user()->shop;
        $order = $shop->orders()->with(['delivery', 'logs.changedBy'])->findOrFail($id);

        return view('shop.order-details', compact('order'));
    }

    /**
     * Show order edit form
     */
    public function editOrder($id)
    {
        $shop = Auth::user()->shop;
        $order = $shop->orders()->findOrFail($id);

        if (in_array($order->status, ['delivered', 'cancelled', 'in_transit'])) {
            return redirect()->route('shop.orders.show', $order->id)
                ->with('error', 'This order cannot be edited in its current status.');
        }

        return view('shop.edit-order', compact('shop', 'order'));
    }

    /**
     * Update an order
     */
    public function updateOrder(Request $request, $id)
    {
        $shop = Auth::user()->shop;
        $order = $shop->orders()->findOrFail($id);

        if (in_array($order->status, ['delivered', 'cancelled', 'in_transit'])) {
            return redirect()->route('shop.orders.show', $order->id)
                ->with('error', 'This order cannot be edited in its current status.');
        }

        $validated = $request->validate([
            'client_name' => 'required|string|max:255',
            'client_phone' => 'required|string|max:20',
            'client_lat' => 'required|numeric|between:-90,90',
            'client_lng' => 'required|numeric|between:-180,180',
            'order_contents' => 'required|string',
            'order_price' => 'required|numeric|min:0',
            'vehicle_type' => 'required|in:bike,car,pickup',
        ]);

        // Recalculate distance and delivery cost
        $calculator = new DeliveryCostCalculator;
        $distance = $calculator->calculateDistance(
            $shop->latitude,
            $shop->longitude,
            $validated['client_lat'],
            $validated['client_lng']
        );

        // Check if distance is within range for selected vehicle type
        if (! $calculator->isWithinRange($validated['vehicle_type'], $distance)) {
            $maxDistance = $calculator->getMaxDistance($validated['vehicle_type']);

            return back()->withInput()->with('error', "Distance ({$distance} km) exceeds maximum range for {$validated['vehicle_type']} ({$maxDistance} km).");
        }

        $deliveryCost = $calculator->calculate($validated['vehicle_type'], $distance);

        /*
         * Editing an order no longer changes what it cost.
         *
         * While a point was a dollar of delivery fee, moving the client pin
         * moved the charge, and this method had to settle the difference. An
         * order now costs one point however far it goes, so the charge made
         * when it was created still stands — there is nothing to reconcile.
         * The cash fee below does change, which is why it is recalculated.
         */

        // Shop profit equals the order value
        $shopProfit = $validated['order_price'];

        DB::beginTransaction();

        try {
            $order->update([
                'client_name' => $validated['client_name'],
                'client_phone' => $validated['client_phone'],
                'client_lat' => $validated['client_lat'],
                'client_lng' => $validated['client_lng'],
                'shop_lat' => $shop->latitude,
                'shop_lng' => $shop->longitude,
                'order_contents' => $validated['order_contents'],
                'order_price' => $validated['order_price'],
                'vehicle_type' => $validated['vehicle_type'],
                'distance_km' => $distance,
                'delivery_cost' => $deliveryCost,
                'profit' => $shopProfit,
            ]);

            OrderLog::create([
                'order_id' => $order->id,
                'changed_by' => Auth::id(),
                'status' => $order->status,
                'note' => 'Order updated by shop',
            ]);

            DB::commit();

            return redirect()->route('shop.orders.show', $order->id)->with('success', sprintf(
                'Order updated. %s km, and the client now pays the driver $%s in cash. '.
                'The order still cost one point.',
                $distance,
                $deliveryCost
            ));
        } catch (InsufficientPointsException $e) {
            DB::rollBack();

            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()->withInput()->with('error', 'The order could not be updated. Nothing was charged.');
        }
    }

    /**
     * Cancel order
     */
    public function cancelOrder($id)
    {
        $shop = Auth::user()->shop;

        DB::beginTransaction();

        try {
            // Lock the order row to prevent race conditions
            $order = $shop->orders()->where('id', $id)->lockForUpdate()->first();

            if (! $order) {
                DB::rollBack();

                return back()->with('error', 'Order not found.');
            }

            if (in_array($order->status, ['delivered', 'cancelled'])) {
                DB::rollBack();

                return back()->with('error', 'Cannot cancel this order.');
            }

            // Check if order was just accepted by delivery
            if ($order->status === 'in_transit') {
                DB::rollBack();

                return back()->with('error', 'Cannot cancel - order is already in transit.');
            }

            $order->update(['status' => 'cancelled']);

            /*
             * The delivery never happened, so the order's cost goes back —
             * which of the two ways depends on how it was paid for. A free
             * order returns its use to today's allowance; a paid one returns
             * its point. `refundableFor` nets off anything already returned,
             * and `release` ignores a use that was already released, so neither
             * can pay out twice.
             */
            $freeUseReturned = $this->allowance->release($order);
            $refund = $freeUseReturned ? 0 : $this->points->refundableFor($order);

            if ($refund > 0) {
                $this->points->refund($shop, $refund, $order, Auth::user(), 'Order #'.$order->id.' cancelled by shop');
            }

            OrderLog::create([
                'order_id' => $order->id,
                'changed_by' => Auth::id(),
                'status' => 'cancelled',
                'note' => 'Order cancelled by shop',
            ]);

            DB::commit();

            // Broadcast event to all connected clients
            broadcast(new OrderCancelled($order));

            return back()->with('success', match (true) {
                $freeUseReturned => sprintf(
                    'Order cancelled and the free order returned — %d of today\'s %d left.',
                    $this->allowance->remainingToday($shop),
                    $this->allowance->dailyLimit()
                ),
                $refund > 0 => sprintf('Order cancelled and %d point%s returned.', $refund, $refund === 1 ? '' : 's'),
                default => 'Order cancelled.',
            });
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Failed to cancel order.');
        }
    }

    /**
     * Verify QR code at pickup (shop confirms delivery person picked up)
     */
    public function verifyPickup(Request $request, $id)
    {
        $shop = Auth::user()->shop;
        $order = $shop->orders()->findOrFail($id);

        if ($order->status !== 'pending') {
            return back()->with('error', 'Order is not in pending status.');
        }

        $request->validate([
            'qr_code' => 'required|string',
        ]);

        if ($request->qr_code !== $order->qr_code) {
            return back()->with('error', 'Invalid QR code.');
        }

        DB::beginTransaction();

        try {
            $order->update([
                'qr_verified' => true,
                'qr_verified_at' => now(),
                'status' => 'in_transit',
            ]);

            // Only the hash is stored. The plain code is shown to the shop once,
            // here, because the shop is what passes it to the client — there is
            // no SMS path yet.
            $otp = DeliveryController::mintOtp($order);

            OrderLog::create([
                'order_id' => $order->id,
                'changed_by' => Auth::id(),
                'status' => 'in_transit',
                'note' => 'QR verified by shop. Package picked up by delivery.',
            ]);

            DB::commit();

            // Broadcast order verification event to notify delivery and other clients
            broadcast(new \App\Events\OrderVerified($order));

            return back()->with('success', 'Pickup confirmed. Give the client this delivery code: '.$otp.' — it is not shown again.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Failed to verify pickup.');
        }
    }

    /**
     * Verify pickup via QR scanner (API endpoint)
     */
    public function verifyPickupApi(Request $request)
    {
        $shop = Auth::user()->shop;

        $request->validate([
            'order_id' => 'required|integer',
            'qr_code' => 'required|string',
        ]);

        $order = $shop->orders()->find($request->order_id);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
            ], 404);
        }

        if ($order->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Order is not in pending status.',
            ], 400);
        }

        if ($request->qr_code !== $order->qr_code) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid QR code.',
            ], 400);
        }

        DB::beginTransaction();

        try {
            $order->update([
                'qr_verified' => true,
                'qr_verified_at' => now(),
                'status' => 'in_transit',
            ]);

            $otp = DeliveryController::mintOtp($order);

            OrderLog::create([
                'order_id' => $order->id,
                'changed_by' => Auth::id(),
                'status' => 'in_transit',
                'note' => 'QR verified by shop via scanner. Package picked up by delivery.',
            ]);

            DB::commit();

            // Broadcast order verification event to notify delivery and other clients
            broadcast(new \App\Events\OrderVerified($order));

            return response()->json([
                'success' => true,
                'message' => 'Pickup confirmed. Delivery code for the client: '.$otp,
                'otp' => $otp,
                'order_id' => $order->id,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Pickup could not be confirmed.',
            ], 500);
        }
    }

    /**
     * Show big map with available orders
     */
    public function ordersMap()
    {
        $shop = Auth::user()->shop;

        return view('shop.orders-map', compact('shop'));
    }

    /**
     * Provide available orders as geo JSON (only for logged-in shop)
     */
    public function ordersMapData()
    {
        $shop = Auth::user()->shop;

        $orders = Order::where('shop_id', $shop->id)
            ->whereIn('status', ['available', 'pending', 'in_transit'])
            ->select('id', 'shop_id', 'client_lat', 'client_lng', 'client_name', 'client_phone', 'vehicle_type', 'profit', 'status', 'created_at')
            ->with(['delivery:id,name'])
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'client_name' => $order->client_name,
                    'client_phone' => $order->client_phone,
                    'lat' => (float) $order->client_lat,
                    'lng' => (float) $order->client_lng,
                    'vehicle_type' => $order->vehicle_type,
                    'profit' => (float) $order->profit,
                    'status' => $order->status,
                    'delivery' => $order->delivery ? $order->delivery->name : null,
                    'created_at' => $order->created_at->toDateTimeString(),
                ];
            });

        return response()->json($orders);
    }

    /**
     * Change password - Show form
     */
    public function changePassword()
    {
        return view('shop.change-password');
    }

    /**
     * Update password
     */
    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        $user = Auth::user();

        // Check if current password is correct
        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        // Check if new password is different from current password
        if (Hash::check($validated['new_password'], $user->password)) {
            return back()->withErrors(['new_password' => 'The new password must be different from the current password.']);
        }

        // Update password
        $user->update(['password' => Hash::make($validated['new_password'])]);

        return back()->with('success', 'Password changed successfully!');
    }
}
