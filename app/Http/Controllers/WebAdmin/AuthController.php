<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Sign-in for the separate website admin. */
class AuthController extends Controller
{
    public function show()
    {
        if (Auth::guard('webadmin')->check()) {
            return redirect()->route('webadmin.dashboard');
        }

        return view('webadmin.login');
    }

    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $guard = Auth::guard('webadmin');
        if (! $guard->attempt(['email' => $d['email'], 'password' => $d['password'], 'is_active' => true], $r->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'These details do not match an active website-admin account.']);
        }
        $r->session()->regenerate();
        $guard->user()->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('webadmin.dashboard'));
    }

    public function logout(Request $r)
    {
        Auth::guard('webadmin')->logout();
        $r->session()->regenerateToken();

        return redirect()->route('webadmin.login')->with('status', 'You have signed out.');
    }
}
