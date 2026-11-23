<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientRaBillItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['client_ra_bill_id', 'wbs_id', 'variation_id', 'description', 'contract_amount', 'previous_pct', 'cumulative_pct', 'amount', 'sort'];

    public function bill() { return $this->belongsTo(ClientRaBill::class, 'client_ra_bill_id'); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }

    public function thisPct(): float { return round((float) $this->cumulative_pct - (float) $this->previous_pct, 2); }
}
