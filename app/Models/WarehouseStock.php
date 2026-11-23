<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quantity of an item at one location. */
class WarehouseStock extends Model
{
    protected $table = "warehouse_stock";

    protected $fillable = ["warehouse_id", "inventory_item_id", "quantity"];

    protected $casts = ["quantity" => "decimal:3"];

    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function item() { return $this->belongsTo(InventoryItem::class, "inventory_item_id"); }
}
