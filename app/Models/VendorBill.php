<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Supplier invoice entered for payment, checked against PO and GRN (blueprint §31). */
class VendorBill extends Model
{
    use SoftDeletes, BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Awaiting approval', 'approved' => 'Approved for payment', 'rejected' => 'Rejected',
        'partially_paid' => 'Part paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];

    protected $fillable = ['company_id', 'bill_no', 'inventory_vendor_id', 'vendor_invoice_no', 'vendor_invoice_date', 'purchase_order_id', 'project_id', 'due_date',
        'taxable_amount', 'cgst', 'sgst', 'igst', 'freight', 'total', 'tds_rate', 'tds_amount', 'net_payable', 'paid_amount', 'match_status', 'match_report',
        'mismatch_reason', 'status', 'document_path', 'notes', 'created_by'];

    protected $casts = ['vendor_invoice_date' => 'date', 'due_date' => 'date', 'match_report' => 'array', 'total' => 'decimal:2', 'net_payable' => 'decimal:2',
        'paid_amount' => 'decimal:2', 'taxable_amount' => 'decimal:2', 'tds_amount' => 'decimal:2'];

    public function vendor() { return $this->belongsTo(InventoryVendor::class, 'inventory_vendor_id'); }
    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function items() { return $this->hasMany(VendorBillItem::class); }
    public function allocations() { return $this->hasMany(VendorPaymentAllocation::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function balance(): float { return round((float) $this->net_payable - (float) $this->paid_amount, 2); }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['approved', 'partially_paid'], true) && $this->due_date && $this->due_date->isPast() && $this->balance() > 0;
    }

    public function isPayable(): bool { return in_array($this->status, ['approved', 'partially_paid'], true) && $this->balance() > 0; }

    /** Recompute paid amount and status from allocations. */
    public function refreshPaid(): void
    {
        $paid = (float) $this->allocations()->sum('amount');
        $status = $this->status;
        if (in_array($status, ['approved', 'partially_paid', 'paid'], true)) {
            $status = $paid <= 0 ? 'approved' : ($paid + 0.01 >= (float) $this->net_payable ? 'paid' : 'partially_paid');
        }
        $this->update(['paid_amount' => round($paid, 2), 'status' => $status]);
    }

    protected static function booted()
    {
        static::creating(function (VendorBill $b) {
            if (!$b->bill_no) {
                $last = static::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0;
                $b->bill_no = 'VB-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $b->created_by ??= auth()->id();
        });
    }
}
