<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use SoftDeletes, Auditable;

    protected $fillable = ['company_id', 'code', 'name', 'gstin', 'state', 'address', 'pincode', 'phone', 'is_head_office', 'status'];

    protected $casts = ['is_head_office' => 'boolean'];

    public function company() { return $this->belongsTo(Company::class); }
    public function warehouses() { return $this->hasMany(Warehouse::class); }
}
