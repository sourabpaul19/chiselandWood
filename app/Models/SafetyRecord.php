<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SafetyRecord extends Model
{
    use Auditable;

    public const TYPES = ['ppe_check' => 'PPE check', 'toolbox_talk' => 'Toolbox meeting', 'incident' => 'Incident', 'near_miss' => 'Near miss',
        'inspection' => 'Safety inspection', 'work_at_height' => 'Work at height permit', 'electrical' => 'Electrical safety', 'fire' => 'Fire safety',
        'contractor_compliance' => 'Contractor compliance'];
    protected $fillable = ['project_id', 'type', 'record_date', 'title', 'description', 'severity', 'people_count', 'compliant', 'injury', 'lost_hours', 'corrective_action', 'status', 'recorded_by'];
    protected $casts = ['record_date' => 'date', 'compliant' => 'boolean', 'injury' => 'boolean'];
    public function project() { return $this->belongsTo(Project::class); }
    public function recorder() { return $this->belongsTo(User::class, 'recorded_by'); }
    public function photos() { return $this->morphMany(SitePhoto::class, 'photoable'); }
    public function isEvent(): bool { return in_array($this->type, ['incident', 'near_miss'], true); }
}
