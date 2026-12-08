<?php

namespace Tests\Feature;

/*
 * ---------------------------------------------------------------------------
 * COMMENTED OUT WITH THE ROUTES IT COVERS.
 *
 * Every test below drives an admin write route — topping up a balance, writing
 * a correction, verifying or closing an account, cancelling an order, recording
 * a payout, changing a price. All of those routes are commented out in the
 * admin block of `routes/web.php`, because the deployment publishes the admin
 * area read-only. With the routes gone, `route()` throws and all 25 fail with
 * RouteNotFoundException rather than telling anyone anything.
 *
 * Commented line by line rather than wrapped in a block comment, because the
 * tests carry their own docblocks and `*\/` cannot nest.
 *
 * Nothing here is deleted, and nothing was rewritten to pass. Uncomment the
 * write routes in `routes/web.php`, the matching forms in
 * `resources/views/admin/`, and this file — all three together — and the
 * coverage comes back exactly as it was.
 *
 * What still covers the admin area in the meantime:
 *   - `OrderPointsTest` exercises the point ledger through `PointsService`,
 *     including the invariants the top-up and correction screens relied on.
 *   - `DriverSubscriptionTest` covers the monthly fee through its service.
 *   - `ScreenRendersTest` and `RoleAccessTest` still open every admin screen
 *     and still assert the role gating, since those are GET routes.
 * ---------------------------------------------------------------------------
 */

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminOperationsTest extends TestCase
{
    #[Test]
    public function the_operator_actions_are_disabled_on_this_deployment(): void
    {
        $this->markTestSkipped(
            'The admin write routes are commented out in routes/web.php so the deployment '.
            'publishes the admin area read-only. The 25 tests that covered them are commented '.
            'out below; uncomment the routes, the forms in resources/views/admin/, and this '.
            'file together.'
        );
    }
}

