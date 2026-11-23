<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeadStatus extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'status', 'position', 'color', 'is_won', 'is_lost'];

    protected $casts = ['is_won' => 'boolean', 'is_lost' => 'boolean'];

    public function leads()
    {
        return $this->hasMany(Lead::class, 'lead_status_id');
    }

    /** Active stages in pipeline order. */
    public static function pipeline()
    {
        return static::where('status', 'active')->orderBy('position')->orderBy('id')->get();
    }

    public function colorOr(string $fallback = '#6f6a64'): string
    {
        return $this->color ?: $fallback;
    }
}
