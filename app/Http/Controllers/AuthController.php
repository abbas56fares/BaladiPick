<?php

namespace App\Http\Controllers;

use App\Mail\RegistrationCode;
use App\Models\PendingRegistration;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Wrong passwords allowed per address and per account before the form refuses. */
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    /** Where the half-finished registration is remembered between the three steps. */
    private const PENDING_SESSION_KEY = 'registration.pending_id';

    /**
     * Show login form
     */
    public function showLogin()
    {
        return view('auth.login');
    }

    /**
     * Handle login
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'cf-turnstile-response' => [new Turnstile],
        ]);

        $credentials = $request->only('email', 'password');

        /*
         * Password guessing is throttled here rather than by route middleware,
         * for two reasons: a successful sign-in can clear the counter, so
         * someone who mistyped four times is not locked out; and the refusal
         * arrives as a field error on the form instead of a bare 429 page.
         *
         * Keyed by email as well as address, so spreading attempts across many
         * accounts is still slowed, and one attacker cannot lock a victim out
         * from somewhere else.
         */
        foreach ($this->throttleKeys($request) as $key) {
            if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
                $seconds = RateLimiter::availableIn($key);

                throw ValidationException::withMessages([
                    'email' => 'Too many sign-in attempts. Try again in '.
                        ($seconds > 60 ? ceil($seconds / 60).' minutes' : $seconds.' seconds').'.',
                ]);
            }
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            foreach ($this->throttleKeys($request) as $key) {
                RateLimiter::clear($key);
            }

            $request->session()->regenerate();

            $user = Auth::user();

            // Redirect based on role
            switch ($user->role) {
                case 'admin':
                    return redirect()->intended(route('admin.dashboard'));
                case 'shop':
                    return redirect()->intended(route('shop.dashboard'));
                case 'delivery':
                    return redirect()->intended(route('delivery.dashboard'));
                default:
                    Auth::logout();

                    return back()->withErrors(['email' => 'Invalid role.']);
            }
        }

        foreach ($this->throttleKeys($request) as $key) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    /**
     * The two counters a sign-in attempt increments: one for the address it
     * came from, one for the account it targeted.
     */
    private function throttleKeys(Request $request): array
    {
        return [
            'login:ip:'.$request->ip(),
            'login:email:'.strtolower((string) $request->input('email')),
        ];
    }

    /**
     * Show registration form
     */
    public function showRegister()
    {
        return view('auth.register');
    }

    /**
     * Step 1 of three — take the details and mail a code.
     *
     * Nothing is created here. Registration used to insert a `users` row and
     * store a 4 MB identity document on this request, which meant anyone able
     * to invent email addresses could fill the database and the storage volume.
     * The details wait in `pending_registrations` instead, and the account is
     * only built in `storeDocument()` once the mailed code comes back.
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'phone' => 'required|string|max:20',
            'timezone' => 'required|string|timezone',
            'role' => 'required|in:shop,delivery',
            'vehicle_type' => 'required_if:role,delivery|nullable|in:bike,car,pickup',
            'terms' => 'accepted',
            'cf-turnstile-response' => [new Turnstile],
        ], [
            'terms.accepted' => 'Please agree to the terms of service and the privacy policy.',
        ]);

        /*
         * One pending registration per address. Starting again with the same
         * email replaces the old attempt rather than stacking up rows, so a
         * mistyped address or a lost email is simply redone.
         */
        PendingRegistration::where('email', $validated['email'])->delete();

        $pending = PendingRegistration::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            // Hashed now, copied onto the user untouched later. The plain
            // password never reaches the database, not even temporarily.
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'],
            'timezone' => $validated['timezone'],
            'role' => $validated['role'],
            'vehicle_type' => $validated['vehicle_type'] ?? null,
            'code_hash' => '',
            'code_expires_at' => now(),
            'terms_accepted_at' => now(),
        ]);

        $this->sendCode($pending);

        $request->session()->put(self::PENDING_SESSION_KEY, $pending->id);

        return redirect()->route('register.verify');
    }

    /**
     * Step 2 of three — the code screen.
     */
    public function showVerify(Request $request)
    {
        $pending = $this->pending($request);

        if (! $pending) {
            return $this->restart();
        }

        if ($pending->emailIsVerified()) {
            return redirect()->route('register.document');
        }

        return view('auth.verify-code', compact('pending'));
    }

    /**
     * Check the six digits.
     */
    public function verify(Request $request)
    {
        $pending = $this->pending($request);

        if (! $pending) {
            return $this->restart();
        }

        $request->validate(['code' => 'required|digits:6']);

        if ($pending->hasRunOutOfAttempts()) {
            $pending->delete();
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return redirect()->route('register')
                ->with('error', 'Too many wrong codes. Please start registering again.');
        }

        if ($pending->codeHasExpired()) {
            return back()->withErrors([
                'code' => 'That code has expired. Ask for a new one below.',
            ]);
        }

        if (! $pending->matchesCode($request->input('code'))) {
            $left = PendingRegistration::MAX_ATTEMPTS - $pending->attempts;

            return back()->withErrors([
                'code' => $left > 0
                    ? sprintf('That code is not right. %d attempt%s left.', $left, $left === 1 ? '' : 's')
                    : 'That code is not right, and that was the last attempt.',
            ]);
        }

        $pending->forceFill(['email_verified_at' => now()])->save();

        return redirect()->route('register.document');
    }

    /**
     * Mail a fresh code, replacing the previous one.
     */
    public function resendCode(Request $request)
    {
        $pending = $this->pending($request);

        if (! $pending) {
            return $this->restart();
        }

        if ($pending->emailIsVerified()) {
            return redirect()->route('register.document');
        }

        $this->sendCode($pending);

        return back()->with('success', 'A new code is on its way to '.$pending->maskedEmail().'.');
    }

    /**
     * Step 3 of three — the identity document screen.
     */
    public function showDocument(Request $request)
    {
        $pending = $this->pending($request);

        if (! $pending) {
            return $this->restart();
        }

        if (! $pending->emailIsVerified()) {
            return redirect()->route('register.verify');
        }

        return view('auth.register-document', compact('pending'));
    }

    /**
     * Take the document and finally create the account.
     *
     * This is the first and only write to `users`, and the first time anything
     * is put on disk — both now cost a confirmed email address.
     */
    public function storeDocument(Request $request)
    {
        $pending = $this->pending($request);

        if (! $pending) {
            return $this->restart();
        }

        if (! $pending->emailIsVerified()) {
            return redirect()->route('register.verify');
        }

        $request->validate([
            // `image` plus an explicit mime list and a 4 MB ceiling: the
            // dimension check rejects a decompression-bomb image that passes
            // both of the others.
            'id_document' => 'required|image|mimes:jpeg,png,jpg,webp|max:4096|dimensions:max_width=6000,max_height=6000',
        ]);

        /*
         * Identity documents are stored on the private disk and served through
         * the authorized `documents.show` route. They used to go on the public
         * disk, where anyone holding the URL — or guessing it — could read
         * someone's ID.
         */
        $filePath = $request->file('id_document')->store('id_documents', 'local');

        /*
         * The address was free when the form was filled in and could have been
         * taken since. Checked again here rather than trusted, because this is
         * the insert that would otherwise collide.
         */
        if (User::where('email', $pending->email)->exists()) {
            $pending->delete();
            $request->session()->forget(self::PENDING_SESSION_KEY);

            return redirect()->route('login')
                ->with('error', 'That email address is already registered. Sign in instead.');
        }

        $user = User::create([
            'name' => $pending->name,
            'email' => $pending->email,
            'password' => $pending->password,
            'phone' => $pending->phone,
            'timezone' => $pending->timezone,
            'role' => $pending->role,
            'vehicle_type' => $pending->vehicle_type,
            'verified' => false,
            'id_document_path' => $filePath,
        ]);

        /*
         * Stamped rather than mass-assigned. Neither of these is fillable, for
         * the same reason `shops.point_balance` is not: "this address is
         * confirmed" and "these terms were accepted" are facts the application
         * establishes, never something a request can assert about itself.
         */
        $user->forceFill([
            'email_verified_at' => $pending->email_verified_at,
            'terms_accepted_at' => $pending->terms_accepted_at,
        ])->save();

        $pending->delete();
        $request->session()->forget(self::PENDING_SESSION_KEY);

        Auth::login($user);
        $request->session()->regenerate();

        if ($user->role === 'shop') {
            return redirect()->route('shop.profile')->with('success', 'Registration successful! Your ID document is pending admin verification. You will be able to create orders once verified.');
        }

        return redirect()->route('delivery.dashboard')->with('success', 'Registration successful! Your ID document is pending admin verification. You will be able to accept orders once verified.');
    }

    /** The registration this session is part-way through, if it still exists. */
    private function pending(Request $request): ?PendingRegistration
    {
        $id = $request->session()->get(self::PENDING_SESSION_KEY);

        return $id ? PendingRegistration::find($id) : null;
    }

    /**
     * Back to the start.
     *
     * Reached when the session has no pending registration, or when pruning has
     * already removed an abandoned one.
     */
    private function restart(): RedirectResponse
    {
        return redirect()->route('register')
            ->with('error', 'That registration is no longer in progress. Please start again.');
    }

    private function sendCode(PendingRegistration $pending): void
    {
        $code = $pending->issueCode();

        Mail::to($pending->email)->send(new RegistrationCode($pending, $code));
    }

    /**
     * Handle logout
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
