<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessRole;
use App\Models\Company;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Back-office users and their access roles (permission matrix).
 * Portal logins (clients, vendors, staff) are listed for reference and managed from their own pages.
 */
class UserRoleController extends Controller
{
    /* ------------------------------ Users ------------------------------ */

    public function users(Request $request)
    {
        $tab = in_array($request->tab, ['team', 'staff', 'client', 'vendor', 'inventory_vendor'], true) ? $request->tab : 'team';
        $q = User::with(['accessRole', 'defaultCompany', 'staff'])
            ->where('role', $tab === 'team' ? 'admin' : $tab)
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%' . $request->q . '%')->orWhere('email', 'like', '%' . $request->q . '%')))
            ->when($request->filled('access_role'), fn ($w) => $w->where('access_role_id', $request->access_role))
            ->orderByRaw("status = 'active' DESC")->orderBy('name');

        $counts = User::selectRaw('role, COUNT(*) n')->groupBy('role')->pluck('n', 'role');
        $lastLogin = DB::table('audit_logs')->where('event', 'login')->selectRaw('user_id, MAX(created_at) at')->groupBy('user_id')->pluck('at', 'user_id');

        return view('admin.users.index', [
            'tab' => $tab, 'users' => $q->paginate(25)->withQueryString(), 'counts' => $counts, 'lastLogin' => $lastLogin,
            'roles' => AccessRole::withCount('users')->orderByDesc('is_super')->orderBy('name')->get(),
            'companies' => Company::where('status', 'active')->orderBy('code')->get(),
        ]);
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'access_role_id' => 'required|exists:access_roles,id',
            'default_company_id' => 'nullable|exists:companies,id',
            'password' => ['required', Password::min(8)->letters()->numbers()],
        ]);
        $user = User::create($data + ['role' => 'admin', 'status' => 'active', 'must_change_password' => true]);

        return redirect()->route('admin.users.index')->with('success', $user->name . ' can now sign in as ' . $user->accessRole->name
            . '. They will be asked to choose their own password on first sign-in.');
    }

    public function updateUser(Request $request, User $user)
    {
        abort_unless($user->role === 'admin', 404);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'access_role_id' => 'required|exists:access_roles,id',
            'default_company_id' => 'nullable|exists:companies,id',
            'status' => 'required|in:active,inactive',
            'password' => ['nullable', Password::min(8)->letters()->numbers()],
        ]);

        $losingSuper = $user->isSuperAdmin() && (!AccessRole::find($data['access_role_id'])->is_super || $data['status'] !== 'active');
        if ($losingSuper && $this->activeSuperAdmins()->where('id', '!=', $user->id)->doesntExist()) {
            throw ValidationException::withMessages(['access_role_id' => 'At least one active Super Admin must remain.']);
        }
        if ($user->id === auth()->id() && $data['status'] !== 'active') {
            throw ValidationException::withMessages(['status' => 'You cannot deactivate your own account.']);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $data['must_change_password'] = true; // a password set by someone else is temporary
        }
        $user->update($data);

        return redirect()->route('admin.users.index')->with('success', $user->name . ' updated.');
    }

    private function activeSuperAdmins()
    {
        return User::where('role', 'admin')->where('status', 'active')->whereIn('access_role_id', AccessRole::where('is_super', true)->pluck('id'));
    }

    /* ------------------------------ Roles ------------------------------ */

    public function roles(Request $request)
    {
        $roles = AccessRole::withCount('users')->with('permissions:id,key')->orderByDesc('is_super')->orderBy('name')->get();
        $current = $roles->firstWhere('id', (int) $request->role) ?? $roles->firstWhere('is_super', false) ?? $roles->first();

        return view('admin.users.roles', [
            'roles' => $roles,
            'current' => $current,
            'granted' => $current ? array_fill_keys($current->permissions->pluck('key')->all(), true) : [],
            'modules' => config('permissions.modules'),
            'actions' => ['view', 'create', 'edit', 'delete', 'approve'],
        ]);
    }

    public function storeRole(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:80|unique:access_roles,name',
            'description' => 'nullable|string|max:255',
            'copy_from' => 'nullable|exists:access_roles,id',
        ]);
        $role = AccessRole::create(['key' => Str::slug($data['name'], '_') . '_' . Str::lower(Str::random(4)), 'name' => $data['name'],
            'description' => $data['description'] ?? null, 'is_super' => false, 'is_system' => false]);
        if ($from = AccessRole::find($data['copy_from'] ?? null)) {
            $role->permissions()->sync($from->is_super ? Permission::pluck('id') : $from->permissions()->pluck('permissions.id'));
        }

        return redirect()->route('admin.roles.index', ['role' => $role->id])->with('success', 'Role ' . $role->name . ' created - tick what it may do.');
    }

    public function updateRole(Request $request, AccessRole $role)
    {
        if ($role->is_super) {
            return back()->with('error', 'Super Admin always has full control and cannot be limited.');
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('access_roles', 'name')->ignore($role->id)],
            'description' => 'nullable|string|max:255',
            'perms' => 'array',
            'perms.*' => 'string|exists:permissions,key',
        ]);
        $keys = $data['perms'] ?? [];
        // Doing anything in a module implies seeing it.
        foreach ($keys as $k) {
            [$module] = explode('.', $k);
            if (Permission::where('key', "$module.view")->exists()) {
                $keys[] = "$module.view";
            }
        }
        $before = $role->permissions()->pluck('key')->all();
        $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        $role->permissions()->sync(Permission::whereIn('key', array_unique($keys))->pluck('id'));

        $after = $role->permissions()->pluck('key')->all();
        \App\Models\AuditLog::record('permissions', 'Permissions changed for role ' . $role->name, $role, [
            'added' => array_values(array_diff($after, $before)), 'removed' => array_values(array_diff($before, $after)),
        ]);

        return redirect()->route('admin.roles.index', ['role' => $role->id])->with('success', $role->name . ' saved - ' . count($after) . ' permissions.');
    }

    public function destroyRole(AccessRole $role)
    {
        if ($role->is_system || $role->users()->exists()) {
            return back()->with('error', $role->is_system ? 'Built-in roles cannot be removed.' : 'Move this role\'s users to another role first.');
        }
        $role->delete();

        return redirect()->route('admin.roles.index')->with('success', 'Role removed.');
    }
}
