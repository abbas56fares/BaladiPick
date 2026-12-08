<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\Shop;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DriverSubscriptionService;
use App\Services\OperationsSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Accounts — the screen the admin area is now built around.
 *
 * One row per shop with its point balance, and the operator actions that were
 * previously impossible: editing contact details, resetting a password,
 * messaging an account, releasing a driver's cooldown, and closing an account.
 * Every one of them is written to the audit log.
 */
class AdminAccountsController extends Controller
{
    public function __construct(private readonly DriverSubscriptionService $subscriptions) {}

    /**
     * Shops, with balances. Replaces the old shops list, which showed
     * verification state and nothing about money.
     */
    public function index(Request $request)
    {
        $query = Shop::with('user')->withCount([
            'orders as orders_this_month' => fn ($q) => $q->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]),
        ]);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('shop_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        match ($request->input('state')) {
            'blocked' => $query->where('point_balance', '<=', 0),
            'low' => $query->lowBalance(),
            'pending' => $query->where('is_verified', false),
            'verified' => $query->where('is_verified', true),
            default => null,
        };

        $sort = $request->input('sort', 'balance');

        match ($sort) {
            'name' => $query->orderBy('shop_name'),
            'orders' => $query->orderByDesc('orders_this_month'),
            default => $query->orderBy('point_balance'),
        };

        return view('admin.accounts', [
            'shops' => $query->paginate(20)->withQueryString(),
            'lowBalanceThreshold' => (int) \App\Models\Setting::get('low_balance_threshold', 20),
            'state' => $request->input('state'),
            'sort' => $sort,
        ]);
    }

    /** One shop: balance, recent ledger, recent orders, and the actions. */
    public function show(Shop $shop)
    {
        $shop->load('user');

        return view('admin.account-details', [
            'shop' => $shop,
            'transactions' => $shop->pointTransactions()->with('order')->take(10)->get(),
            'orders' => $shop->orders()->with('delivery')->latest()->take(10)->get(),
            'pointsBought' => (int) $shop->pointTransactions()->where('points', '>', 0)->sum('points'),
            'pointsSpent' => abs((int) $shop->pointTransactions()->where('points', '<', 0)->sum('points')),
            'lastTopUp' => $shop->pointTransactions()->where('reason', 'top_up')->first(),
        ]);
    }

    public function edit(Shop $shop)
    {
        return view('admin.account-edit', ['shop' => $shop->load('user')]);
    }

    /**
     * Correct an account's details.
     *
     * None of this was possible before: a shop whose phone number was typed
     * wrong at registration had no way to have it fixed.
     */
    public function update(Request $request, Shop $shop)
    {
        $validated = $request->validate([
            'shop_name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'address' => 'required|string|max:500',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'owner_name' => 'required|string|max:255',
            'owner_email' => 'required|email|max:255|unique:users,email,'.$shop->user_id,
            'owner_phone' => 'nullable|string|max:20',
        ]);

        DB::transaction(function () use ($shop, $validated) {
            $shop->fill([
                'shop_name' => $validated['shop_name'],
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
            ]);
            $shopChanges = AuditLogger::diff($shop, ['shop_name', 'phone', 'address', 'latitude', 'longitude']);
            $shop->save();

            $user = $shop->user;
            $user->fill([
                'name' => $validated['owner_name'],
                'email' => $validated['owner_email'],
                'phone' => $validated['owner_phone'] ?? null,
            ]);
            $userChanges = AuditLogger::diff($user, ['name', 'email', 'phone']);
            $user->save();

            if ($shopChanges || $userChanges) {
                AuditLogger::record('account.update', $shop, $shopChanges + array_combine(
                    array_map(fn ($k) => 'owner_'.$k, array_keys($userChanges)),
                    array_values($userChanges)
                ));
            }
        });

        return redirect()->route('admin.accounts.show', $shop)->with('success', 'Account details updated.');
    }

    public function verify(Shop $shop)
    {
        DB::transaction(function () use ($shop) {
            $shop->update(['is_verified' => true]);
            $shop->user->update(['verified' => true]);
            AuditLogger::record('account.verify', $shop, ['is_verified' => ['from' => false, 'to' => true]]);
        });

        return back()->with('success', $shop->shop_name.' is verified and can create orders.');
    }

    public function disable(Request $request, Shop $shop)
    {
        $validated = $request->validate(['reason' => 'required|string|max:255']);

        DB::transaction(function () use ($shop, $validated) {
            $shop->update(['is_verified' => false]);
            $shop->user->update(['verified' => false]);
            AuditLogger::record('account.disable', $shop, ['is_verified' => ['from' => true, 'to' => false]], $validated['reason']);
        });

        return back()->with('success', $shop->shop_name.' is disabled and can no longer create orders.');
    }

    /**
     * Message an account. The notifications table has always existed and the
     * operator has never been able to write to it — which a prepaid model needs,
     * because "your balance is low" has to be sendable.
     */
    public function notify(Request $request, Shop $shop)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:120',
            'message' => 'required|string|max:1000',
        ]);

        $this->sendNotification($shop->user, $validated);
        AuditLogger::record('account.notify', $shop, [], $validated['title']);

        return back()->with('success', 'Message sent to '.$shop->user->name.'.');
    }

    public function resetPassword(Shop $shop)
    {
        $password = $this->issueTemporaryPassword($shop->user);
        AuditLogger::record('account.reset_password', $shop);

        return back()->with('success', 'Temporary password for '.$shop->user->email.': '.$password.' — give it to them directly, it is not shown again.');
    }

    /**
     * Close an account.
     *
     * Disabling stops someone trading; closing is final, so it refuses while
     * money or work is outstanding rather than stranding either.
     */
    public function close(Request $request, Shop $shop)
    {
        $validated = $request->validate(['reason' => 'required|string|max:255']);

        if ($shop->point_balance > 0) {
            return back()->with('error', sprintf(
                '%s still holds %d points. Settle the balance with an adjustment before closing the account.',
                $shop->shop_name,
                $shop->point_balance
            ));
        }

        $openOrders = $shop->orders()->whereIn('status', ['available', 'pending', 'in_transit'])->count();

        if ($openOrders > 0) {
            return back()->with('error', $shop->shop_name.' has '.$openOrders.' order(s) still in progress. Close them first.');
        }

        DB::transaction(function () use ($shop, $validated) {
            $user = $shop->user;

            AuditLogger::record('account.close', $shop, [
                'email' => ['from' => $user->email, 'to' => '(released)'],
            ], $validated['reason']);

            // The login is retired and the identity document dropped; the orders
            // and ledger stay, because they are the business record.
            $user->update([
                'verified' => false,
                'email' => 'closed-'.$user->id.'@baladipick.invalid',
                'phone' => null,
                'id_document_path' => null,
                'password' => Hash::make(Str::random(40)),
            ]);

            $shop->update(['is_verified' => false]);
        });

        return redirect()->route('admin.accounts')->with('success', $shop->shop_name.' is closed. Its orders and ledger are kept.');
    }

    /**
     * Drivers — one list with a vehicle filter.
     *
     * This replaces four screens: an all-drivers list plus one each for bikes,
     * cars and pickups, which were three near-identical controller methods and
     * three near-identical views.
     */
    public function drivers(Request $request)
    {
        $query = User::where('role', 'delivery')
            ->withCount(['deliveryOrders as delivered_count' => fn ($q) => $q->where('status', 'delivered')]);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('license_number', 'like', "%{$search}%");
            });
        }

        if ($vehicle = $request->input('vehicle')) {
            $query->where('vehicle_type', $vehicle);
        }

        match ($request->input('state')) {
            'pending' => $query->where('verified', false),
            'verified' => $query->where('verified', true),
            'cooldown' => $query->whereNotNull('cooldown_all_until')->where('cooldown_all_until', '>', now()),
            default => null,
        };

        return view('admin.drivers', [
            'drivers' => $query->latest()->paginate(20)->withQueryString(),
            'vehicle' => $vehicle,
            'state' => $request->input('state'),
            'vehicleCounts' => User::where('role', 'delivery')
                ->selectRaw('vehicle_type, count(*) as total')
                ->groupBy('vehicle_type')
                ->pluck('total', 'vehicle_type'),
        ]);
    }

    public function showDriver(User $user)
    {
        abort_unless($user->isDelivery(), 404);

        return view('admin.driver-details', [
            'driver' => $user,
            'orders' => $user->deliveryOrders()->with('shop')->latest()->take(10)->get(),
            // Fees the driver collected in cash from clients, not money owed.
            'feesEarned' => (float) $user->deliveryOrders()->where('status', 'delivered')->sum('delivery_cost'),
            'payouts' => $user->payouts()->take(5)->get(),
            'monthlyFee' => $this->subscriptions->monthlyFee(),
            'subscriptionDaysLeft' => $this->subscriptions->daysUntilDue($user),
            'subscriptionsPaid' => $this->subscriptions->totalPaid($user),
            'subscriptionHistory' => $this->subscriptions->history($user),
        ]);
    }

    public function editDriver(User $user)
    {
        abort_unless($user->isDelivery(), 404);

        return view('admin.driver-edit', ['driver' => $user]);
    }

    public function updateDriver(Request $request, User $user)
    {
        abort_unless($user->isDelivery(), 404);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,'.$user->id,
            'phone' => 'required|string|max:20',
            'vehicle_type' => 'required|in:bike,car,pickup',
            'license_number' => 'nullable|string|max:255',
        ]);

        $user->fill($validated);
        $changes = AuditLogger::diff($user, array_keys($validated));
        $user->save();

        if ($changes) {
            AuditLogger::record('driver.update', $user, $changes);
        }

        return redirect()->route('admin.drivers.show', $user)->with('success', 'Driver details updated.');
    }

    public function verifyDriver(User $user)
    {
        abort_unless($user->isDelivery(), 404);

        $user->update(['verified' => true]);

        /*
         * Verification is what starts the monthly fee, not registration: the
         * wait for an operator to look at an identity document is not something
         * a driver should pay for, and this is the moment they can first earn.
         * `start()` is idempotent, so a second click cannot grant a second free
         * month.
         */
        $this->subscriptions->start($user);

        AuditLogger::record('driver.verify', $user, [
            'verified' => ['from' => false, 'to' => true],
            'subscription_due_at' => ['from' => null, 'to' => $user->subscription_due_at?->toDateTimeString()],
        ]);

        return back()->with('success', sprintf(
            '%s is verified and can accept orders. The first $%s fee is due %s.',
            $user->name,
            number_format($this->subscriptions->monthlyFee(), 2),
            $user->subscription_due_at?->format('j M Y') ?? 'once set'
        ));
    }

    /**
     * Record a monthly fee received from a driver.
     *
     * The money arrives outside the application — the operator is handed it, or
     * receives a transfer — so this is the operator writing down what happened,
     * in the same shape as a manual point top-up. Paying also lifts the block,
     * without re-checking the identity document.
     */
    public function recordSubscriptionPayment(Request $request, User $user)
    {
        abort_unless($user->isDelivery(), 404);

        $validated = $request->validate([
            'reference' => 'required|string|max:120',
            'note' => 'nullable|string|max:255',
        ]);

        $wasBlocked = $user->subscriptionBlocked();

        $subscription = $this->subscriptions->recordPayment(
            $user,
            Auth::user(),
            $validated['reference'],
            $validated['note'] ?? null
        );

        AuditLogger::record('driver.subscription_paid', $user, [
            'period' => ['from' => null, 'to' => $subscription->periodLabel()],
            'amount' => ['from' => null, 'to' => (float) $subscription->amount],
            'subscription_disabled_at' => ['from' => $wasBlocked, 'to' => false],
        ], $validated['reference']);

        return back()->with('success', sprintf(
            '$%s recorded for %s. Covered to %s%s',
            number_format((float) $subscription->amount, 2),
            $user->name,
            $subscription->period_end->format('j M Y'),
            $wasBlocked ? ', and the account can accept orders again.' : '.'
        ));
    }

    public function disableDriver(Request $request, User $user)
    {
        abort_unless($user->isDelivery(), 404);

        $validated = $request->validate(['reason' => 'required|string|max:255']);

        $user->update(['verified' => false]);
        AuditLogger::record('driver.disable', $user, ['verified' => ['from' => true, 'to' => false]], $validated['reason']);

        return back()->with('success', $user->name.' is disabled and can no longer accept orders.');
    }

    public function notifyDriver(Request $request, User $user)
    {
        abort_unless($user->isDelivery(), 404);

        $validated = $request->validate([
            'title' => 'required|string|max:120',
            'message' => 'required|string|max:1000',
        ]);

        $this->sendNotification($user, $validated);
        AuditLogger::record('driver.notify', $user, [], $validated['title']);

        return back()->with('success', 'Message sent to '.$user->name.'.');
    }

    public function resetDriverPassword(User $user)
    {
        abort_unless($user->isDelivery(), 404);

        $password = $this->issueTemporaryPassword($user);
        AuditLogger::record('driver.reset_password', $user);

        return back()->with('success', 'Temporary password for '.$user->email.': '.$password.' — give it to them directly, it is not shown again.');
    }

    /**
     * Release a cancellation cooldown.
     *
     * The cooldown is enforced in DeliveryController and, until now, could not
     * be seen or lifted anywhere: a driver locked out by mistake needed someone
     * with database access to recover.
     */
    public function releaseCooldown(Request $request, User $user)
    {
        abort_unless($user->isDelivery(), 404);

        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'reset_count' => 'nullable|boolean',
        ]);

        $before = [
            'cooldown_all_until' => $user->cooldown_all_until?->toDateTimeString(),
            'cancellation_count' => $user->cancellation_count,
        ];

        $user->cooldown_all_until = null;

        if ($request->boolean('reset_count')) {
            $user->cancellation_count = 0;
        }

        $user->save();

        AuditLogger::record('driver.release_cooldown', $user, [
            'cooldown_all_until' => ['from' => $before['cooldown_all_until'], 'to' => null],
            'cancellation_count' => ['from' => $before['cancellation_count'], 'to' => $user->cancellation_count],
        ], $validated['reason']);

        return back()->with('success', $user->name.' can accept orders again.');
    }

    /**
     * The verification queue as a work queue, oldest first, with the uploaded
     * document reachable through the authorized route rather than a public
     * storage URL.
     */
    public function verificationQueue()
    {
        $snapshot = OperationsSnapshot::forMonth();

        return view('admin.verification', [
            'pending' => $snapshot->verificationQueue(),
        ]);
    }

    /** Who is locked out, why, and for how much longer. */
    public function cooldowns()
    {
        $snapshot = OperationsSnapshot::forMonth();

        return view('admin.cooldowns', [
            'onCooldown' => $snapshot->driversOnCooldown(),
            'repeatCancellers' => User::where('role', 'delivery')
                ->where('cancellation_count', '>', 0)
                ->orderByDesc('cancellation_count')
                ->take(20)
                ->get(),
            'lockoutLimit' => (int) \App\Models\Setting::get('max_cancellations_before_lockout', 5),
        ]);
    }

    private function sendNotification(User $user, array $validated): void
    {
        Notification::create([
            'sender_id' => Auth::id(),
            'receiver_id' => $user->id,
            'title' => $validated['title'],
            'message' => $validated['message'],
            'type' => 'system',
            'is_read' => false,
        ]);
    }

    /**
     * Issue a one-time password the operator reads out. There is no mail
     * transport configured, so a reset link would silently go nowhere.
     */
    private function issueTemporaryPassword(User $user): string
    {
        $password = Str::password(12, symbols: false);
        $user->update(['password' => Hash::make($password)]);

        return $password;
    }
}
