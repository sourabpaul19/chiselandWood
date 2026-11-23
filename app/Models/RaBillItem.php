<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RaBillItem extends Model
{
    public $timestamps = false;
    protected $fillable = ['ra_bill_id', 'work_order_item_id', 'previous_qty', 'claimed_qty', 'certified_qty', 'rate', 'amount'];
    protected $casts = ['previous_qty' => 'decimal:3', 'claimed_qty' => 'decimal:3', 'certified_qty' => 'decimal:3'];
    public function bill() { return $this->belongsTo(RaBill::class, 'ra_bill_id'); }
    public function woItem() { return $this->belongsTo(WorkOrderItem::class, 'work_order_item_id'); }
}
