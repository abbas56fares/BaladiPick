<?php

namespace Tests\Feature;

use App\Mail\RegistrationCode;
use App\Models\PendingRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Registration is three steps and only the last one writes an account.
 *
 * The point of the whole arrangement is the first assertion in most of these
 * tests: `users` is still empty. A bot that invents email addresses must not be
 * able to fill the database or the storage volume, so every step before the
 * confirmed code has to leave nothing behind but a prunable row.
 */
class RegistrationVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** The details step 1 asks for. */
    private function details(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Beirut Cafe',
            'email' => 'owner@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '71234567',
            'timezone' => 'Asia/Beirut',
            'role' => 'shop',
            'terms' => '1',
        ], $overrides);
    }

    /**
     * Walk step 1 and return the pending row plus the code that was mailed.
     *
     * The code is read off the Mailable rather than out of the database, because
     * the row only ever holds a hash — which is the behaviour one of the tests
     * below asserts directly.
     *
     * @return array{0: PendingRegistration, 1: string}
     */
    private function startRegistration(array $overrides = []): array
    {
        Mail::fake();

        $this->post('/register', $this->details($overrides))
            ->assertRedirect(route('register.verify'));

        $code = null;
        Mail::assertSent(RegistrationCode::class, function (RegistrationCode $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return [PendingRegistration::firstOrFail(), $code];
    }

    #[Test]
    public function the_first_step_creates_no_account(): void
    {
        [$pending, $code] = $this->startRegistration();

        // The whole point of the arrangement: no account yet.
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('pending_registrations', 1);

        $this->assertSame('owner@example.com', $pending->email);
        $this->assertNull($pending->email_verified_at);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
    }

    #[Test]
    public function the_first_step_writes_no_file(): void
    {
        Storage::fake('local');

        $this->startRegistration();

        $this->assertEmpty(
            Storage::disk('local')->allFiles(),
            'Nothing may be written to storage before the email address is proven.'
        );
    }

    #[Test]
    public function the_mailed_code_is_never_stored_in_a_readable_form(): void
    {
        [$pending, $code] = $this->startRegistration();

        $this->assertNotSame($code, $pending->code_hash);
        $this->assertTrue(Hash::check($code, $pending->code_hash));
    }

    #[Test]
    public function the_password_is_hashed_before_it_is_held(): void
    {
        [$pending] = $this->startRegistration();

        $this->assertNotSame('password123', $pending->password);
        $this->assertTrue(Hash::check('password123', $pending->password));
    }

    #[Test]
    public function the_terms_have_to_be_accepted(): void
    {
        Mail::fake();

        $this->post('/register', $this->details(['terms' => null]))
            ->assertSessionHasErrors('terms');

        $this->assertDatabaseCount('pending_registrations', 0);
        Mail::assertNothingSent();
    }

    #[Test]
    public function an_address_that_already_has_an_account_is_refused(): void
    {
        User::factory()->shop()->create(['email' => 'owner@example.com']);

        Mail::fake();

        $this->post('/register', $this->details())->assertSessionHasErrors('email');

        $this->assertDatabaseCount('pending_registrations', 0);
    }

    #[Test]
    public function starting_again_with_the_same_address_replaces_the_first_attempt(): void
    {
        [$first] = $this->startRegistration();

        $this->startRegistration(['name' => 'Beirut Cafe, second try']);

        $this->assertDatabaseCount('pending_registrations', 1);
        $this->assertDatabaseMissing('pending_registrations', ['id' => $first->id]);
    }

    #[Test]
    public function a_wrong_code_does_not_confirm_the_address(): void
    {
        $this->startRegistration();

        $this->post('/register/verify', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertNull(PendingRegistration::firstOrFail()->email_verified_at);
        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function an_expired_code_does_not_confirm_the_address(): void
    {
        [$pending, $code] = $this->startRegistration();

        $pending->forceFill(['code_expires_at' => now()->subMinute()])->save();

        $this->post('/register/verify', ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertNull(PendingRegistration::firstOrFail()->email_verified_at);
    }

    #[Test]
    public function guessing_runs_out_after_five_attempts(): void
    {
        $this->startRegistration();

        for ($attempt = 1; $attempt <= PendingRegistration::MAX_ATTEMPTS; $attempt++) {
            $this->post('/register/verify', ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        // The sixth attempt throws the registration away rather than letting it
        // be ground down: six digits is only a million, and an attacker with
        // unlimited tries would eventually arrive.
        $this->post('/register/verify', ['code' => '000000'])
            ->assertRedirect(route('register'));

        $this->assertDatabaseCount('pending_registrations', 0);
        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function a_resent_code_replaces_the_previous_one(): void
    {
        [, $first] = $this->startRegistration();

        Mail::fake();
        $this->post('/register/resend')->assertRedirect();

        $second = null;
        Mail::assertSent(RegistrationCode::class, function (RegistrationCode $mail) use (&$second) {
            $second = $mail->code;

            return true;
        });

        $this->assertNotSame($first, $second);

        $this->post('/register/verify', ['code' => $first])->assertSessionHasErrors('code');
        $this->post('/register/verify', ['code' => $second])->assertRedirect(route('register.document'));
    }

    #[Test]
    public function the_right_code_opens_the_document_step_but_still_creates_nothing(): void
    {
        [, $code] = $this->startRegistration();

        $this->post('/register/verify', ['code' => $code])
            ->assertRedirect(route('register.document'));

        $this->assertNotNull(PendingRegistration::firstOrFail()->email_verified_at);
        // The account is created by the document step, not by the code.
        $this->assertDatabaseCount('users', 0);

        $this->get('/register/document')->assertOk();
    }

    #[Test]
    public function the_document_step_is_closed_until_the_code_is_confirmed(): void
    {
        $this->startRegistration();

        $this->get('/register/document')->assertRedirect(route('register.verify'));

        $this->post('/register/document', [
            'id_document' => UploadedFile::fake()->image('id.jpg'),
        ])->assertRedirect(route('register.verify'));

        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function the_document_step_creates_the_account_and_signs_them_in(): void
    {
        Storage::fake('local');

        [, $code] = $this->startRegistration();
        $this->post('/register/verify', ['code' => $code]);

        $this->post('/register/document', [
            'id_document' => UploadedFile::fake()->image('id.jpg'),
        ])->assertRedirect(route('shop.profile'));

        $user = User::firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('owner@example.com', $user->email);
        $this->assertSame('Asia/Beirut', $user->timezone);
        $this->assertFalse($user->verified, 'The operator still has to check the document.');
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);

        // The password survived two hops as a hash and still works.
        $this->assertTrue(Hash::check('password123', $user->password));

        $this->assertNotNull($user->id_document_path);
        $this->assertTrue(Storage::disk('local')->exists($user->id_document_path));

        // The pending row is spent.
        $this->assertDatabaseCount('pending_registrations', 0);
    }

    #[Test]
    public function a_driver_registration_keeps_its_vehicle(): void
    {
        Storage::fake('local');

        [, $code] = $this->startRegistration([
            'email' => 'driver@example.com',
            'role' => 'delivery',
            'vehicle_type' => 'bike',
        ]);
        $this->post('/register/verify', ['code' => $code]);

        $this->post('/register/document', [
            'id_document' => UploadedFile::fake()->image('id.jpg'),
        ])->assertRedirect(route('delivery.dashboard'));

        $user = User::firstOrFail();

        $this->assertSame('delivery', $user->role);
        $this->assertSame('bike', $user->vehicle_type);
    }

    #[Test]
    public function the_document_step_still_rejects_a_file_that_is_not_an_image(): void
    {
        Storage::fake('local');

        [, $code] = $this->startRegistration();
        $this->post('/register/verify', ['code' => $code]);

        $this->post('/register/document', [
            'id_document' => UploadedFile::fake()->create('payload.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('id_document');

        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function the_document_step_still_rejects_an_oversized_image(): void
    {
        Storage::fake('local');

        [, $code] = $this->startRegistration();
        $this->post('/register/verify', ['code' => $code]);

        $this->post('/register/document', [
            // Over the 4 MB ceiling.
            'id_document' => UploadedFile::fake()->image('id.jpg')->size(5000),
        ])->assertSessionHasErrors('id_document');

        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function the_identity_document_is_stored_off_the_public_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        [, $code] = $this->startRegistration();
        $this->post('/register/verify', ['code' => $code]);
        $this->post('/register/document', ['id_document' => UploadedFile::fake()->image('id.jpg')]);

        $user = User::firstOrFail();

        $this->assertTrue(Storage::disk('local')->exists($user->id_document_path));
        $this->assertFalse(
            Storage::disk('public')->exists($user->id_document_path),
            'An identity document on the public disk is readable by anyone holding the URL.'
        );
    }

    #[Test]
    public function a_registration_that_is_never_confirmed_prunes_itself(): void
    {
        [$pending] = $this->startRegistration();

        $pending->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->artisan('model:prune', ['--model' => [PendingRegistration::class]])->assertSuccessful();

        $this->assertDatabaseCount('pending_registrations', 0);
    }

    #[Test]
    public function a_registration_still_inside_the_day_is_not_pruned(): void
    {
        $this->startRegistration();

        $this->artisan('model:prune', ['--model' => [PendingRegistration::class]])->assertSuccessful();

        $this->assertDatabaseCount('pending_registrations', 1);
    }

    #[Test]
    public function the_steps_restart_when_the_session_has_no_registration(): void
    {
        $this->get('/register/verify')->assertRedirect(route('register'));
        $this->get('/register/document')->assertRedirect(route('register'));
        $this->post('/register/verify', ['code' => '123456'])->assertRedirect(route('register'));
    }

    #[Test]
    public function the_bot_check_passes_when_no_cloudflare_secret_is_configured(): void
    {
        /*
         * CI and a fresh clone have no Turnstile keys, so the rule has to be a
         * no-op without them — otherwise nobody could register locally. The
         * deployment sets the secret and the check becomes real.
         */
        $this->assertNull(config('services.turnstile.secret_key'));

        $this->startRegistration();

        $this->assertDatabaseCount('pending_registrations', 1);
    }

    #[Test]
    public function the_terms_and_privacy_pages_are_public(): void
    {
        $this->get('/terms')->assertOk()->assertSee('order points', false);
        $this->get('/privacy')->assertOk()->assertSee('identity document', false);
    }
}
