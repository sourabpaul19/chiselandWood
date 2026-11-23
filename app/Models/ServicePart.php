<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePart extends Model
{
    protected $fillable = ['service_ticket_id', 'inventory_item_id', 'warehouse_id', 'quantity', 'rate', 'value'];

    public function item() { return $this->belongsTo(InventoryItem::class, 'inventory_item_id'); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
}
