<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkOrderItem extends Model
{
    public $timestamps = false;
    protected $fillable = ['work_order_id', 'sort', 'description', 'uom', 'quantity', 'rate', 'amount'];
    protected $casts = ['quantity' => 'decimal:3'];
    public function workOrder() { return $this->belongsTo(WorkOrder::class); }

    /** Quantity certified in all RA bills that are not rejected (optionally excluding one bill). */
    public function certifiedToDate(?int $exceptBillId = null): float
    {
        return (float) RaBillItem::where('work_order_item_id', $this->id)
            ->whereHas('bill', fn ($q) => $q->where('status', '!=', 'rejected')->when($exceptBillId, fn ($w) => $w->where('id', '!=', $exceptBillId)))
            ->sum('certified_qty');
    }
}
