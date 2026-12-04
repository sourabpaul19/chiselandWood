<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Accounts still on a starting password (must_change_password) can only reach the
 * change-password page and sign out until they choose their own password.
 */
class ForcePasswordChange
{
    private const ALLOWED = ['account.password', 'account.password.update', 'admin.logout', 'logout', 'login'];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user('web');   // portal users only - website-admin accounts (guard "webadmin") are never checked here

        if ($user && $user->must_change_password && !$request->routeIs(...self::ALLOWED)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please change your password before continuing.'], 403);
            }

            return redirect()->route('account.password')
                ->with('warning', 'Welcome! Please choose your own password before continuing.');
        }

        return $next($request);
    }
}
