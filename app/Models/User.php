<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes, Concerns\Auditable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
        'must_change_password',
        'password_changed_at',
        'access_role_id',
        'default_company_id',
    ];

    /**
     * Starting passwords the admin screens give new accounts. Anyone still using one
     * is made to choose their own password before they can use the portal.
     */
    public const DEFAULT_PASSWORDS = ['client@123', 'vendor@123', 'staff@123', 'password'];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        // 'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
        ];
    }

    public function staff()
    {
        return $this->hasOne(Staff::class);
    }
    public function department()
    {
        return $this->belongsTo(Department::class);
    }
    public function client()
    {
        return $this->hasOne(Client::class);
    }

    public function vendor()
    {
        return $this->hasOne(Vendor::class);
    }
    public function projects()
    {
        return $this->belongsToMany(Project::class, 'project_vendor', 'vendor_id', 'project_id');
    }

    public function clientProjects()
    {
        return $this->hasMany(Project::class, 'client_id');
    }
    public function tasks()
    {
        return $this->belongsToMany(Task::class, 'task_user');
    }

    public function inventoryVendor()
    {
        return $this->hasOne(\App\Models\InventoryVendor::class);
    }

    /**
     * Employees: everyone with an employee (staff) record, whether they sign in to the staff portal or the back office,
     * plus staff-portal logins. Use this for "assign to a person" pickers.
     */
    public function scopeEmployees($q)
    {
        return $q->where(fn ($w) => $w->where('role', 'staff')->orWhereHas('staff'));
    }

    /** True for anyone who works here, whichever way they sign in. */
    public function isEmployee(): bool
    {
        return $this->role === 'staff' || $this->staff()->exists();
    }

    /* ------------------------------ Access control (C&W OS) ------------------------------ */

    public function accessRole()
    {
        return $this->belongsTo(AccessRole::class);
    }

    public function defaultCompany()
    {
        return $this->belongsTo(Company::class, 'default_company_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'admin' && (bool) $this->accessRole?->is_super;
    }

    /**
     * Back-office permission check, e.g. hasPermission('purchase.approve').
     * Portal users (client / vendor / staff) never hold back-office permissions.
     */
    public function hasPermission(string $key): bool
    {
        if ($this->role !== 'admin') {
            return false;
        }
        $role = $this->accessRole;
        if (!$role) {
            return false;
        }

        return $role->is_super || isset($role->permissionKeys()[$key]);
    }

    /** Can see any part of a module (used to show / hide sidebar sections). */
    public function canModule(string ...$modules): bool
    {
        foreach ($modules as $m) {
            if ($this->hasPermission("$m.view")) {
                return true;
            }
        }

        return false;
    }

}
