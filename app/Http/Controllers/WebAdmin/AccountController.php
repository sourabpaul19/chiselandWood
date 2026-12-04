<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** The signed-in website admin's own name and password. */
class AccountController extends Controller
{
    public function edit()
    {
        return view('webadmin.account', ['me' => Auth::guard('webadmin')->user()]);
    }

    public function update(Request $r)
    {
        $me = Auth::guard('webadmin')->user();
        $d = $r->validate([
            'name' => 'required|string|max:120',
            'current_password' => 'nullable|required_with:password|string',
            'password' => ['nullable', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        if (! empty($d['password'])) {
            if (! Hash::check($d['current_password'], $me->password)) {
                throw ValidationException::withMessages(['current_password' => 'Your current password is not right.']);
            }
            $me->password = $d['password'];
        }
        $me->name = $d['name'];
        $me->save();

        return back()->with('success', 'Your account is saved.');
    }
}
