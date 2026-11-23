<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetailPayment extends Model
{
    protected $fillable = ['retail_order_id', 'payment_date', 'amount', 'mode', 'reference', 'bank_account_id', 'created_by'];

    protected $casts = ['payment_date' => 'date'];

    public function order() { return $this->belongsTo(RetailOrder::class, 'retail_order_id'); }
}
