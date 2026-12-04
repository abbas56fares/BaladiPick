<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-authentication for the actions that move money or close an account.
 *
 * One operator account with one password controls every balance in the system,
 * so a borrowed session should not be enough to credit points. The password is
 * asked for in the form itself rather than through a redirect, because every
 * action it guards is a single submit from a list.
 */
class ConfirmPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $password = (string) $request->input('operator_password', '');
        $user = $request->user();

        if ($password === '' || ! $user || ! Hash::check($password, $user->password)) {
            return back()
                ->withInput($request->except(['operator_password', '_token']))
                ->with('error', 'Your password is required to confirm this, and the one entered was not correct.');
        }

        return $next($request);
    }
}
