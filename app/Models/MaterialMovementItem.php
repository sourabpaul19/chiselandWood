<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialMovementItem extends Model
{
    public $timestamps = false;

    protected $fillable = ["material_movement_id", "inventory_item_id", "quantity", "rate", "value", "note"];

    protected $casts = ["quantity" => "decimal:3"];

    public function movement() { return $this->belongsTo(MaterialMovement::class, "material_movement_id"); }
    public function item() { return $this->belongsTo(InventoryItem::class, "inventory_item_id"); }
}
