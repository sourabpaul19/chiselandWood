<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Controller;
use App\Models\WebAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Website-admin accounts (administrators only). Separate from ERP portal users. */
class UserController extends Controller
{
    public function index()
    {
        return view('webadmin.users', ['users' => WebAdmin::orderByDesc('is_active')->orderBy('name')->get(), 'me' => Auth::guard('webadmin')->user()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:web_admins,email',
            'role' => ['required', Rule::in(array_keys(WebAdmin::ROLES))],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        WebAdmin::create($d + ['is_active' => true]);

        return back()->with('success', $d['name'] . ' can now sign in to the website admin.');
    }

    public function update(Request $r, WebAdmin $admin)
    {
        $me = Auth::guard('webadmin')->user();
        $d = $r->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:150', Rule::unique('web_admins', 'email')->ignore($admin->id)],
            'role' => ['required', Rule::in(array_keys(WebAdmin::ROLES))],
            'password' => ['nullable', Password::min(10)->letters()->numbers()],
        ]);
        $active = $r->boolean('is_active');
        if ($admin->is($me) && (! $active || $d['role'] !== 'admin')) {
            throw ValidationException::withMessages(['role' => 'You cannot switch off or demote your own account.']);
        }
        $otherAdmins = WebAdmin::where('role', 'admin')->where('is_active', true)->where('id', '!=', $admin->id)->count();
        if ($admin->isAdmin() && ($d['role'] !== 'admin' || ! $active) && $otherAdmins === 0) {
            throw ValidationException::withMessages(['role' => 'Keep at least one active administrator.']);
        }
        $admin->fill(['name' => $d['name'], 'email' => $d['email'], 'role' => $d['role'], 'is_active' => $active]);
        if (! empty($d['password'])) {
            $admin->password = $d['password'];
        }
        $admin->save();

        return back()->with('success', $admin->name . ' saved.');
    }
}
