<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RfqItem extends Model
{
    public $timestamps = false;

    protected $fillable = ["rfq_id", "inventory_item_id", "indent_item_id", "description", "quantity", "uom"];

    protected $casts = ["quantity" => "decimal:3"];

    public function rfq() { return $this->belongsTo(Rfq::class); }
    public function item() { return $this->belongsTo(InventoryItem::class, "inventory_item_id"); }
    public function indentItem() { return $this->belongsTo(MaterialIndentItem::class, "indent_item_id"); }
}
