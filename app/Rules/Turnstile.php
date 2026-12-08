<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;

/**
 * Cloudflare Turnstile: the token the widget puts in the form is checked with
 * Cloudflare before the request is allowed to do anything.
 *
 * Registration and sign-in are the two anonymous endpoints worth automating
 * against — one creates rows, the other guesses passwords — and rate limiting
 * alone only slows a bot down. This stops one that cannot solve the challenge.
 *
 * The rule passes when no secret is configured. That is deliberate: a developer
 * cloning the repository, and CI, must not need Cloudflare keys to use the
 * forms, and `TURNSTILE_SECRET_KEY` is only ever set on the deployment.
 */
class Turnstile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secret = config('services.turnstile.secret_key');

        if (blank($secret)) {
            return;
        }

        if (blank($value)) {
            $fail('Please complete the check that confirms you are not a robot.');

            return;
        }

        try {
            $response = Http::asForm()
                ->timeout(5)
                ->post(config('services.turnstile.verify_url'), [
                    'secret' => $secret,
                    'response' => $value,
                    'remoteip' => request()->ip(),
                ]);
        } catch (\Throwable $e) {
            /*
             * Cloudflare being unreachable must not lock people out of the
             * application. It is reported so the outage is visible, and the
             * request is allowed through — rate limiting is still in front of
             * both endpoints this rule guards.
             */
            report($e);

            return;
        }

        if ($response->successful() && $response->json('success') === true) {
            return;
        }

        $fail('Could not confirm you are human. Please try the check again.');
    }
}
