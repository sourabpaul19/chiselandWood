<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RfqVendor extends Model
{
    public $timestamps = false;

    protected $fillable = ["rfq_id", "inventory_vendor_id", "status", "freight", "delivery_days", "credit_days", "warranty", "valid_until", "notes",
        "subtotal", "gst_amount", "landed_total"];

    protected $casts = ["valid_until" => "date"];

    public function rfq() { return $this->belongsTo(Rfq::class); }
    public function vendor() { return $this->belongsTo(InventoryVendor::class, "inventory_vendor_id"); }
    public function quotes() { return $this->hasMany(RfqQuote::class); }

    /** Recompute totals from the quoted rates. */
    public function recalc(): void
    {
        $items = $this->rfq->items->keyBy("id");
        $sub = $gst = 0;
        foreach ($this->quotes()->get() as $q) {
            $line = (float) $q->rate * (float) ($items[$q->rfq_item_id]->quantity ?? 0);
            $sub += $line;
            $gst += $line * (float) $q->gst_rate / 100;
        }
        $this->update(["subtotal" => round($sub, 2), "gst_amount" => round($gst, 2), "landed_total" => round($sub + $gst + (float) $this->freight, 2)]);
    }
}
