<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Wrong passwords allowed per address and per account before the form refuses. */
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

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
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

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
     * Handle registration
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
        $filePath = null;
        if ($request->hasFile('id_document')) {
            $filePath = $request->file('id_document')->store('id_documents', 'local');
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'],
            'timezone' => $validated['timezone'],
            'role' => $validated['role'],
            'vehicle_type' => $validated['vehicle_type'] ?? null,
            'verified' => false,
            'id_document_path' => $filePath,
        ]);

        Auth::login($user);

        // Redirect based on role
        if ($user->role === 'shop') {
            return redirect()->route('shop.profile')->with('success', 'Registration successful! Your ID document is pending admin verification. You will be able to create orders once verified.');
        } else {
            return redirect()->route('delivery.dashboard')->with('success', 'Registration successful! Your ID document is pending admin verification. You will be able to accept orders once verified.');
        }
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
