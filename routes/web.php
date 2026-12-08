<?php

use App\Http\Controllers\AdminAccountsController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminPayoutsController;
use App\Http\Controllers\AdminPointsController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('landing');
})->name('home');

/*
 * Identity documents.
 *
 * This replaces a route that took an arbitrary path and read it straight out of
 * storage with no authentication, so `..` segments reached anything the process
 * could read. Documents are now addressed by the user they belong to, and only
 * that user or an admin may see one.
 */
Route::get('/documents/{user}', [DocumentController::class, 'show'])
    ->middleware('auth')
    ->name('documents.show');

// Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    /*
     * Registration is three steps, and only the third one writes anything.
     *
     * Step 1 puts the details in `pending_registrations` and mails a six-digit
     * code; step 2 checks the code; step 3 takes the identity document and
     * creates the account. A bot that invents email addresses therefore never
     * reaches a `users` row or a file on disk.
     */
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::get('/register/verify', [AuthController::class, 'showVerify'])->name('register.verify');
    Route::post('/register/verify', [AuthController::class, 'verify'])
        ->middleware('throttle:verify-code');
    Route::post('/register/resend', [AuthController::class, 'resendCode'])
        ->middleware('throttle:verify-code')->name('register.resend');
    Route::get('/register/document', [AuthController::class, 'showDocument'])->name('register.document');
    Route::post('/register/document', [AuthController::class, 'storeDocument']);

    // Phase 5 — sign in to a read-only demo account in one click.
    Route::post('/demo/{role}', [DemoController::class, 'login'])
        ->whereIn('role', ['shop', 'delivery', 'admin'])
        ->middleware('throttle:demo')
        ->name('demo.login');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
 * The agreement people accept when they register. Public, because the checkbox
 * on the registration form links to both and nobody has an account yet.
 */
Route::view('/terms', 'legal.terms')->name('terms');
Route::view('/privacy', 'legal.privacy')->name('privacy');

