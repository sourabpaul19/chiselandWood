<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryVendor extends Model
{
    use \App\Models\Concerns\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'inventory_vendor_id',
        'user_id',
        'contact_person',
        'phone',
        'email',
        'address',
        'inventory_vendor_state',
        'inventory_vendor_category_id',
        'pincode',
        'gstin',
        'cin',
        'payment_terms',
        'rating',
        'notes',
        'document',
        'status',
        // C&W OS
        'pan', 'gst_treatment', 'tds_applicable', 'tds_rate', 'bank_name', 'ifsc', 'credit_days', 'grade', 'approval_status', 'quality_rating', 'delivery_rating', 'price_rating', 'credit_rating', 'bank_account',
    ];

    public const GRADES = ['A' => 'A - Strategic', 'B' => 'B - Approved', 'C' => 'C - Backup', 'D' => 'D - Restricted'];

    protected $hidden = ['bank_account_encrypted'];

    /** Bank account is stored encrypted; only the last 4 digits are shown. */
    public function setBankAccountAttribute($value): void
    {
        $digits = preg_replace('/\s+/', '', (string) $value);
        $this->attributes['bank_account_encrypted'] = $digits === '' ? null : \Illuminate\Support\Facades\Crypt::encryptString($digits);
        $this->attributes['bank_account_last4'] = $digits === '' ? null : substr($digits, -4);
    }

    public function maskedBankAccount(): ?string { return $this->bank_account_last4 ? 'XXXXXX' . $this->bank_account_last4 : null; }

    public function displayName(): string { return $this->user?->name ?? $this->contact_person ?? $this->inventory_vendor_id; }

    public function bills() { return $this->hasMany(VendorBill::class); }
    public function payments() { return $this->hasMany(VendorPayment::class); }
    public function purchaseOrders() { return $this->hasMany(PurchaseOrder::class, 'vendor_id'); }

    /** Average of the four ratings (1-5). */
    public function overallRating(): ?float
    {
        $r = collect([$this->quality_rating, $this->delivery_rating, $this->price_rating, $this->credit_rating])->filter();
        return $r->isEmpty() ? null : round($r->avg(), 1);
    }

    /**
     * Supplier code SUP00001, SUP00002 ... - the only place it is made, however the supplier is added.
     */
    protected static function booted()
    {
        static::creating(function ($vendor) {
            if (!empty($vendor->inventory_vendor_id) && !str_contains($vendor->inventory_vendor_id, 'TMP')) {
                return;
            }
            $last = (int) \Illuminate\Support\Facades\DB::table('inventory_vendors')->where('inventory_vendor_id', 'like', 'SUP%')
                ->selectRaw("MAX(CAST(REGEXP_REPLACE(inventory_vendor_id, '[^0-9]', '') AS UNSIGNED)) m")->value('m');
            $vendor->inventory_vendor_id = 'SUP' . str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
        });
    }

    /**
     * ✅ Relationships
     */

    // 🔗 User Relation
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // 🔗 Category Relation
    public function category()
    {
        return $this->belongsTo(InventoryVendorCategory::class, 'inventory_vendor_category_id');
    }

    // 🔗 Projects (if needed like vendor)
    public function projects()
    {
        return $this->belongsToMany(Project::class, 'project_inventory_vendor', 'inventory_vendor_id', 'project_id');
    }

    // 🔗 Items (Inventory Items)
    public function items()
    {
        return $this->hasMany(InventoryItem::class, 'inventory_vendor_id');
    }
}