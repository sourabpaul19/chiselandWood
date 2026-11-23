<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Request for quotation to several suppliers (blueprint §29). */
class Rfq extends Model
{
    use BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Sent to vendors', 'quotes_in' => 'Quotes received', 'awarded' => 'Awarded', 'cancelled' => 'Cancelled'];

    protected $fillable = ['company_id', 'rfq_no', 'title', 'indent_id', 'project_id', 'warehouse_id', 'quote_due_date', 'required_by', 'terms', 'status',
        'awarded_vendor_id', 'award_reason', 'created_by'];

    protected $casts = ['quote_due_date' => 'date', 'required_by' => 'date'];

    public function items() { return $this->hasMany(RfqItem::class); }
    public function vendors() { return $this->hasMany(RfqVendor::class); }
    public function indent() { return $this->belongsTo(MaterialIndent::class, 'indent_id'); }
    public function project() { return $this->belongsTo(Project::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function awardedVendor() { return $this->belongsTo(InventoryVendor::class, 'awarded_vendor_id'); }
    public function purchaseOrders() { return $this->hasMany(PurchaseOrder::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    protected static function booted()
    {
        static::creating(function (Rfq $r) {
            if (!$r->rfq_no) {
                $last = static::withoutGlobalScope('company')->max('id') ?? 0;
                $r->rfq_no = 'RFQ-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $r->created_by ??= auth()->id();
        });
    }
}
