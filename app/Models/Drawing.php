<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Drawing extends Model
{
    use Auditable;

    public const DISCIPLINES = ['Architectural', 'Interior layout', 'Furniture', 'Electrical', 'Plumbing', 'HVAC', 'False ceiling (RCP)', 'Flooring', 'Elevation', 'Details'];
    protected $fillable = ['project_id', 'drawing_no', 'title', 'discipline', 'current_revision_id'];
    public function project() { return $this->belongsTo(Project::class); }
    public function revisions() { return $this->hasMany(DrawingRevision::class)->latest('id'); }
    public function current() { return $this->belongsTo(DrawingRevision::class, 'current_revision_id'); }
    public function rfis() { return $this->hasMany(Rfi::class); }
}
