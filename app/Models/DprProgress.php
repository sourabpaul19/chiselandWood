<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DprProgress extends Model
{
    public $timestamps = false;
    protected $table = 'dpr_progress';
    protected $fillable = ['daily_report_id', 'schedule_activity_id', 'quantity', 'note'];
    protected $casts = ['quantity' => 'decimal:3'];
    public function activity() { return $this->belongsTo(ScheduleActivity::class, 'schedule_activity_id'); }
    public function report() { return $this->belongsTo(DailyReport::class, 'daily_report_id'); }
}
