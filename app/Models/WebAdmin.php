<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** A website-admin account (/website-admin). Separate from ERP portal users. */
class WebAdmin extends Authenticatable
{
    public const ROLES = ['admin' => 'Administrator', 'editor' => 'Editor'];

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'is_active' => 'boolean', 'last_login_at' => 'datetime'];

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
