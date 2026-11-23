<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class ScheduleActivity extends Model
{
    use Auditable;

    protected $fillable = ['project_id', 'wbs_id', 'code', 'name', 'uom', 'planned_qty', 'completed_qty', 'start_date', 'end_date', 'actual_start', 'actual_finish',
        'predecessors', 'responsible_user_id', 'sort'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'actual_start' => 'date', 'actual_finish' => 'date', 'predecessors' => 'array',
        'planned_qty' => 'decimal:3', 'completed_qty' => 'decimal:3'];

    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function responsible() { return $this->belongsTo(User::class, 'responsible_user_id'); }
    public function progressEntries() { return $this->hasMany(DprProgress::class); }

    public function durationDays(): int { return (int) $this->start_date->diffInDays($this->end_date) + 1; }

    /** Actual % from quantities (100 once finished). */
    public function actualPct(): int
    {
        if ($this->actual_finish) {
            return 100;
        }

        return (float) $this->planned_qty > 0 ? (int) min(100, round((float) $this->completed_qty / (float) $this->planned_qty * 100)) : 0;
    }

    /** Planned % today from the planned dates. */
    public function plannedPct(): int
    {
        $today = now()->startOfDay();
        if ($today->lt($this->start_date)) {
            return 0;
        }
        if ($today->gte($this->end_date)) {
            return 100;
        }

        return (int) round(($this->start_date->diffInDays($today) + 1) / $this->durationDays() * 100);
    }

    /** Days late: finished after the end date, or past it and not finished. */
    public function delayDays(): int
    {
        if ($this->actual_finish) {
            return max(0, (int) $this->end_date->diffInDays($this->actual_finish, false));
        }

        return now()->startOfDay()->gt($this->end_date) ? (int) $this->end_date->diffInDays(now()->startOfDay()) : 0;
    }
}
