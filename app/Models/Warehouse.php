<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Warehouse extends Model
{
    use SoftDeletes, Auditable;

    public const TYPES = ['warehouse' => 'Warehouse', 'experience_centre' => 'Experience centre', 'site' => 'Site store',
        'factory' => 'Factory', 'transit' => 'In transit'];

    protected $fillable = ['company_id', 'branch_id', 'code', 'name', 'type', 'project_id', 'address', 'manager_user_id', 'is_default', 'status'];

    protected $casts = ['is_default' => 'boolean'];

    public function company() { return $this->belongsTo(Company::class); }
    public function branch() { return $this->belongsTo(Branch::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function manager() { return $this->belongsTo(User::class, 'manager_user_id'); }
}
