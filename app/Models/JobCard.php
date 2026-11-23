<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobCard extends Model
{
    protected $fillable = ['production_order_id', 'sequence', 'operation', 'workstation', 'staff_id', 'worker_name', 'planned_hours', 'actual_hours', 'rate_per_hour', 'status',
        'started_at', 'finished_at', 'notes'];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function order() { return $this->belongsTo(ProductionOrder::class, 'production_order_id'); }
    public function staff() { return $this->belongsTo(Staff::class); }
    public function cost(): float { return round((float) ($this->actual_hours ?? 0) * (float) $this->rate_per_hour, 2); }
}
