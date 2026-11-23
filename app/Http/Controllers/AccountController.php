<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/** "My account" page for every role: change your own password. */
class AccountController extends Controller
{
    public function edit()
    {
        return view('account.password', ['user' => auth()->user()]);
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required', 'confirmed', 'different:current_password',
                Password::min(8)->letters()->numbers(),
                function ($attr, $value, $fail) {
                    if (in_array(strtolower($value), User::DEFAULT_PASSWORDS, true)) {
                        $fail('Please choose a password of your own, not a starting password.');
                    }
                },
            ],
        ], [
            'current_password.current_password' => 'Your current password is not correct.',
            'password.different' => 'Your new password must be different from the current one.',
            'password.confirmed' => 'The two new passwords do not match.',
        ]);

        $user->forceFill([
            'password'             => $request->password,   // hashed by the model cast
            'must_change_password' => false,
            'password_changed_at'  => now(),
        ])->save();

        // Sign out other devices still using the old password, keep this session.
        Auth::logoutOtherDevices($request->password);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('account_status', 'Your password has been changed. Use it the next time you sign in.');
    }
}
