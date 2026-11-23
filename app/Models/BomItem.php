<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BomItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['bom_id', 'inventory_item_id', 'quantity', 'scrap_pct', 'sort'];

    public function item() { return $this->belongsTo(InventoryItem::class, 'inventory_item_id'); }
}
