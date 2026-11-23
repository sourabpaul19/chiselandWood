<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetailReturn extends Model
{
    protected $fillable = ['return_no', 'retail_order_id', 'return_date', 'lines', 'taxable', 'gst', 'total', 'settlement', 'refund_mode', 'bank_account_id', 'reason', 'created_by'];

    protected $casts = ['return_date' => 'date', 'lines' => 'array'];

    public function order() { return $this->belongsTo(RetailOrder::class, 'retail_order_id'); }

    protected static function booted()
    {
        static::creating(function (RetailReturn $r) {
            $r->return_no ??= next_doc_no('retail_returns', 'return_no', 'SR-');
            $r->created_by ??= auth()->id();
        });
    }
}
