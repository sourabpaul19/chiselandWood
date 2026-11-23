<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetailOrderItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['retail_order_id', 'inventory_item_id', 'quantity', 'mrp', 'discount_pct', 'rate', 'gst_rate', 'taxable', 'gst', 'total', 'cost_rate', 'returned_qty'];

    public function item() { return $this->belongsTo(InventoryItem::class, 'inventory_item_id'); }
    public function order() { return $this->belongsTo(RetailOrder::class, 'retail_order_id'); }
}
