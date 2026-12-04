<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Three roles share one application. RoleMiddleware is the only thing keeping
 * them apart, so every boundary is asserted explicitly here: a shop owner must
 * never reach a driver's screens, and neither may reach the admin panel.
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function shopRoutes(): array
    {
        return [
            'dashboard' => ['/shop/dashboard'],
            'orders' => ['/shop/orders'],
            'create order' => ['/shop/orders/create'],
            'orders map' => ['/shop/orders/map'],
            'profile' => ['/shop/profile'],
            'points' => ['/shop/points'],
        ];
    }

    public static function deliveryRoutes(): array
    {
        return [
            'dashboard' => ['/delivery/dashboard'],
            'map' => ['/delivery/map'],
            'available orders' => ['/delivery/orders/available'],
            'my orders' => ['/delivery/orders/my'],
            'settings' => ['/delivery/settings'],
            'earnings' => ['/delivery/earnings'],
        ];
    }

    public static function adminRoutes(): array
    {
        return [
            'overview' => ['/admin/dashboard'],
            'accounts' => ['/admin/accounts'],
            'drivers' => ['/admin/drivers'],
            'verification' => ['/admin/verification'],
            'cooldowns' => ['/admin/cooldowns'],
            'order search' => ['/admin/orders'],
            'points ledger' => ['/admin/points'],
            'payouts' => ['/admin/payouts'],
            'reports' => ['/admin/reports'],
            'settings' => ['/admin/settings'],
            'audit log' => ['/admin/audit'],
            'health' => ['/admin/system'],
        ];
    }

    #[Test]
    public function a_shop_owner_can_reach_their_own_dashboard(): void
    {
        $user = User::factory()->shop()->create();
        Shop::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get('/shop/dashboard')->assertOk();
    }

    #[Test]
    public function a_driver_can_reach_their_own_dashboard(): void
    {
        $user = User::factory()->delivery()->create();

        $this->actingAs($user)->get('/delivery/dashboard')->assertOk();
    }

    #[Test]
    public function an_admin_can_reach_their_own_dashboard(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get('/admin/dashboard')->assertOk();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('deliveryRoutes')]
    #[Test]
    public function a_shop_owner_is_forbidden_from_driver_routes(string $route): void
    {
        $user = User::factory()->shop()->create();

        $this->actingAs($user)->get($route)->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminRoutes')]
    #[Test]
    public function a_shop_owner_is_forbidden_from_admin_routes(string $route): void
    {
        $user = User::factory()->shop()->create();

        $this->actingAs($user)->get($route)->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('shopRoutes')]
    #[Test]
    public function a_driver_is_forbidden_from_shop_routes(string $route): void
    {
        $user = User::factory()->delivery()->create();

        $this->actingAs($user)->get($route)->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminRoutes')]
    #[Test]
    public function a_driver_is_forbidden_from_admin_routes(string $route): void
    {
        $user = User::factory()->delivery()->create();

        $this->actingAs($user)->get($route)->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('shopRoutes')]
    #[Test]
    public function an_admin_is_forbidden_from_shop_routes(string $route): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get($route)->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('deliveryRoutes')]
    #[Test]
    public function an_admin_is_forbidden_from_driver_routes(string $route): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get($route)->assertForbidden();
    }
}
