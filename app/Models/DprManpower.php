<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DprManpower extends Model
{
    public $timestamps = false;
    protected $table = 'dpr_manpower';
    protected $fillable = ['daily_report_id', 'trade', 'vendor_id', 'headcount', 'hours', 'rate'];
    public function vendor() { return $this->belongsTo(Vendor::class); }
}
