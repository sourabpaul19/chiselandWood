<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** QA/QC inspection against a checklist (blueprint §56). Failed points can raise snags. */
class QaInspection extends Model
{
    use Auditable;

    protected $fillable = ['inspection_no', 'project_id', 'wbs_id', 'qa_checklist_id', 'location', 'inspection_date', 'inspector_id', 'results', 'result',
        'rectification', 'status', 'closed_by', 'closed_at', 'closure_note'];

    protected $casts = ['inspection_date' => 'date', 'results' => 'array', 'closed_at' => 'datetime'];

    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function checklist() { return $this->belongsTo(QaChecklist::class, 'qa_checklist_id'); }
    public function inspector() { return $this->belongsTo(User::class, 'inspector_id'); }
    public function closer() { return $this->belongsTo(User::class, 'closed_by'); }
    public function snags() { return $this->hasMany(Snag::class); }
    public function photos() { return $this->morphMany(SitePhoto::class, 'photoable'); }

    public function failedPoints(): array { return array_values(array_filter($this->results ?? [], fn ($r) => ($r['result'] ?? '') === 'fail')); }

    protected static function booted()
    {
        static::creating(function (QaInspection $i) {
            $i->inspection_no ??= 'QC-' . str_pad((string) ((static::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
