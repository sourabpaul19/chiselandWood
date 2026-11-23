<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RfqQuote extends Model
{
    public $timestamps = false;

    protected $fillable = ["rfq_vendor_id", "rfq_item_id", "rate", "gst_rate"];

    public function rfqVendor() { return $this->belongsTo(RfqVendor::class); }
    public function rfqItem() { return $this->belongsTo(RfqItem::class); }
}
