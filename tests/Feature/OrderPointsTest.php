<?php

namespace Tests\Feature;

use App\Models\FreePointUse;
use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\Shop;
use App\Models\User;
use App\Services\FreePointAllowance;
use App\Services\InsufficientPointsException;
use App\Services\PointsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a shop pays to place an order.
 *
 * One order costs one point, whatever it is worth and however far it goes — the
 * delivery fee is cash the client hands the driver and never touches a balance.
 * On top of that every shop gets ten free orders a day, as an allowance that
 * resets rather than a balance that accumulates.
 *
 * The invariants pinned here: the free allowance is spent before a point is, it
 * cannot be banked across days, a balance only moves by appending a ledger row,
 * it can never go below zero, and a cancelled order gives back exactly what it
 * took — exactly once.
 */
class OrderPointsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private PointsService $points;

    private FreePointAllowance $allowance;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();

        $this->owner = User::factory()->shop()->create();
        $this->shop = Shop::factory()->withPoints(100)->create(['user_id' => $this->owner->id]);
        $this->points = app(PointsService::class);
        $this->allowance = app(FreePointAllowance::class);
    }

    // --- The daily free allowance -----------------------------------------

    #[Test]
    public function an_order_takes_a_free_order_before_it_takes_a_point(): void
    {
        $this->createOrder()->assertSessionHas('success');

        $order = Order::firstOrFail();

        $this->assertSame(100, $this->shop->fresh()->point_balance, 'A free order must not touch the balance.');
        $this->assertDatabaseCount('point_transactions', 0);

        $this->assertDatabaseHas('free_point_uses', [
            'shop_id' => $this->shop->id,
            'order_id' => $order->id,
            'refunded_at' => null,
        ]);
    }

    #[Test]
    public function a_shop_gets_ten_free_orders_a_day_and_the_eleventh_costs_a_point(): void
    {
        $this->assertSame(10, $this->allowance->dailyLimit());

        for ($i = 1; $i <= 10; $i++) {
            $this->createOrder()->assertSessionHas('success');
        }

        $this->assertSame(0, $this->allowance->remainingToday($this->shop->fresh()));
        $this->assertSame(100, $this->shop->fresh()->point_balance);
        $this->assertDatabaseCount('free_point_uses', 10);

        // The eleventh falls through to the balance.
        $this->createOrder()->assertSessionHas('success');

        $this->assertSame(99, $this->shop->fresh()->point_balance);
        $this->assertDatabaseCount('free_point_uses', 10);
        $this->assertDatabaseCount('point_transactions', 1);
    }

    #[Test]
    public function unused_free_orders_are_not_carried_into_the_next_day(): void
    {
        // Five used yesterday, five unused. Tomorrow is still ten, not fifteen:
        // a free tier that accumulated could be banked for a fortnight and
        // spent in an afternoon, which is the whole reason it is an allowance.
        FreePointUse::factory()->count(5)->create([
            'shop_id' => $this->shop->id,
            'used_on' => now()->subDay()->toDateString(),
        ]);

        $this->assertSame(0, $this->allowance->usedToday($this->shop));
        $this->assertSame(10, $this->allowance->remainingToday($this->shop));
    }

    #[Test]
    public function the_day_is_measured_in_the_shop_owners_timezone(): void
    {
        /*
         * The allowance resets at the shop's midnight, not UTC's. A shop in
         * Beirut placing an order at 01:00 local is on a new day even though
         * UTC still calls it yesterday — so a use stamped with the UTC date
         * would be counted against the wrong day's ten.
         */
        $owner = User::factory()->shop()->inTimezone('Asia/Beirut')->create();
        $shop = Shop::factory()->withPoints(100)->create(['user_id' => $owner->id]);

        $this->travelTo('2026-12-07 23:30:00');          // 01:30 on the 8th in Beirut
        $this->actingAs($owner);

        config(['app.timezone' => 'Asia/Beirut']);
        date_default_timezone_set('Asia/Beirut');

        $use = $this->allowance->consume($shop, Order::factory()->create(['shop_id' => $shop->id]));

        $this->assertSame('2026-12-08', $use->used_on->toDateString());
        $this->assertSame(1, $this->allowance->usedToday($shop));

        date_default_timezone_set('UTC');
    }

    #[Test]
    public function cancelling_a_free_order_returns_the_free_order(): void
    {
        $this->createOrder();
        $order = Order::firstOrFail();

        $this->assertSame(9, $this->allowance->remainingToday($this->shop));

        $this->actingAs($this->owner)
            ->post("/shop/orders/{$order->id}/cancel")
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(10, $this->allowance->remainingToday($this->shop), 'The free order comes back.');

        // Marked, not deleted — what happened stays legible, exactly as a
        // refunded point stays in the ledger as an opposing row.
        $this->assertNotNull(FreePointUse::firstOrFail()->refunded_at);
        // A free order has no point to refund.
        $this->assertDatabaseCount('point_transactions', 0);
    }

    #[Test]
    public function a_free_order_cannot_be_returned_twice(): void
    {
        $this->createOrder();
        $order = Order::firstOrFail();

        $this->actingAs($this->owner)->post("/shop/orders/{$order->id}/cancel");
        $this->actingAs($this->owner)->post("/shop/orders/{$order->id}/cancel");

        $this->assertSame(10, $this->allowance->remainingToday($this->shop));
        $this->assertDatabaseCount('free_point_uses', 1);
    }

    #[Test]
    public function a_shop_with_no_points_can_still_use_its_free_orders(): void
    {
        $this->shop->point_balance = 0;
        $this->shop->save();

        $this->actingAs($this->owner)->get('/shop/orders/create')->assertOk();

        $this->createOrder()->assertSessionHas('success');

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(0, $this->shop->fresh()->point_balance);
    }

    // --- One point per order ----------------------------------------------

    #[Test]
    public function one_order_costs_one_point_whatever_it_is_worth(): void
    {
        $this->assertSame(1, PointsService::perOrder());
    }

    #[Test]
    public function a_long_order_costs_the_same_as_a_short_one(): void
    {
        $this->exhaustTodaysFreeOrders();

        // A point used to be a dollar of delivery fee, so this trip would have
        // cost more than the short one below. It does not any more.
        $this->createOrder(['client_lat' => 33.9538, 'client_lng' => 35.5618]);
        $this->assertSame(99, $this->shop->fresh()->point_balance);

        $this->createOrder();
        $this->assertSame(98, $this->shop->fresh()->point_balance);

        $this->assertSame(
            [-1, -1],
            PointTransaction::where('reason', PointTransaction::REASON_SPEND)->pluck('points')->all()
        );
    }

    #[Test]
    public function creating_a_paid_order_writes_one_spend_row(): void
    {
        $this->exhaustTodaysFreeOrders();
        $this->createOrder();

        $order = $this->lastOrder();

        $this->assertSame(99, $this->shop->fresh()->point_balance);
        $this->assertDatabaseHas('point_transactions', [
            'shop_id' => $this->shop->id,
            'order_id' => $order->id,
            'points' => -1,
            'reason' => PointTransaction::REASON_SPEND,
        ]);
    }

    #[Test]
    public function a_shop_with_no_free_orders_and_no_points_cannot_create_an_order(): void
    {
        $this->exhaustTodaysFreeOrders();
        $this->shop->point_balance = 0;
        $this->shop->save();

        // The helper above made ten orders of its own to hold the free uses,
        // so what matters is that this request added none.
        $before = Order::count();

        $this->createOrder()->assertSessionHas('error');

        $this->assertSame($before, Order::count());
        $this->assertSame(0, $this->shop->fresh()->point_balance);
    }

    #[Test]
    public function the_create_order_form_is_closed_to_a_shop_with_neither(): void
    {
        $this->exhaustTodaysFreeOrders();
        $this->shop->point_balance = 0;
        $this->shop->save();

        $this->actingAs($this->owner)
            ->get('/shop/orders/create')
            ->assertRedirect(route('shop.dashboard'));
    }

    #[Test]
    public function cancelling_an_unpicked_paid_order_returns_the_point(): void
    {
        $this->exhaustTodaysFreeOrders();
        $this->createOrder();
        $order = $this->lastOrder();

        $this->actingAs($this->owner)
            ->post("/shop/orders/{$order->id}/cancel")
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(100, $this->shop->fresh()->point_balance, 'A cancelled order costs nothing.');

        $this->assertDatabaseHas('point_transactions', [
            'order_id' => $order->id,
            'points' => 1,
            'reason' => PointTransaction::REASON_REFUND,
        ]);
    }

    #[Test]
    public function a_refund_cannot_be_paid_out_twice(): void
    {
        $this->exhaustTodaysFreeOrders();
        $this->createOrder();
        $order = $this->lastOrder();

        $this->actingAs($this->owner)->post("/shop/orders/{$order->id}/cancel");

        // Nothing is outstanding on the order any more, so a second attempt has
        // nothing to return — which is what stops a double refund.
        $this->assertSame(0, $this->points->refundableFor($order));

        $this->actingAs($this->owner)->post("/shop/orders/{$order->id}/cancel");

        $this->assertSame(100, $this->shop->fresh()->point_balance);
        $this->assertSame(1, PointTransaction::where('order_id', $order->id)
            ->where('reason', PointTransaction::REASON_REFUND)->count());
    }

    #[Test]
    public function editing_an_order_does_not_change_what_it_cost(): void
    {
        $this->exhaustTodaysFreeOrders();
        $this->createOrder();
        $order = $this->lastOrder();

        $balanceAfterCreate = $this->shop->fresh()->point_balance;
        $feeAfterCreate = (float) $order->delivery_cost;

        // Push the client further out: same vehicle, longer trip, bigger cash
        // fee for the driver — and the same one point for the shop.
        $this->actingAs($this->owner)->put("/shop/orders/{$order->id}", [
            'client_name' => 'John Anderson',
            'client_phone' => '71234567',
            'client_lat' => 33.9538,
            'client_lng' => 35.5618,
            'order_contents' => 'Coffee',
            'order_price' => 15.00,
            'vehicle_type' => 'bike',
        ])->assertSessionHas('success');

        $order->refresh();

        $this->assertGreaterThan($feeAfterCreate, (float) $order->delivery_cost, 'The longer trip should cost the client more.');
        $this->assertSame($balanceAfterCreate, $this->shop->fresh()->point_balance);

        $this->assertSame(1, PointTransaction::where('order_id', $order->id)->count(),
            'Editing must not write a second charge or a correction.');
    }

    // --- Ledger invariants ------------------------------------------------

    #[Test]
    public function a_balance_can_never_go_below_zero(): void
    {
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);

        $this->expectException(InsufficientPointsException::class);

        $this->points->spend($this->shop, 101, $order, $this->owner);
    }

    #[Test]
    public function a_refused_spend_leaves_no_trace(): void
    {
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);

        try {
            $this->points->spend($this->shop, 101, $order, $this->owner);
        } catch (InsufficientPointsException) {
            // Expected; what matters is what was left behind.
        }

        $this->assertSame(100, $this->shop->fresh()->point_balance);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    #[Test]
    public function every_ledger_row_records_the_balance_it_produced(): void
    {
        $this->points->topUp($this->shop, 50, $this->owner, 'OMT-1');
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);
        $this->points->spend($this->shop, 20, $order, $this->owner);
        $this->points->refund($this->shop, 5, $order, $this->owner);

        $rows = PointTransaction::orderBy('id')->get();

        $this->assertSame([150, 130, 135], $rows->pluck('balance_after')->all());
        $this->assertSame(135, $this->shop->fresh()->point_balance);
    }

    #[Test]
    public function the_cached_balance_always_agrees_with_the_ledger(): void
    {
        $this->points->topUp($this->shop, 75, $this->owner, 'OMT-2');
        $order = Order::factory()->create(['shop_id' => $this->shop->id]);
        $this->points->spend($this->shop, 30, $order, $this->owner);

        $shop = $this->shop->fresh();

        // The opening 100 was set directly in the factory rather than written
        // as a row, so the ledger is measured against the movements since.
        $this->assertSame(45, $this->points->recompute($shop));
        $this->assertSame(145, $shop->point_balance);
    }

    #[Test]
    public function an_adjustment_needs_a_reason(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->points->adjust($this->shop, 10, '   ', $this->owner);
    }

    /**
     * Use up today's free orders, so that the next one is charged.
     *
     * Written straight to the table rather than by placing ten orders: these
     * tests are about the point that gets charged afterwards, and ten HTTP
     * round trips per test to arrange it is slow and says nothing.
     */
    /** The order the last request placed, not one the helper below created. */
    private function lastOrder(): Order
    {
        return Order::latest('id')->firstOrFail();
    }

    private function exhaustTodaysFreeOrders(): void
    {
        FreePointUse::factory()->count($this->allowance->dailyLimit())->create([
            'shop_id' => $this->shop->id,
            'used_on' => now()->toDateString(),
        ]);
    }

    private function createOrder(array $overrides = [])
    {
        return $this->actingAs($this->owner)->post('/shop/orders', array_merge([
            'client_name' => 'John Anderson',
            'client_phone' => '71234567',
            'client_lat' => 33.9038,
            'client_lng' => 35.5118,
            'order_contents' => 'Coffee and pastries',
            'order_price' => 15.00,
            'vehicle_type' => 'bike',
        ], $overrides));
    }
}
