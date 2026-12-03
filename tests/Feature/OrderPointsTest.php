<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\Shop;
use App\Models\User;
use App\Services\InsufficientPointsException;
use App\Services\PointsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Prepaid order points — the thing shops actually pay with.
 *
 * The rules being pinned here: a balance only moves by appending a ledger row,
 * it can never go below zero, a cancelled order gives its points back exactly
 * once, and the cached balance always agrees with the ledger.
 */
class OrderPointsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Shop $shop;

    private PointsService $points;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();

        $this->owner = User::factory()->shop()->create();
        $this->shop = Shop::factory()->withPoints(100)->create(['user_id' => $this->owner->id]);
        $this->points = app(PointsService::class);
    }

    #[Test]
    public function one_point_covers_one_dollar_of_delivery_fee_rounded_up(): void
    {
        // Rounding up is deliberate: part-dollars go the platform's way, and
        // that has to be stated rather than discovered.
        $this->assertSame(3, PointsService::costOf(3.00));
        $this->assertSame(4, PointsService::costOf(3.01));
        $this->assertSame(4, PointsService::costOf(3.99));
        $this->assertSame(1, PointsService::costOf(0.01));
    }

    #[Test]
    public function creating_an_order_charges_the_delivery_fee_in_points(): void
    {
        $this->createOrder();

        $order = Order::first();
        $expected = PointsService::costOf((float) $order->delivery_cost);

        $this->assertSame(100 - $expected, $this->shop->fresh()->point_balance);

        $this->assertDatabaseHas('point_transactions', [
            'shop_id' => $this->shop->id,
            'order_id' => $order->id,
            'points' => -$expected,
            'reason' => PointTransaction::REASON_SPEND,
        ]);
    }

    #[Test]
    public function a_shop_with_no_points_cannot_create_an_order(): void
    {
        $this->shop->point_balance = 0;
        $this->shop->save();

        $this->createOrder()->assertSessionHas('error');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, $this->shop->fresh()->point_balance);
    }

    #[Test]
    public function a_shop_that_cannot_cover_the_whole_fee_is_refused(): void
    {
        // A short bike delivery costs 3 points at the seeded prices.
        $this->shop->point_balance = 2;
        $this->shop->save();

        $response = $this->createOrder()->assertSessionHas('error');

        $this->assertStringContainsString('Top up', session('error'));
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(2, $this->shop->fresh()->point_balance, 'A refused order must not charge anything.');
    }

    #[Test]
    public function the_create_order_form_is_closed_to_a_shop_with_no_points(): void
    {
        $this->shop->point_balance = 0;
        $this->shop->save();

        $this->actingAs($this->owner)
            ->get('/shop/orders/create')
            ->assertRedirect(route('shop.dashboard'));
    }

    #[Test]
    public function cancelling_an_unpicked_order_returns_the_points(): void
    {
        $this->createOrder();

        $order = Order::first();
        $charged = PointsService::costOf((float) $order->delivery_cost);

        $this->actingAs($this->owner)
            ->post("/shop/orders/{$order->id}/cancel")
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(100, $this->shop->fresh()->point_balance, 'A cancelled order costs nothing.');

        $this->assertDatabaseHas('point_transactions', [
            'order_id' => $order->id,
            'points' => $charged,
            'reason' => PointTransaction::REASON_REFUND,
        ]);
    }

    #[Test]
    public function a_refund_cannot_be_paid_out_twice(): void
    {
        $this->createOrder();
        $order = Order::first();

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
    public function editing_an_order_charges_only_the_difference(): void
    {
        $this->createOrder();
        $order = Order::first();
        $balanceAfterCreate = $this->shop->fresh()->point_balance;
        $originalCost = PointsService::costOf((float) $order->delivery_cost);

        // Push the client further out: same vehicle, longer trip, bigger fee.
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
        $newCost = PointsService::costOf((float) $order->delivery_cost);
        $difference = $newCost - $originalCost;

        $this->assertGreaterThan(0, $difference, 'The longer trip should cost more.');
        $this->assertSame($balanceAfterCreate - $difference, $this->shop->fresh()->point_balance);

        // Two spend rows, the second for the difference only — never a second
        // full charge.
        $this->assertSame(2, PointTransaction::where('order_id', $order->id)
            ->where('reason', PointTransaction::REASON_SPEND)->count());
    }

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

    private function createOrder()
    {
        return $this->actingAs($this->owner)->post('/shop/orders', [
            'client_name' => 'John Anderson',
            'client_phone' => '71234567',
            'client_lat' => 33.9038,
            'client_lng' => 35.5118,
            'order_contents' => 'Coffee and pastries',
            'order_price' => 15.00,
            'vehicle_type' => 'bike',
        ]);
    }
}
