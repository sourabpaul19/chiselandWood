<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorBillItem extends Model
{
    public $timestamps = false;

    protected $fillable = ["vendor_bill_id", "purchase_order_item_id", "inventory_item_id", "description", "quantity", "rate", "gst_rate", "amount"];

    protected $casts = ["quantity" => "decimal:3"];

    public function bill() { return $this->belongsTo(VendorBill::class, "vendor_bill_id"); }
    public function poItem() { return $this->belongsTo(PurchaseOrderItem::class, "purchase_order_item_id"); }
    public function item() { return $this->belongsTo(InventoryItem::class, "inventory_item_id"); }
}
