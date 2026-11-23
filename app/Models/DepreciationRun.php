<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DepreciationRun extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'period_from', 'period_to', 'amount', 'lines', 'created_by'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'lines' => 'array'];

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
