<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_landing_page_is_public(): void
    {
        $this->get('/')->assertOk();
    }

    #[Test]
    public function a_guest_can_reach_the_login_and_register_pages(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
    }

    #[Test]
    public function a_user_can_log_in_with_correct_credentials(): void
    {
        $user = User::factory()->shop()->create(['email' => 'owner@example.com']);

        $this->post('/login', [
            'email' => 'owner@example.com',
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function a_wrong_password_does_not_authenticate(): void
    {
        User::factory()->shop()->create(['email' => 'owner@example.com']);

        $this->post('/login', [
            'email' => 'owner@example.com',
            'password' => 'not-the-password',
        ]);

        $this->assertGuest();
    }

    #[Test]
    public function an_unknown_email_does_not_authenticate(): void
    {
        $this->post('/login', [
            'email' => 'nobody@example.com',
            'password' => 'password',
        ]);

        $this->assertGuest();
    }

    #[Test]
    public function a_logged_in_user_can_log_out(): void
    {
        $user = User::factory()->shop()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect();

        $this->assertGuest();
    }

    #[Test]
    public function an_authenticated_user_is_redirected_away_from_the_login_page(): void
    {
        $user = User::factory()->shop()->create();

        $this->actingAs($user)->get('/login')->assertRedirect();
    }

    #[Test]
    public function a_guest_is_redirected_to_login_from_a_protected_page(): void
    {
        $this->get('/shop/dashboard')->assertRedirect('/login');
        $this->get('/delivery/dashboard')->assertRedirect('/login');
        $this->get('/admin/dashboard')->assertRedirect('/login');
    }

    #[Test]
    public function passwords_are_never_stored_in_plain_text(): void
    {
        $user = User::factory()->shop()->create();

        $this->assertNotSame('password', $user->fresh()->password);
        $this->assertTrue(password_get_info($user->fresh()->password)['algo'] !== null);
    }
}
