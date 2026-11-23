<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Concerns\HasAadhaar;

class Vendor extends Model
{
    use \App\Models\Concerns\Auditable;
    use SoftDeletes, HasAadhaar;

    protected $fillable = [
        'vendor_id','user_id','contact_person',
        'phone','email','address','vendor_category_id',
        'document','notes','status', 'pincode','vendor_state',
                'gstin'    ,
                'cin',
        // C&W OS subcontractor master
        'pan', 'tds_rate', 'grade',
    ];

    public function workOrders() { return $this->hasMany(WorkOrder::class); }
    public function displayName(): string { return $this->user?->name ?? $this->contact_person ?? $this->vendor_id; }

    protected static function booted()
    {
        // Contractor code CNT00001, CNT00002 ... - the only place it is made (Contractors page, lead conversion, seeders).
        static::creating(function ($vendor) {
            if (!empty($vendor->vendor_id) && !str_contains($vendor->vendor_id, 'TMP')) {
                return;
            }
            $last = (int) \Illuminate\Support\Facades\DB::table('vendors')->where('vendor_id', 'like', 'CNT%')
                ->selectRaw("MAX(CAST(REGEXP_REPLACE(vendor_id, '[^0-9]', '') AS UNSIGNED)) m")->value('m');
            $vendor->vendor_id = 'CNT' . str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function category()
    {
        return $this->belongsTo(VendorCategory::class, 'vendor_category_id');
    }

    public function projects()
    {
        return $this->belongsToMany(Project::class, 'project_vendor', 'vendor_id', 'project_id');
    }
    public function items()
    {
        return $this->hasMany(InventoryItem::class);
    }

}
