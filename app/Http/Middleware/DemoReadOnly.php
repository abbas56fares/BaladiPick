<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo accounts exist so a recruiter can see all three roles without
 * registering. They may read everything and change nothing: anything that is
 * not a safe HTTP method is turned away with an explanation.
 *
 * Logging out is the one exception — a visitor must always be able to leave.
 */
class DemoReadOnly
{
    private const ALLOWED_ROUTES = ['logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->isDemo() || $request->isMethodSafe()) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        $message = 'This is a demo account, so nothing can be changed. Register a real account to create orders.';

        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        return back()->with('error', $message);
    }
}