// Shop Routes
Route::middleware(['auth', 'role:shop', 'demo.readonly'])->prefix('shop')->name('shop.')->group(function () {
    Route::get('/dashboard', [ShopController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile', [ShopController::class, 'profile'])->name('profile');
    Route::post('/profile', [ShopController::class, 'updateProfile'])->name('profile.update');
    Route::get('/change-password', [ShopController::class, 'changePassword'])->name('change-password');
    Route::post('/change-password', [ShopController::class, 'updatePassword'])->name('update-password');
    Route::get('/points', [ShopController::class, 'points'])->name('points');
    Route::get('/orders', [ShopController::class, 'orders'])->name('orders');
    Route::get('/orders/map', [ShopController::class, 'ordersMap'])->name('orders.map');
    Route::get('/orders/map/data', [ShopController::class, 'ordersMapData'])
        ->middleware('throttle:map-data')->name('orders.map.data');
    Route::get('/orders/create', [ShopController::class, 'createOrder'])->name('orders.create');
    Route::post('/orders', [ShopController::class, 'storeOrder'])->name('orders.store');
    Route::get('/orders/{id}', [ShopController::class, 'showOrder'])->name('orders.show');
    Route::get('/orders/{id}/edit', [ShopController::class, 'editOrder'])->name('orders.edit');
    Route::put('/orders/{id}', [ShopController::class, 'updateOrder'])->name('orders.update');
    Route::post('/orders/{id}/cancel', [ShopController::class, 'cancelOrder'])->name('orders.cancel');
    Route::post('/orders/{id}/verify-pickup', [ShopController::class, 'verifyPickup'])->name('orders.verify-pickup');
    Route::post('/orders/verify-pickup-api', [ShopController::class, 'verifyPickupApi'])
        ->middleware('throttle:handover')->name('orders.verify-pickup-api');
});

// Delivery Routes
Route::middleware(['auth', 'role:delivery', 'demo.readonly'])->prefix('delivery')->name('delivery.')->group(function () {
    Route::get('/dashboard', [DeliveryController::class, 'dashboard'])->name('dashboard');
    Route::get('/map', [DeliveryController::class, 'map'])->name('map');
    Route::get('/accepted-orders-map', [DeliveryController::class, 'acceptedOrdersMap'])->name('accepted.orders.map');
    Route::get('/earnings', [DeliveryController::class, 'earnings'])->name('earnings');
    Route::get('/settings', [DeliveryController::class, 'settings'])->name('settings');
    Route::post('/settings/update', [DeliveryController::class, 'updateSettings'])->name('settings.update');
    Route::get('/change-password', [DeliveryController::class, 'changePassword'])->name('change-password');
    Route::post('/change-password', [DeliveryController::class, 'updatePassword'])->name('update-password');
    Route::get('/orders/available', [DeliveryController::class, 'availableOrders'])
        ->middleware('throttle:map-data')->name('orders.available');
    Route::get('/orders/accepted', [DeliveryController::class, 'acceptedOrders'])
        ->middleware('throttle:map-data')->name('orders.accepted');
    Route::post('/orders/{id}/accept', [DeliveryController::class, 'acceptOrder'])->name('orders.accept');
    Route::post('/orders/{id}/cancel', [DeliveryController::class, 'cancelOrder'])->name('orders.cancel');
    Route::get('/orders/my', [DeliveryController::class, 'myOrders'])->name('orders.my');
    Route::get('/orders/{id}', [DeliveryController::class, 'showOrder'])->name('orders.show');

    /*
     * There is no driver-side QR confirmation. The shop scans the driver's code
     * — a driver who could confirm their own pickup could move an order to
     * in_transit without ever visiting the shop.
     */
    Route::post('/orders/{id}/generate-otp', [DeliveryController::class, 'generateOTP'])
        ->middleware('throttle:handover')->name('orders.generate-otp');
    Route::post('/orders/{id}/verify-otp', [DeliveryController::class, 'verifyOTP'])
        ->middleware('throttle:handover')->name('orders.verify-otp');
});

/*
 * Admin Routes — organised as Overview, Accounts, Operations, Money, Settings.
 *
 * Money-moving and account-destroying actions carry `password.confirm`: one
 * operator account with one password controls every balance in the system.
 *
 * ---------------------------------------------------------------------------
 * EVERY WRITE ROUTE BELOW IS COMMENTED OUT ON THE PUBLIC DEPLOYMENT.
 *
 * The admin area is reachable, but only to look at. What is published is a
 * read-only demo: the operator actions — topping up a balance, verifying an
 * account, closing one, changing a price — are the ones with real consequences,
 * and with the application on the open internet the safest thing a POST route
 * can be is absent. A commented route does not resolve at all, so these return
 * 404 rather than relying on `auth`, `role:admin` and `DemoReadOnly` all
 * holding.
 *
 * Nothing is deleted or rewritten. The controller methods, the policies and the
 * `password.confirm` middleware are untouched; uncommenting a line restores it
 * exactly. The GET routes stay, so every admin screen still renders and the
 * demo tour is intact.
 *
 * Two consequences to know about before uncommenting:
 *   - The matching forms in `resources/views/admin/` are commented out too,
 *     because `route('admin.accounts.top-up')` throws the moment the route is
 *     gone. Each one is marked with the same note and the route it needs.
 *   - `tests/Feature/AdminOperationsTest.php` covers exactly these routes and
 *     is commented out with them. Uncomment both together.
 * ---------------------------------------------------------------------------
 */
Route::middleware(['auth', 'role:admin', 'demo.readonly'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

    Route::get('/profile', [AdminController::class, 'profile'])->name('profile');
    // Route::post('/profile', [AdminController::class, 'updateProfile'])->name('profile.update');

    // --- Accounts: shops, their balances, and the operator actions on them ---
    Route::get('/accounts', [AdminAccountsController::class, 'index'])->name('accounts');
    Route::get('/accounts/{shop}', [AdminAccountsController::class, 'show'])->name('accounts.show');
    Route::get('/accounts/{shop}/edit', [AdminAccountsController::class, 'edit'])->name('accounts.edit');
    // Route::put('/accounts/{shop}', [AdminAccountsController::class, 'update'])->name('accounts.update');
    // Route::post('/accounts/{shop}/verify', [AdminAccountsController::class, 'verify'])->name('accounts.verify');
    // Route::post('/accounts/{shop}/disable', [AdminAccountsController::class, 'disable'])->name('accounts.disable');
    // Route::post('/accounts/{shop}/notify', [AdminAccountsController::class, 'notify'])->name('accounts.notify');
    // Route::post('/accounts/{shop}/reset-password', [AdminAccountsController::class, 'resetPassword'])->name('accounts.reset-password');
    // Route::post('/accounts/{shop}/close', [AdminAccountsController::class, 'close'])
    //     ->middleware('password.confirm')->name('accounts.close');

    // --- Points: the ledger and the two ways it is written by hand ---
    Route::get('/accounts/{shop}/ledger', [AdminPointsController::class, 'ledger'])->name('accounts.ledger');
    // Route::post('/accounts/{shop}/top-up', [AdminPointsController::class, 'topUp'])
    //     ->middleware('password.confirm')->name('accounts.top-up');
    // Route::post('/accounts/{shop}/adjust', [AdminPointsController::class, 'adjust'])
    //     ->middleware('password.confirm')->name('accounts.adjust');
    Route::get('/points', [AdminPointsController::class, 'index'])->name('points');

    // --- Drivers: one list with a vehicle filter, replacing three screens ---
    Route::get('/drivers', [AdminAccountsController::class, 'drivers'])->name('drivers');
    Route::get('/drivers/{user}', [AdminAccountsController::class, 'showDriver'])->name('drivers.show');
    Route::get('/drivers/{user}/edit', [AdminAccountsController::class, 'editDriver'])->name('drivers.edit');
    // Route::put('/drivers/{user}', [AdminAccountsController::class, 'updateDriver'])->name('drivers.update');
    // Route::post('/drivers/{user}/verify', [AdminAccountsController::class, 'verifyDriver'])->name('drivers.verify');
    // Route::post('/drivers/{user}/disable', [AdminAccountsController::class, 'disableDriver'])->name('drivers.disable');
    // Route::post('/drivers/{user}/notify', [AdminAccountsController::class, 'notifyDriver'])->name('drivers.notify');
    // Route::post('/drivers/{user}/reset-password', [AdminAccountsController::class, 'resetDriverPassword'])->name('drivers.reset-password');
    // Route::post('/drivers/{user}/release-cooldown', [AdminAccountsController::class, 'releaseCooldown'])->name('drivers.release-cooldown');
    // Route::post('/drivers/{user}/record-payment', [AdminAccountsController::class, 'recordSubscriptionPayment'])
    //     ->middleware('password.confirm')->name('drivers.record-payment');

    // --- Queues that need a decision ---
    Route::get('/verification', [AdminAccountsController::class, 'verificationQueue'])->name('verification');
    Route::get('/cooldowns', [AdminAccountsController::class, 'cooldowns'])->name('cooldowns');

    // --- Operations: orders are searched, not browsed ---
    Route::get('/orders', [AdminController::class, 'orders'])->name('orders');
    Route::get('/orders/{id}', [AdminController::class, 'showOrder'])->name('orders.show');
    // Route::post('/orders/{id}/cancel', [AdminController::class, 'cancelOrder'])->name('orders.cancel');

    // --- Money out ---
    Route::get('/payouts', [AdminPayoutsController::class, 'index'])->name('payouts');
    // Route::post('/payouts/{user}', [AdminPayoutsController::class, 'store'])
    //     ->middleware('password.confirm')->name('payouts.store');

    // --- Reports ---
    Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
    Route::get('/reports/export', [AdminController::class, 'exportReport'])->name('reports.export');
    Route::get('/reports/export/pdf', [AdminController::class, 'exportReportPdf'])->name('reports.export.pdf');

    // --- Settings and the record of who changed them ---
    Route::get('/settings', [AdminSettingsController::class, 'index'])->name('settings');
    // Route::put('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');

    // --- Trust ---
    Route::get('/audit', [AdminController::class, 'audit'])->name('audit');
    Route::get('/system', [AdminController::class, 'system'])->name('system');
});
