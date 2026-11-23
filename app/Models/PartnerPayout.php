<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerPayout extends Model
{
    protected $fillable = ['partner_id', 'payout_date', 'amount', 'mode', 'reference', 'bank_account_id', 'note', 'created_by'];

    protected $casts = ['payout_date' => 'date'];

    public function partner() { return $this->belongsTo(Partner::class); }
}
