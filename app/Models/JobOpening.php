<?php

namespace App\Models;

use App\Support\WebHtml;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class JobOpening extends Model
{
    use SoftDeletes;

    public const TYPES = ['Full time', 'Part time', 'Contract', 'Internship'];

    protected $fillable = ['title', 'slug', 'department', 'location', 'employment_type', 'experience', 'summary', 'description', 'is_open', 'sort', 'wp_id'];

    protected $casts = ['is_open' => 'boolean'];

    protected static function booted()
    {
        static::saving(function (JobOpening $j) {
            $j->description = WebHtml::clean($j->description);
            $base = Str::slug($j->slug ?: $j->title) ?: 'job';
            $slug = $base;
            for ($i = 2; static::withTrashed()->where('slug', $slug)->where('id', '!=', $j->id ?? 0)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }
            $j->slug = $slug;
        });
    }

    public function applications() { return $this->hasMany(JobApplication::class); }

    public function scopeOpen($q) { return $q->where('is_open', true)->orderBy('sort')->orderBy('title'); }

    public function summaryText(): string { return $this->summary ?: WebHtml::text($this->description, 140); }
}
