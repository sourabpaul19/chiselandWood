<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office access control: every admin route needs the permission its route name maps to
 * (see App\Support\Access). Super Admins pass everything; portal users are not affected.
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');   // portal users only - website-admin accounts (guard "webadmin") are never checked here
        if (!$user || $user->role !== 'admin' || $user->isSuperAdmin()) {
            return $next($request);
        }

        $perm = Access::permissionForRoute($request->route()?->getName(), $request->method());
        if ($perm && !$user->hasPermission($perm)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'You do not have permission for this.'], 403);
            }
            // Landing on a page you cannot see (e.g. after login) -> back to the dashboard with a note.
            if ($request->isMethod('GET') && $perm !== 'dashboard.view' && $user->hasPermission('dashboard.view')) {
                return redirect()->route('admin.dashboard')
                    ->with('error', 'Your role (' . ($user->accessRole?->name ?? 'none') . ') does not have access to that page.');
            }
            abort(403, 'Your role does not have access to this.');
        }

        return $next($request);
    }
}
