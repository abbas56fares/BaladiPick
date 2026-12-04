<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Phase 5 — explore the app without registering.
 *
 * Signs the visitor into the seeded demo account for a role. Those accounts are
 * flagged `is_demo`, and DemoReadOnly rejects every write they attempt, so the
 * shared accounts cannot be left in a broken state by whoever looked last.
 */
class DemoController extends Controller
{
    private const ROLE_HOMES = [
        'shop' => 'shop.dashboard',
        'delivery' => 'delivery.dashboard',
        'admin' => 'admin.dashboard',
    ];

    public function login(Request $request, string $role): RedirectResponse
    {
        $user = User::where('role', $role)->where('is_demo', true)->first();

        if (! $user) {
            return back()->with('error', 'The demo accounts are not available on this installation. Run `php artisan db:seed` to create them.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route(self::ROLE_HOMES[$role])->with(
            'success',
            'You are exploring BaladiPick as a '.$role.'. Everything is visible and nothing can be changed.'
        );
    }
}
