<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** A payment made to a supplier, allocated against approved bills. */
class VendorPayment extends Model
{
    use BelongsToCompany, Auditable;

    public const MODES = ['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Cash'];

    protected $fillable = ['bank_account_id', 'company_id', 'payment_no', 'inventory_vendor_id', 'payment_date', 'amount', 'mode', 'reference', 'notes', 'created_by'];

    protected $casts = ['payment_date' => 'date', 'amount' => 'decimal:2'];

    public function vendor() { return $this->belongsTo(InventoryVendor::class, 'inventory_vendor_id'); }
    public function allocations() { return $this->hasMany(VendorPaymentAllocation::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    protected static function booted()
    {
        static::creating(function (VendorPayment $p) {
            if (!$p->payment_no) {
                $last = static::withoutGlobalScope('company')->max('id') ?? 0;
                $p->payment_no = 'VP-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $p->created_by ??= auth()->id();
        });
    }
}
