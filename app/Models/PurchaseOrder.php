<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\InventoryVendor;
use App\Models\PurchaseOrderItem;

class PurchaseOrder extends Model
{
    use \App\Models\Concerns\BelongsToCompany, \App\Models\Concerns\Auditable;
    //
    protected $fillable = [
        'po_number',
        'vendor_id',
        'order_date',
        'expected_delivery_date',
        'status',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'notes',
        'created_by',      	
        'cgst',
        'sgst',
        'igst',
        'taxable_amount',
        'gst_type',
        'project_id', 'wbs_id', 'cost_code_id',
        // C&W OS
        'warehouse_id', 'indent_id', 'rfq_id', 'payment_terms', 'warranty', 'freight',

    ];

    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function indent() { return $this->belongsTo(MaterialIndent::class, 'indent_id'); }
    public function rfq() { return $this->belongsTo(Rfq::class); }
    public function receipts() { return $this->hasMany(GoodsReceipt::class); }
    public function bills() { return $this->hasMany(VendorBill::class); }

    public function vendor()
    {
        return $this->belongsTo(InventoryVendor::class);
    }
    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }


    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function costCode() { return $this->belongsTo(CostCode::class); }
}
