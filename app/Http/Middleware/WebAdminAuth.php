<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Website admin (/website-admin): requires a signed-in, active website-admin account.
 * Usage: ->middleware('webadmin') or ->middleware('webadmin:admin') for administrator-only pages.
 */
class WebAdminAuth
{
    public function handle(Request $request, Closure $next, ?string $role = null): Response
    {
        $guard = Auth::guard('webadmin');
        $user = $guard->user();
        if (! $user) {
            return $request->expectsJson() ? response()->json(['message' => 'Please sign in.'], 401) : redirect()->guest(route('webadmin.login'));
        }
        if (! $user->is_active) {
            $guard->logout();
            $request->session()->regenerateToken();

            return redirect()->route('webadmin.login')->withErrors(['email' => 'This account has been switched off.']);
        }
        if ($role === 'admin' && ! $user->isAdmin()) {
            abort(403, 'Only website administrators can open this page.');
        }

        return $next($request);
    }
}
