<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class WbsTemplate extends Model
{
    use Auditable;

    protected $fillable = ['name', 'project_type_id', 'description', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    public function items() { return $this->hasMany(WbsTemplateItem::class)->orderBy('sort'); }
    public function projectType() { return $this->belongsTo(ProjectType::class); }

    /** Template for a project: the one for its project type, else the default. */
    public static function forProject(Project $project): ?self
    {
        return ($project->project_type_id ? static::where('project_type_id', $project->project_type_id)->first() : null)
            ?? static::where('is_default', true)->first()
            ?? static::first();
    }
}