// use App\Models\AuditLog;
// use App\Models\DriverPayout;
// use App\Models\Notification;
// use App\Models\Order;
// use App\Models\PointTransaction;
// use App\Models\Shop;
// use App\Models\User;
// use Illuminate\Foundation\Testing\RefreshDatabase;
// use Illuminate\Support\Facades\Event;
// use Illuminate\Support\Facades\Hash;
// use PHPUnit\Framework\Attributes\Test;
// use Tests\TestCase;
//
// /**
//  * The operator's actions.
//  *
//  * Two rules run through all of it: anything that moves money asks for the
//  * password again, and everything the operator does is written to the audit log.
//  */
// class AdminOperationsTest extends TestCase
// {
//     use RefreshDatabase;
//
//     private const PASSWORD = 'operator-password';
//
//     private User $admin;
//
//     private User $owner;
//
//     private Shop $shop;
//
//     protected function setUp(): void
//     {
//         parent::setUp();
//         Event::fake();
//
//         $this->admin = User::factory()->admin()->create(['password' => Hash::make(self::PASSWORD)]);
//         $this->owner = User::factory()->shop()->create();
//         $this->shop = Shop::factory()->withPoints(10)->create(['user_id' => $this->owner->id]);
//     }
//
//     // --- Points in -------------------------------------------------------
//
//     #[Test]
//     public function the_operator_can_top_up_an_account(): void
//     {
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.top-up', $this->shop), [
//                 'points' => 200,
//                 'reference' => 'OMT-553311',
//                 'note' => 'Paid at the Hamra branch',
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertSessionHas('success');
//
//         $this->assertSame(210, $this->shop->fresh()->point_balance);
//
//         $this->assertDatabaseHas('point_transactions', [
//             'shop_id' => $this->shop->id,
//             'user_id' => $this->admin->id,
//             'points' => 200,
//             'reason' => PointTransaction::REASON_TOP_UP,
//             'reference' => 'OMT-553311',
//         ]);
//
//         $this->assertDatabaseHas('audit_logs', [
//             'user_id' => $this->admin->id,
//             'action' => 'points.top_up',
//             'subject_id' => $this->shop->id,
//         ]);
//     }
//
//     #[Test]
//     public function a_top_up_without_the_operators_password_is_refused(): void
//     {
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.top-up', $this->shop), [
//                 'points' => 200,
//                 'reference' => 'OMT-553311',
//             ])
//             ->assertSessionHas('error');
//
//         $this->assertSame(10, $this->shop->fresh()->point_balance);
//         $this->assertDatabaseCount('point_transactions', 0);
//     }
//
//     #[Test]
//     public function a_top_up_with_the_wrong_password_is_refused(): void
//     {
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.top-up', $this->shop), [
//                 'points' => 200,
//                 'reference' => 'OMT-553311',
//                 'operator_password' => 'not-the-password',
//             ])
//             ->assertSessionHas('error');
//
//         $this->assertDatabaseCount('point_transactions', 0);
//     }
//
//     #[Test]
//     public function a_top_up_must_carry_a_payment_reference(): void
//     {
//         // A credit nobody can tie back to a payment is a credit nobody can
//         // check, which defeats the point of the ledger.
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.top-up', $this->shop), [
//                 'points' => 200,
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertSessionHasErrors('reference');
//
//         $this->assertDatabaseCount('point_transactions', 0);
//     }
//
//     #[Test]
//     public function a_correction_can_go_in_either_direction_and_needs_a_reason(): void
//     {
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.adjust', $this->shop), [
//                 'direction' => 'credit',
//                 'points' => 5,
//                 'note' => 'Goodwill after order #1',
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertSessionHas('success');
//
//         $this->assertSame(15, $this->shop->fresh()->point_balance);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.adjust', $this->shop), [
//                 'direction' => 'debit',
//                 'points' => 5,
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertSessionHasErrors('note');
//
//         $this->assertSame(15, $this->shop->fresh()->point_balance);
//     }
//
//     #[Test]
//     public function a_correction_cannot_push_a_balance_below_zero(): void
//     {
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.adjust', $this->shop), [
//                 'direction' => 'debit',
//                 'points' => 999,
//                 'note' => 'Mistaken top-up',
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertSessionHas('error');
//
//         $this->assertSame(10, $this->shop->fresh()->point_balance);
//     }
//
//     // --- Accounts --------------------------------------------------------
//
//     #[Test]
//     public function verifying_an_account_is_recorded(): void
//     {
//         $shop = Shop::factory()->unverified()->create([
//             'user_id' => User::factory()->shop()->pendingApproval()->create()->id,
//         ]);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.verify', $shop))
//             ->assertSessionHas('success');
//
//         $this->assertTrue($shop->fresh()->is_verified);
//         $this->assertTrue($shop->user->fresh()->verified);
//         $this->assertDatabaseHas('audit_logs', ['action' => 'account.verify', 'subject_id' => $shop->id]);
//     }
//
//     #[Test]
//     public function disabling_an_account_requires_a_reason(): void
//     {
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.disable', $this->shop))
//             ->assertSessionHasErrors('reason');
//
//         $this->assertTrue($this->shop->fresh()->is_verified);
//     }
//
//     #[Test]
//     public function editing_an_account_records_the_old_values(): void
//     {
//         $this->actingAs($this->admin)
//             ->put(route('admin.accounts.update', $this->shop), [
//                 'shop_name' => 'Hamra Grocer',
//                 'phone' => '71999888',
//                 'address' => 'Hamra Street, Beirut',
//                 'latitude' => 33.8975,
//                 'longitude' => 35.4823,
//                 'owner_name' => $this->owner->name,
//                 'owner_email' => $this->owner->email,
//             ])
//             ->assertRedirect(route('admin.accounts.show', $this->shop));
//
//         $this->assertSame('Hamra Grocer', $this->shop->fresh()->shop_name);
//
//         $log = AuditLog::where('action', 'account.update')->firstOrFail();
//         $this->assertArrayHasKey('shop_name', $log->changes);
//         $this->assertNotSame($log->changes['shop_name']['from'], $log->changes['shop_name']['to']);
//     }
//
//     #[Test]
//     public function an_account_holding_points_cannot_be_closed(): void
//     {
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.close', $this->shop), [
//                 'reason' => 'Shop has shut down',
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertSessionHas('error');
//
//         $this->assertSame($this->owner->email, $this->owner->fresh()->email);
//     }
//
//     #[Test]
//     public function an_account_with_an_order_in_progress_cannot_be_closed(): void
//     {
//         $this->shop->point_balance = 0;
//         $this->shop->save();
//         Order::factory()->create(['shop_id' => $this->shop->id, 'status' => 'available']);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.close', $this->shop), [
//                 'reason' => 'Shop has shut down',
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertSessionHas('error');
//
//         $this->assertSame($this->owner->email, $this->owner->fresh()->email);
//     }
//
//     #[Test]
//     public function a_settled_account_can_be_closed_and_keeps_its_history(): void
//     {
//         $this->shop->point_balance = 0;
//         $this->shop->save();
//         $order = Order::factory()->create(['shop_id' => $this->shop->id, 'status' => 'delivered']);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.close', $this->shop), [
//                 'reason' => 'Shop has shut down',
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertRedirect(route('admin.accounts'));
//
//         $owner = $this->owner->fresh();
//
//         $this->assertNotSame($this->owner->email, $owner->email, 'The login is retired.');
//         $this->assertNull($owner->id_document_path, 'The identity document is dropped.');
//         $this->assertFalse($owner->verified);
//
//         // The business record stays.
//         $this->assertDatabaseHas('orders', ['id' => $order->id]);
//         $this->assertDatabaseHas('audit_logs', ['action' => 'account.close']);
//     }
//
//     #[Test]
//     public function the_operator_can_message_an_account(): void
//     {
//         $this->actingAs($this->admin)
//             ->post(route('admin.accounts.notify', $this->shop), [
//                 'title' => 'Your balance is low',
//                 'message' => 'You have 10 points left — about three deliveries.',
//             ])
//             ->assertSessionHas('success');
//
//         $this->assertDatabaseHas('notifications', [
//             'sender_id' => $this->admin->id,
//             'receiver_id' => $this->owner->id,
//             'title' => 'Your balance is low',
//         ]);
//
//         $this->assertSame(1, Notification::count());
//     }
//
//     #[Test]
//     public function the_operator_can_issue_a_temporary_password(): void
//     {
//         $before = $this->owner->password;
//
//         $response = $this->actingAs($this->admin)
//             ->post(route('admin.accounts.reset-password', $this->shop))
//             ->assertSessionHas('success');
//
//         $this->assertNotSame($before, $this->owner->fresh()->password);
//
//         // There is no mail transport configured, so the password is read out by
//         // the operator rather than emailed into a void.
//         $message = $response->baseResponse->getSession()->get('success');
//         preg_match('/: ([A-Za-z0-9]{12}) /', $message, $matches);
//         $this->assertNotEmpty($matches, "No password in the message: {$message}");
//         $this->assertTrue(Hash::check($matches[1], $this->owner->fresh()->password));
//     }
//
//     // --- Drivers ---------------------------------------------------------
//
//     #[Test]
//     public function a_cooldown_can_be_released_and_the_count_reset(): void
//     {
//         $driver = User::factory()->delivery('bike')->create([
//             'cancellation_count' => 4,
//             'cooldown_all_until' => now()->addHour(),
//         ]);
//
//         $this->assertTrue($driver->isOnCooldown());
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.drivers.release-cooldown', $driver), [
//                 'reason' => 'The shop was closed when they arrived',
//                 'reset_count' => 1,
//             ])
//             ->assertSessionHas('success');
//
//         $driver->refresh();
//
//         $this->assertFalse($driver->isOnCooldown());
//         $this->assertSame(0, $driver->cancellation_count);
//         $this->assertDatabaseHas('audit_logs', ['action' => 'driver.release_cooldown', 'subject_id' => $driver->id]);
//     }
//
//     #[Test]
//     public function releasing_a_cooldown_requires_a_reason(): void
//     {
//         $driver = User::factory()->delivery('bike')->create(['cooldown_all_until' => now()->addHour()]);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.drivers.release-cooldown', $driver))
//             ->assertSessionHasErrors('reason');
//
//         $this->assertTrue($driver->fresh()->isOnCooldown());
//     }
//
//     #[Test]
//     public function the_driver_screens_reject_a_shop_owner_id(): void
//     {
//         // Every driver route is bound to a user, so it has to refuse a user who
//         // is not a driver rather than render half a page.
//         $this->actingAs($this->admin)
//             ->get(route('admin.drivers.show', $this->owner))
//             ->assertNotFound();
//     }
//
//     // --- Orders ----------------------------------------------------------
//
//     #[Test]
//     public function cancelling_an_unpicked_order_refunds_it_automatically(): void
//     {
//         $order = Order::factory()->create(['shop_id' => $this->shop->id, 'status' => 'available']);
//         app(\App\Services\PointsService::class)->spend($this->shop, 3, $order, $this->owner);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.orders.cancel', $order->id), ['reason' => 'Client called it off'])
//             ->assertSessionHas('success');
//
//         $this->assertSame('cancelled', $order->fresh()->status);
//         $this->assertSame(10, $this->shop->fresh()->point_balance);
//     }
//
//     #[Test]
//     public function cancelling_an_order_already_in_transit_does_not_refund_unless_asked(): void
//     {
//         $driver = User::factory()->delivery('bike')->create();
//         $order = Order::factory()->inTransit($driver)->create(['shop_id' => $this->shop->id]);
//         app(\App\Services\PointsService::class)->spend($this->shop, 3, $order, $this->owner);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.orders.cancel', $order->id), ['reason' => 'Client refused delivery'])
//             ->assertSessionHas('success');
//
//         // The driver did the work, so the default is not to refund.
//         $this->assertSame(7, $this->shop->fresh()->point_balance);
//     }
//
//     #[Test]
//     public function the_operator_can_choose_to_refund_an_order_in_transit(): void
//     {
//         $driver = User::factory()->delivery('bike')->create();
//         $order = Order::factory()->inTransit($driver)->create(['shop_id' => $this->shop->id]);
//         app(\App\Services\PointsService::class)->spend($this->shop, 3, $order, $this->owner);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.orders.cancel', $order->id), [
//                 'reason' => 'Our driver damaged the goods',
//                 'refund' => 1,
//             ])
//             ->assertSessionHas('success');
//
//         $this->assertSame(10, $this->shop->fresh()->point_balance);
//     }
//
//     #[Test]
//     public function cancelling_an_order_requires_a_reason(): void
//     {
//         $order = Order::factory()->create(['shop_id' => $this->shop->id]);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.orders.cancel', $order->id))
//             ->assertSessionHasErrors('reason');
//
//         $this->assertSame('available', $order->fresh()->status);
//     }
//
//     // --- Money out -------------------------------------------------------
//
//     #[Test]
//     public function a_payout_records_the_period_it_covers(): void
//     {
//         $driver = User::factory()->delivery('bike')->create();
//
//         Order::factory()->count(2)->create([
//             'shop_id' => $this->shop->id,
//             'delivery_id' => $driver->id,
//             'status' => 'delivered',
//             'delivery_verified' => true,
//             'delivery_verified_at' => now()->subDay(),
//             'delivery_cost' => 4.50,
//         ]);
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.payouts.store', $driver), [
//                 'period_start' => now()->startOfMonth()->toDateString(),
//                 'period_end' => now()->toDateString(),
//                 'amount' => 9.00,
//                 'reference' => 'OMT-778899',
//                 'operator_password' => self::PASSWORD,
//             ])
//             ->assertSessionHas('success');
//
//         $payout = DriverPayout::firstOrFail();
//
//         $this->assertSame($driver->id, $payout->driver_id);
//         $this->assertSame(2, $payout->orders_count);
//         $this->assertSame('9.00', $payout->amount);
//         $this->assertNotNull($payout->paid_at);
//         $this->assertDatabaseHas('audit_logs', ['action' => 'payout.record']);
//     }
//
//     #[Test]
//     public function a_payout_without_the_operators_password_is_refused(): void
//     {
//         $driver = User::factory()->delivery('bike')->create();
//
//         $this->actingAs($this->admin)
//             ->post(route('admin.payouts.store', $driver), [
//                 'period_start' => now()->startOfMonth()->toDateString(),
//                 'period_end' => now()->toDateString(),
//                 'amount' => 9.00,
//                 'reference' => 'OMT-778899',
//             ])
//             ->assertSessionHas('error');
//
//         $this->assertDatabaseCount('driver_payouts', 0);
//     }
//
//     // --- Settings --------------------------------------------------------
//
//     #[Test]
//     public function a_price_change_is_recorded_with_its_old_value(): void
//     {
//         $this->actingAs($this->admin)
//             ->put(route('admin.settings.update'), $this->settingsPayload(['bike_base_fee' => '2.50']))
//             ->assertSessionHas('success');
//
//         $this->assertSame('2.50', \App\Models\Setting::get('bike_base_fee'));
//
//         $log = AuditLog::where('action', 'settings.update')->firstOrFail();
//
//         $this->assertSame('2.00', $log->changes['bike_base_fee']['from']);
//         $this->assertSame('2.50', $log->changes['bike_base_fee']['to']);
//     }
//
//     #[Test]
//     public function saving_settings_without_changing_anything_records_nothing(): void
//     {
//         $this->actingAs($this->admin)
//             ->put(route('admin.settings.update'), $this->settingsPayload())
//             ->assertSessionHas('success');
//
//         $this->assertDatabaseCount('audit_logs', 0);
//     }
//
//     /**
//      * Every settings key, since the form posts all of them at once. Overrides
//      * are merged in so a test only states what it is changing.
//      */
//     private function settingsPayload(array $overrides = []): array
//     {
//         $keys = [
//             'bike_base_fee', 'bike_rate_per_km', 'bike_min_charge', 'bike_max_distance',
//             'car_base_fee', 'car_rate_per_km', 'car_min_charge', 'car_max_distance',
//             'pickup_base_fee', 'pickup_rate_per_km', 'pickup_min_charge', 'pickup_max_distance',
//             'fuel_adjustment', 'point_price_usd', 'low_balance_threshold',
//             'stuck_available_minutes', 'stuck_in_transit_minutes',
//             'otp_lifetime_hours', 'max_cancellations_before_lockout',
//             // What an order costs and what a driver pays.
//             'free_points_per_day', 'driver_subscription_usd', 'driver_subscription_days',
//         ];
//
//         $payload = [];
//
//         foreach ($keys as $key) {
//             $payload[$key] = \App\Models\Setting::get($key);
//         }
//
//         return array_merge($payload, $overrides);
//     }
// }
