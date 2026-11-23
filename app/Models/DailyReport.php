<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class DailyReport extends Model
{
    use Auditable;

    public const WEATHER = ['Sunny', 'Cloudy', 'Rain', 'Heavy rain', 'Hot', 'Cold / fog'];
    public const TRADES = ['Mason', 'Carpenter', 'Electrician', 'Plumber', 'Painter', 'Fabricator', 'Tile mason', 'Helper', 'Supervisor', 'Engineer'];

    protected $fillable = ['project_id', 'report_date', 'weather', 'work_completed', 'materials_received', 'issues', 'safety_notes', 'client_instructions', 'tomorrow_plan',
        'status', 'created_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected $casts = ['report_date' => 'date', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function project() { return $this->belongsTo(Project::class); }
    public function manpower() { return $this->hasMany(DprManpower::class); }
    public function progress() { return $this->hasMany(DprProgress::class); }
    public function photos() { return $this->morphMany(SitePhoto::class, 'photoable'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function manDays(): float { return (float) $this->manpower->sum(fn ($m) => $m->headcount * ($m->hours / 8)); }
    public function labourCost(): float { return (float) $this->manpower->sum(fn ($m) => $m->headcount * ($m->hours / 8) * $m->rate); }
    public function isEditable(): bool { return $this->status === 'draft'; }
}
