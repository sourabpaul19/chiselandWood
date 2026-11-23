<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use SoftDeletes, Auditable;

    protected $fillable = ['code', 'legal_name', 'trade_name', 'entity_type', 'business_line', 'pan', 'cin', 'email', 'phone',
        'address', 'state', 'pincode', 'invoice_prefix', 'logo', 'is_default', 'status'];

    protected $casts = ['is_default' => 'boolean'];

    public function branches() { return $this->hasMany(Branch::class); }
    public function warehouses() { return $this->hasMany(Warehouse::class); }
    public function headOffice() { return $this->hasOne(Branch::class)->where('is_head_office', true); }

    public function displayName(): string { return $this->trade_name ?: $this->legal_name; }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first() ?? static::orderBy('id')->first();
    }
}
