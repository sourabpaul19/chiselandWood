<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class AccessRole extends Model
{
    use Auditable;

    protected $fillable = ['key', 'name', 'description', 'is_super', 'is_system'];

    protected $casts = ['is_super' => 'boolean', 'is_system' => 'boolean'];

    public function permissions() { return $this->belongsToMany(Permission::class, 'access_role_permission'); }
    public function users() { return $this->hasMany(User::class); }

    /** @return array<string,true> permission keys, cached for the request */
    public function permissionKeys(): array
    {
        static $cache = [];

        return $cache[$this->id] ??= array_fill_keys($this->permissions()->pluck('key')->all(), true);
    }
}
