<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    // public function store(LoginRequest $request): RedirectResponse
    // {
    //     $request->authenticate();

    //     $request->session()->regenerate();

    //     //return redirect()->intended(route('dashboard', absolute: false));

    //     return match (auth()->user()->role) {
    //         'admin' => redirect()->route('admin.dashboard'),
    //         default => redirect()->route('client.dashboard'),
    //     };
    // }


    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = auth()->user();
        $home = [
            'admin'  => 'admin.dashboard',
            'client' => 'client.dashboard',
            'vendor' => 'vendor.dashboard',
            'staff'  => 'staff.dashboard',
            'dealer' => 'partner.dashboard',
            'architect' => 'partner.dashboard',
            'contractor' => 'partner.dashboard',
        ][$user->role] ?? null;

        // Deactivated accounts, and roles without a portal (e.g. inventory vendors), cannot sign in.
        $reason = $user->status === 'inactive'
            ? 'Your account has been deactivated. Please contact the office.'
            : (!$home ? 'Your account does not have portal access. Please contact the office.' : null);

        if ($reason) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withInput($request->only('email'))->withErrors(['email' => $reason]);
        }

        $request->session()->regenerate();

        // Portal users still on a starting password (incl. accounts created before this check existed)
        // must choose their own before going any further. ForcePasswordChange enforces it on every page.
        if ($user->role !== 'admin' && !$user->must_change_password
            && in_array($request->input('password'), \App\Models\User::DEFAULT_PASSWORDS, true)) {
            $user->forceFill(['must_change_password' => true])->save();
        }

        if ($user->must_change_password) {
            return redirect()->route('account.password');
        }

        return redirect()->route($home);
    }


    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
