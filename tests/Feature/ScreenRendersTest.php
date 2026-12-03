<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every screen in the application, rendered.
 *
 * A Blade error — a renamed variable, a component prop that no longer exists, a
 * route that was moved — only shows up when the view is actually compiled. This
 * walks every readable screen as the role that owns it, which is the cheapest
 * possible guard against the Phase 11 rewrite breaking a page nobody opened.
 */
class ScreenRendersTest extends TestCase
{
    use RefreshDatabase;

    public static function publicScreens(): array
    {
        return [
            'landing' => ['/'],
            'login' => ['/login'],
            'register' => ['/register'],
        ];
    }

    public static function shopScreens(): array
    {
        return [
            'dashboard' => ['/shop/dashboard'],
            'points' => ['/shop/points'],
            'orders' => ['/shop/orders'],
            'create order' => ['/shop/orders/create'],
            'order map' => ['/shop/orders/map'],
            'profile' => ['/shop/profile'],
            'change password' => ['/shop/change-password'],
        ];
    }

    public static function driverScreens(): array
    {
        return [
            'dashboard' => ['/delivery/dashboard'],
            'available orders map' => ['/delivery/map'],
            'route map' => ['/delivery/accepted-orders-map'],
            'order history' => ['/delivery/orders/my'],
            'earnings' => ['/delivery/earnings'],
            'settings' => ['/delivery/settings'],
            'change password' => ['/delivery/change-password'],
        ];
    }

    public static function adminScreens(): array
    {
        return [
            'overview' => ['/admin/dashboard'],
            'accounts' => ['/admin/accounts'],
            'drivers' => ['/admin/drivers'],
            'verification queue' => ['/admin/verification'],
            'cooldowns' => ['/admin/cooldowns'],
            'order search' => ['/admin/orders'],
            'points ledger' => ['/admin/points'],
            'payouts' => ['/admin/payouts'],
            'reports' => ['/admin/reports'],
            'settings' => ['/admin/settings'],
            'audit log' => ['/admin/audit'],
            'health' => ['/admin/system'],
            'profile' => ['/admin/profile'],
        ];
    }

    #[DataProvider('publicScreens')]
    #[Test]
    public function a_visitor_can_open_the_public_screens(string $url): void
    {
        $this->get($url)->assertOk();
    }

    #[DataProvider('shopScreens')]
    #[Test]
    public function a_shop_owner_can_open_their_screens(string $url): void
    {
        $this->actingAs($this->shopWithHistory())->get($url)->assertOk();
    }

    #[DataProvider('driverScreens')]
    #[Test]
    public function a_driver_can_open_their_screens(string $url): void
    {
        $driver = User::factory()->delivery()->create(['verified' => true]);
        $shop = Shop::factory()->create(['user_id' => User::factory()->shop()->create()->id]);

        Order::factory()->create([
            'shop_id' => $shop->id,
            'delivery_id' => $driver->id,
            'status' => 'delivered',
            'delivery_verified' => true,
            'delivery_verified_at' => now(),
        ]);

        $this->actingAs($driver)->get($url)->assertOk();
    }

    #[DataProvider('adminScreens')]
    #[Test]
    public function an_admin_can_open_their_screens(string $url): void
    {
        $this->shopWithHistory();

        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
    }

    #[Test]
    public function an_admin_can_open_every_detail_screen(): void
    {
        $owner = $this->shopWithHistory();
        $shop = $owner->shop;
        $order = $shop->orders()->first();
        $driver = User::factory()->delivery()->create();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/accounts/'.$shop->id)->assertOk();
        $this->actingAs($admin)->get('/admin/accounts/'.$shop->id.'/edit')->assertOk();
        $this->actingAs($admin)->get('/admin/accounts/'.$shop->id.'/ledger')->assertOk();
        $this->actingAs($admin)->get('/admin/drivers/'.$driver->id)->assertOk();
        $this->actingAs($admin)->get('/admin/drivers/'.$driver->id.'/edit')->assertOk();
        $this->actingAs($admin)->get('/admin/orders/'.$order->id)->assertOk();
    }

    #[Test]
    public function a_shop_owner_can_open_an_order_and_its_edit_form(): void
    {
        $owner = $this->shopWithHistory();
        $order = $owner->shop->orders()->where('status', 'available')->first();

        $this->actingAs($owner)->get('/shop/orders/'.$order->id)->assertOk();
        $this->actingAs($owner)->get('/shop/orders/'.$order->id.'/edit')->assertOk();
    }

    #[Test]
    public function a_driver_can_open_an_order_they_accepted(): void
    {
        $driver = User::factory()->delivery()->create(['verified' => true]);
        $shop = Shop::factory()->create(['user_id' => User::factory()->shop()->create()->id]);

        $order = Order::factory()->create([
            'shop_id' => $shop->id,
            'delivery_id' => $driver->id,
            'status' => 'pending',
            'qr_code' => 'ORDER-TEST',
        ]);

        $this->actingAs($driver)->get('/delivery/orders/'.$order->id)->assertOk();
    }

    /**
     * A shop with a location, a balance, a ledger and orders in several states —
     * enough that the screens render their populated form rather than their
     * empty state.
     */
    private function shopWithHistory(): User
    {
        $owner = User::factory()->shop()->create(['verified' => true]);
        $shop = Shop::factory()->create(['user_id' => $owner->id, 'is_verified' => true]);

        $shop->point_balance = 120;
        $shop->save();

        PointTransaction::create([
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'points' => 150,
            'balance_after' => 150,
            'reason' => PointTransaction::REASON_TOP_UP,
            'reference' => 'TEST-1',
        ]);

        foreach (['available', 'pending', 'in_transit', 'delivered'] as $index => $status) {
            $order = Order::factory()->create([
                'shop_id' => $shop->id,
                'delivery_id' => $status === 'available' ? null : User::factory()->delivery()->create()->id,
                'status' => $status,
                'qr_code' => $status === 'available' ? null : 'ORDER-'.$index,
                'qr_verified' => in_array($status, ['in_transit', 'delivered'], true),
                'qr_verified_at' => in_array($status, ['in_transit', 'delivered'], true) ? now()->subHour() : null,
                'delivery_verified' => $status === 'delivered',
                'delivery_verified_at' => $status === 'delivered' ? now() : null,
            ]);

            PointTransaction::create([
                'shop_id' => $shop->id,
                'user_id' => $owner->id,
                'order_id' => $order->id,
                'points' => -5,
                'balance_after' => 150 - (($index + 1) * 5),
                'reason' => PointTransaction::REASON_SPEND,
            ]);
        }

        return $owner->fresh();
    }
}
