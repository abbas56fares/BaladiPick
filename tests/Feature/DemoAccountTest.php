<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Phase 5 — exploring the app without registering.
 *
 * The whole arrangement rests on one guarantee: a demo account can read
 * everything and change nothing. If a write ever gets through, the shared
 * accounts end up broken for whoever looks next.
 */
class DemoAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
    }

    #[Test]
    public function a_visitor_can_sign_in_to_each_demo_role(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);

        foreach (['shop' => '/shop/dashboard', 'delivery' => '/delivery/dashboard', 'admin' => '/admin/dashboard'] as $role => $home) {
            $this->post("/demo/{$role}")->assertRedirect($home);
            $this->assertTrue(auth()->user()->isDemo());

            $this->post('/logout');
        }
    }

    #[Test]
    public function an_unknown_demo_role_is_not_routed(): void
    {
        $this->post('/demo/superuser')->assertNotFound();
    }

    #[Test]
    public function the_demo_login_explains_itself_when_the_accounts_are_missing(): void
    {
        // A fresh database with no demo seed: better a clear message than a
        // redirect to a login screen with no explanation.
        $this->post('/demo/shop')->assertSessionHas('error');
        $this->assertGuest();
    }

    #[Test]
    public function a_demo_shop_cannot_create_an_order(): void
    {
        $owner = $this->demoShopOwner();

        $this->actingAs($owner)->post('/shop/orders', [
            'client_name' => 'John Anderson',
            'client_phone' => '71234567',
            'client_lat' => 33.9038,
            'client_lng' => 35.5118,
            'order_contents' => 'Coffee',
            'order_price' => 15.00,
            'vehicle_type' => 'bike',
        ])->assertSessionHas('error');

        $this->assertDatabaseCount('orders', 0);
    }

    #[Test]
    public function a_demo_shop_can_still_read_everything(): void
    {
        $owner = $this->demoShopOwner();

        foreach (['/shop/dashboard', '/shop/orders', '/shop/points', '/shop/profile'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
    }

    #[Test]
    public function a_demo_driver_cannot_accept_an_order(): void
    {
        $driver = User::factory()->delivery('bike')->create(['is_demo' => true]);
        $shop = Shop::factory()->create(['user_id' => User::factory()->shop()->create()->id]);
        $order = Order::factory()->create(['shop_id' => $shop->id]);

        $this->actingAs($driver)
            ->post("/delivery/orders/{$order->id}/accept")
            ->assertSessionHas('error');

        $this->assertSame('available', $order->fresh()->status);
    }

    /*
     * Commented out with the route it drove.
     *
     * This asserted that a demo operator cannot top up a balance, which it
     * proved by posting to `admin.accounts.top-up` and expecting
     * `DemoReadOnly` to refuse it. That route is now commented out in
     * `routes/web.php` for every account, demo or not, so there is nothing
     * left for the guard to refuse — see
     * `SecurityHardeningTest::the_admin_write_routes_are_not_published`,
     * which asserts the stronger thing that replaced it.
     *
     * The guard itself is still covered: a demo shop cannot create an order
     * and a demo driver cannot accept one, both above.
     */
    // #[Test]
    // public function a_demo_operator_cannot_move_points(): void
    // {
    // // Admin routes are read-only for a demo account because the guard sits
    // // on the route group, not on individual actions.
    // $admin = User::factory()->admin()->create(['is_demo' => true]);
    // $shop = Shop::factory()->withPoints(10)->create([
    // 'user_id' => User::factory()->shop()->create()->id,
    // ]);
    //
    // $this->actingAs($admin)
    // ->post(route('admin.accounts.top-up', $shop), [
    // 'points' => 500,
    // 'reference' => 'FAKE',
    // 'operator_password' => 'password',
    // ])
    // ->assertSessionHas('error');
    //
    // $this->assertSame(10, $shop->fresh()->point_balance);
    // $this->assertDatabaseCount('point_transactions', 0);
    // }

    #[Test]
    public function a_demo_account_can_always_sign_out(): void
    {
        // Every other write is blocked, so logging out has to be the exception
        // or a visitor would be stuck in the demo.
        $owner = $this->demoShopOwner();

        $this->actingAs($owner)->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test]
    public function a_real_account_is_not_affected_by_the_guard(): void
    {
        $owner = User::factory()->shop()->create();
        Shop::factory()->withPoints(100)->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->post('/shop/orders', [
            'client_name' => 'John Anderson',
            'client_phone' => '71234567',
            'client_lat' => 33.9038,
            'client_lng' => 35.5118,
            'order_contents' => 'Coffee',
            'order_price' => 15.00,
            'vehicle_type' => 'bike',
        ])->assertSessionHas('success');

        $this->assertDatabaseCount('orders', 1);
    }

    #[Test]
    public function the_demo_reset_command_restores_the_accounts(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);

        $shop = Shop::whereHas('user', fn ($q) => $q->where('is_demo', true))->firstOrFail();
        $shop->point_balance = 3;
        $shop->save();

        $this->artisan('demo:reset')->assertSuccessful();

        $this->assertGreaterThan(3, $shop->fresh()->point_balance, 'The balance is restored to something usable.');
    }

    private function demoShopOwner(): User
    {
        $owner = User::factory()->shop()->create(['is_demo' => true]);
        Shop::factory()->withPoints(100)->create(['user_id' => $owner->id]);

        return $owner->fresh();
    }
}
