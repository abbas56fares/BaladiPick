<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Phase 2b and Phase 6 — the holes that were closed, pinned so they stay
 * closed.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('login:ip:127.0.0.1');
    }

    protected function tearDown(): void
    {
        RateLimiter::clear('login:ip:127.0.0.1');

        parent::tearDown();
    }

    // --- Identity documents ----------------------------------------------

    #[Test]
    public function an_identity_document_cannot_be_read_by_another_account(): void
    {
        Storage::fake('local');

        $owner = User::factory()->shop()->create(['id_document_path' => 'id_documents/owner.jpg']);
        Storage::disk('local')->put('id_documents/owner.jpg', 'not-really-an-image');

        $stranger = User::factory()->shop()->create();

        $this->actingAs($stranger)->get(route('documents.show', $owner))->assertForbidden();
    }

    #[Test]
    public function an_account_can_read_its_own_document_and_an_admin_can_read_any(): void
    {
        Storage::fake('local');

        $owner = User::factory()->shop()->create(['id_document_path' => 'id_documents/owner.jpg']);
        Storage::disk('local')->put('id_documents/owner.jpg', 'not-really-an-image');

        $this->actingAs($owner)->get(route('documents.show', $owner))->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get(route('documents.show', $owner))->assertOk();
    }

    #[Test]
    public function the_document_route_cannot_be_used_to_read_arbitrary_files(): void
    {
        /*
         * The route this replaced took a free-form path and handed it to
         * storage_path() with no authentication, so `..` segments walked out of
         * the storage directory. Documents are now addressed by account id, so
         * there is no path to traverse — a traversal attempt is simply not a
         * route.
         */
        $this->actingAs(User::factory()->admin()->create())
            ->get('/documents/../../.env')
            ->assertNotFound();

        $this->actingAs(User::factory()->admin()->create())
            ->get('/documents/..%2F..%2F.env')
            ->assertNotFound();
    }

    #[Test]
    public function the_document_route_needs_a_signed_in_account(): void
    {
        $owner = User::factory()->shop()->create(['id_document_path' => 'id_documents/owner.jpg']);

        $this->get(route('documents.show', $owner))->assertRedirect('/login');
    }

    #[Test]
    public function an_account_with_no_document_returns_not_found_rather_than_an_error(): void
    {
        $owner = User::factory()->shop()->create(['id_document_path' => null]);

        $this->actingAs($owner)->get(route('documents.show', $owner))->assertNotFound();
    }

    // --- Rate limiting ----------------------------------------------------

    #[Test]
    public function password_guessing_is_throttled(): void
    {
        $user = User::factory()->shop()->create();

        // Five attempts a minute per address and per email. The sixth is turned
        // away before it reaches the password check.
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors('email');
        }

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'Too many sign-in attempts',
            session('errors')->first('email'),
            'The refusal should say what happened and when to try again.'
        );
    }

    #[Test]
    public function a_successful_login_clears_the_throttle(): void
    {
        $user = User::factory()->shop()->create(['password' => bcrypt('password123')]);

        // Four wrong attempts, then the right one: the counter is cleared, so a
        // legitimate user who mistyped a few times is not locked out.
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertRedirect(route('shop.dashboard'));

        $this->post('/logout');

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
    }

    #[Test]
    public function the_handover_endpoints_are_throttled(): void
    {
        $driver = User::factory()->delivery('bike')->create();
        $shop = \App\Models\Shop::factory()->create([
            'user_id' => User::factory()->shop()->create()->id,
        ]);
        $order = \App\Models\Order::factory()->inTransit($driver, '654321')->create(['shop_id' => $shop->id]);

        // Six digits is a million possibilities; six attempts a minute never
        // gets anywhere near it.
        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->actingAs($driver)->post("/delivery/orders/{$order->id}/verify-otp", ['otp' => '000000']);
        }

        $this->actingAs($driver)
            ->post("/delivery/orders/{$order->id}/verify-otp", ['otp' => '000000'])
            ->assertStatus(429);

        $this->assertSame('in_transit', $order->fresh()->status);
    }

    // --- Uploads ----------------------------------------------------------

    /*
     * The upload checks moved rather than disappeared.
     *
     * The identity document is no longer part of `POST /register`: it is taken
     * on the third step of registration, once the email address has been
     * proven, so a bot cannot put a 4 MB file on disk by inventing an address.
     * The mime check, the size ceiling and the private-disk assertion now live
     * with the rest of that flow, in
     * `tests/Feature/RegistrationVerificationTest.php`:
     *
     *   - the_document_step_still_rejects_a_file_that_is_not_an_image
     *   - the_document_step_still_rejects_an_oversized_image
     *   - the_identity_document_is_stored_off_the_public_disk
     */

    // --- The published admin area -----------------------------------------

    #[Test]
    public function the_admin_write_routes_are_not_published(): void
    {
        /*
         * The deployment publishes the admin area read-only. The operator
         * actions are the ones with consequences — moving a balance, verifying
         * an account, closing one, changing a price — so rather than relying on
         * `auth`, `role:admin` and `DemoReadOnly` all holding, those routes are
         * commented out in `routes/web.php` and do not exist at all.
         *
         * Asserted by name: a route resurrected by accident is exactly the kind
         * of change that should fail here rather than ship.
         */
        $commented = [
            'admin.profile.update',
            'admin.accounts.update',
            'admin.accounts.verify',
            'admin.accounts.disable',
            'admin.accounts.notify',
            'admin.accounts.reset-password',
            'admin.accounts.close',
            'admin.accounts.top-up',
            'admin.accounts.adjust',
            'admin.drivers.update',
            'admin.drivers.verify',
            'admin.drivers.disable',
            'admin.drivers.notify',
            'admin.drivers.reset-password',
            'admin.drivers.release-cooldown',
            'admin.drivers.record-payment',
            'admin.orders.cancel',
            'admin.payouts.store',
            'admin.settings.update',
        ];

        foreach ($commented as $name) {
            $this->assertFalse(
                \Illuminate\Support\Facades\Route::has($name),
                "The admin write route [{$name}] is published. It is meant to stay commented out "
                .'in routes/web.php while the admin area is read-only.'
            );
        }
    }

    #[Test]
    public function an_admin_write_url_is_not_found_even_for_the_operator(): void
    {
        $admin = User::factory()->admin()->create();
        $shop = \App\Models\Shop::factory()->withPoints(10)->create([
            'user_id' => User::factory()->shop()->create()->id,
        ]);

        // 404, not 403: there is no route, so nothing even reaches the guards.
        $this->actingAs($admin)
            ->post("/admin/accounts/{$shop->id}/top-up", ['points' => 500, 'reference' => 'FAKE'])
            ->assertNotFound();

        $this->assertSame(10, $shop->fresh()->point_balance);
    }

    #[Test]
    public function every_admin_screen_is_still_readable(): void
    {
        // The point of commenting only the writes: the demo tour has to survive.
        $admin = User::factory()->admin()->create();

        foreach (['/admin/dashboard', '/admin/accounts', '/admin/drivers', '/admin/points',
            '/admin/verification', '/admin/cooldowns', '/admin/orders', '/admin/payouts',
            '/admin/reports', '/admin/settings', '/admin/audit', '/admin/system',
            '/admin/profile'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
