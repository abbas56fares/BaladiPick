<?php

namespace Tests\Feature;

use App\Models\DriverSubscription;
use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use App\Services\DriverSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The $10 a month a driver pays to keep accepting orders.
 *
 * This replaced a settlement that no longer exists: the delivery fee is cash
 * the client hands the driver, so the platform does not owe them anything and
 * cannot take a cut of it. The subscription is what the driver pays instead.
 *
 * The two rules worth pinning hardest: the clock starts at verification, not
 * registration, so the wait for an operator costs the driver nothing; and an
 * unpaid fee blocks new work without touching `verified`, so paying up does not
 * force a second identity check.
 */
class DriverSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private DriverSubscriptionService $subscriptions;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();

        $this->subscriptions = app(DriverSubscriptionService::class);
        $this->operator = User::factory()->admin()->create();
    }

    #[Test]
    public function the_shipped_settings_price_the_monthly_fee(): void
    {
        $this->assertSame(10.0, $this->subscriptions->monthlyFee());
        $this->assertSame(30, $this->subscriptions->periodDays());
    }

    // --- When the clock starts --------------------------------------------

    #[Test]
    public function an_unverified_driver_owes_nothing(): void
    {
        $driver = User::factory()->delivery()->pendingApproval()->create();

        $this->assertNull($driver->subscription_due_at);
        $this->assertNull($this->subscriptions->daysUntilDue($driver));
        $this->assertFalse($this->subscriptions->isOverdue($driver));
    }

    /*
     * Driven through the service, not through `admin.drivers.verify`.
     *
     * `AdminAccountsController::verifyDriver()` is what calls `start()` in
     * production, but its route is commented out while the admin area is
     * published read-only — see the header in `routes/web.php`. The rule being
     * pinned is the service's either way: the clock starts thirty days out, and
     * starting it twice does not hand out a second free month.
     */
    #[Test]
    public function verifying_a_driver_starts_the_first_period_thirty_days_out(): void
    {
        $driver = User::factory()->delivery()->pendingApproval()->create();

        $driver->update(['verified' => true]);
        $this->subscriptions->start($driver);

        $driver->refresh();

        $this->assertNotNull($driver->subscription_due_at);
        $this->assertSame(30, $this->subscriptions->daysUntilDue($driver));
    }

    #[Test]
    public function starting_a_subscription_twice_does_not_grant_a_second_free_month(): void
    {
        $driver = User::factory()->delivery()->pendingApproval()->create();

        $this->subscriptions->start($driver);
        $firstDueAt = $driver->fresh()->subscription_due_at;

        $this->travel(5)->days();
        $this->subscriptions->start($driver->fresh());

        $this->assertTrue($firstDueAt->equalTo($driver->fresh()->subscription_due_at));
    }

    // --- Falling behind ---------------------------------------------------

    #[Test]
    public function the_nightly_command_blocks_a_driver_past_their_due_date(): void
    {
        $driver = User::factory()->delivery()->subscriptionDueIn(-1)->create();

        $this->artisan('drivers:enforce-subscriptions')->assertSuccessful();

        $driver->refresh();

        $this->assertTrue($driver->subscriptionBlocked());
        $this->assertTrue($driver->verified, 'An unpaid fee must not undo the identity check.');
    }

    #[Test]
    public function the_nightly_command_leaves_a_driver_who_is_up_to_date_alone(): void
    {
        $driver = User::factory()->delivery()->subscriptionDueIn(12)->create();

        $this->artisan('drivers:enforce-subscriptions')->assertSuccessful();

        $this->assertFalse($driver->fresh()->subscriptionBlocked());
    }

    #[Test]
    public function the_nightly_command_leaves_a_driver_who_was_never_verified_alone(): void
    {
        $driver = User::factory()->delivery()->pendingApproval()->create();

        $this->artisan('drivers:enforce-subscriptions')->assertSuccessful();

        $this->assertFalse($driver->fresh()->subscriptionBlocked());
    }

    #[Test]
    public function the_nightly_command_leaves_the_demo_driver_alone(): void
    {
        // The public demo exists to be looked at; blocking it breaks the tour.
        $driver = User::factory()->delivery()->subscriptionDueIn(-10)->create(['is_demo' => true]);

        $this->artisan('drivers:enforce-subscriptions')->assertSuccessful();

        $this->assertFalse($driver->fresh()->subscriptionBlocked());
    }

    #[Test]
    public function a_blocked_driver_is_told_why(): void
    {
        $driver = User::factory()->delivery()->subscriptionDueIn(-1)->create();

        $this->artisan('drivers:enforce-subscriptions');

        $this->assertDatabaseHas('notifications', [
            'receiver_id' => $driver->id,
            'sender_id' => null,
            'type' => 'system',
            'title' => 'Monthly fee overdue',
        ]);
    }

    #[Test]
    public function a_dry_run_changes_nothing(): void
    {
        $driver = User::factory()->delivery()->subscriptionDueIn(-1)->create();

        $this->artisan('drivers:enforce-subscriptions', ['--dry-run' => true])->assertSuccessful();

        $this->assertFalse($driver->fresh()->subscriptionBlocked());
        $this->assertDatabaseCount('notifications', 0);
    }

    #[Test]
    public function the_command_does_not_block_the_same_driver_twice(): void
    {
        $driver = User::factory()->delivery()->subscriptionDueIn(-1)->create();

        $this->artisan('drivers:enforce-subscriptions');
        $blockedAt = $driver->fresh()->subscription_disabled_at;

        $this->travel(2)->days();
        $this->artisan('drivers:enforce-subscriptions');

        $this->assertTrue($blockedAt->equalTo($driver->fresh()->subscription_disabled_at));
        $this->assertDatabaseCount('notifications', 1);
    }

    // --- What being blocked costs -----------------------------------------

    #[Test]
    public function a_blocked_driver_cannot_accept_an_order(): void
    {
        $driver = User::factory()->delivery()->subscriptionBlocked()->create();
        $order = Order::factory()->create(['shop_id' => Shop::factory()->create()->id, 'vehicle_type' => 'bike']);

        $this->actingAs($driver)
            ->post("/delivery/orders/{$order->id}/accept")
            ->assertSessionHas('error');

        $this->assertSame('available', $order->fresh()->status);
    }

    #[Test]
    public function a_driver_who_is_up_to_date_can_still_accept(): void
    {
        $driver = User::factory()->delivery()->subscriptionDueIn(10)->create();
        $order = Order::factory()->create(['shop_id' => Shop::factory()->create()->id, 'vehicle_type' => 'bike']);

        $this->actingAs($driver)->post("/delivery/orders/{$order->id}/accept");

        $this->assertSame('pending', $order->fresh()->status);
    }

    #[Test]
    public function a_blocked_driver_keeps_the_orders_they_already_hold(): void
    {
        /*
         * Being behind on the fee stops new work, not work in progress — an
         * order already collected still has a client waiting for it.
         */
        $driver = User::factory()->delivery()->subscriptionDueIn(-1)->create();
        $order = Order::factory()->inTransit($driver)->create(['shop_id' => Shop::factory()->create()->id]);

        $this->artisan('drivers:enforce-subscriptions');

        $this->actingAs($driver)->get("/delivery/orders/{$order->id}")->assertOk();
        $this->assertSame('in_transit', $order->fresh()->status);
    }

    // --- Paying -----------------------------------------------------------

    #[Test]
    public function a_recorded_payment_covers_one_period_and_moves_the_due_date(): void
    {
        $driver = User::factory()->delivery()->subscriptionDueIn(4)->create();
        $dueBefore = $driver->subscription_due_at;

        $subscription = $this->subscriptions->recordPayment($driver, $this->operator, 'WHISH-001');

        $this->assertSame('10.00', $subscription->amount);
        $this->assertSame($this->operator->id, $subscription->recorded_by);
        $this->assertSame('WHISH-001', $subscription->reference);

        // Paying early keeps the time already held: the new period starts where
        // the old one ended, not today.
        $this->assertSame($dueBefore->toDateString(), $subscription->period_start->toDateString());
        $this->assertSame(
            $dueBefore->copy()->addDays(30)->toDateString(),
            $subscription->period_end->toDateString()
        );
        $this->assertSame(
            $subscription->period_end->toDateString(),
            $driver->fresh()->subscription_due_at->toDateString()
        );
    }

    #[Test]
    public function paying_late_starts_the_period_today_rather_than_in_the_past(): void
    {
        // Otherwise a driver three weeks late would buy a month that was
        // already three weeks spent.
        $driver = User::factory()->delivery()->subscriptionDueIn(-21)->create();

        $subscription = $this->subscriptions->recordPayment($driver, $this->operator, 'WHISH-002');

        $this->assertSame(now()->toDateString(), $subscription->period_start->toDateString());
        $this->assertSame(30, $this->subscriptions->daysUntilDue($driver->fresh()));
    }

    #[Test]
    public function paying_lifts_the_block_without_touching_verification(): void
    {
        $driver = User::factory()->delivery()->subscriptionBlocked()->create();

        $this->subscriptions->recordPayment($driver, $this->operator, 'WHISH-003');

        $driver->refresh();

        $this->assertFalse($driver->subscriptionBlocked());
        $this->assertTrue($driver->verified, 'Paying must not require a second identity check.');
    }

    /*
     * Commented out with the route they drove.
     *
     * These three covered `admin.drivers.record-payment` — the operator screen,
     * its mandatory payment reference, and the `password.confirm`
     * re-authentication. That route is commented out in `routes/web.php` along
     * with every other admin write, so `route()` has nothing to resolve.
     *
     * `AdminAccountsController::recordSubscriptionPayment()` is still there and
     * still validated; only its route is withheld. Uncomment the route and
     * these together. What the payment itself does is covered above, through
     * the service.
     */
    // #[Test]
    // public function the_operator_can_record_a_payment_through_the_admin_screen(): void
    // {
    //     $driver = User::factory()->delivery()->subscriptionBlocked()->create();
    //
    //     $this->actingAs($this->operator)
    //         ->post("/admin/drivers/{$driver->id}/record-payment", [
    //             'reference' => 'WHISH-004',
    //             'operator_password' => 'password',
    //         ])->assertSessionHas('success');
    //
    //     $this->assertFalse($driver->fresh()->subscriptionBlocked());
    //     $this->assertDatabaseHas('driver_subscriptions', [
    //         'user_id' => $driver->id,
    //         'reference' => 'WHISH-004',
    //     ]);
    // }
    //
    // #[Test]
    // public function recording_a_payment_needs_the_operators_password(): void
    // {
    //     $driver = User::factory()->delivery()->subscriptionBlocked()->create();
    //
    //     $this->actingAs($this->operator)
    //         ->post("/admin/drivers/{$driver->id}/record-payment", ['reference' => 'WHISH-005'])
    //         ->assertSessionHas('error');
    //
    //     $this->assertTrue($driver->fresh()->subscriptionBlocked());
    //     $this->assertDatabaseCount('driver_subscriptions', 0);
    // }
    //
    // #[Test]
    // public function a_payment_must_carry_a_reference(): void
    // {
    //     $driver = User::factory()->delivery()->subscriptionDueIn(2)->create();
    //
    //     $this->actingAs($this->operator)
    //         ->post("/admin/drivers/{$driver->id}/record-payment", ['operator_password' => 'password'])
    //         ->assertSessionHasErrors('reference');
    //
    //     $this->assertDatabaseCount('driver_subscriptions', 0);
    // }

    #[Test]
    public function the_ledger_is_append_only_across_several_months(): void
    {
        $driver = User::factory()->delivery()->subscriptionDueIn(1)->create();

        $this->subscriptions->recordPayment($driver, $this->operator, 'M-1');
        $this->subscriptions->recordPayment($driver, $this->operator, 'M-2');
        $this->subscriptions->recordPayment($driver, $this->operator, 'M-3');

        $rows = DriverSubscription::where('user_id', $driver->id)->orderBy('id')->get();

        $this->assertCount(3, $rows);
        $this->assertSame(30.0, $this->subscriptions->totalPaid($driver));

        // Each period picks up where the last one left off — no gaps, no
        // overlaps, and the cached due date is the last period's end.
        $this->assertSame($rows[0]->period_end->toDateString(), $rows[1]->period_start->toDateString());
        $this->assertSame($rows[1]->period_end->toDateString(), $rows[2]->period_start->toDateString());
        $this->assertSame($rows[2]->period_end->toDateString(), $driver->fresh()->subscription_due_at->toDateString());
    }

    #[Test]
    public function a_shop_owner_has_no_subscription(): void
    {
        $owner = User::factory()->shop()->create();

        $this->expectException(\RuntimeException::class);

        $this->subscriptions->recordPayment($owner, $this->operator, 'WRONG-ROLE');
    }
}
