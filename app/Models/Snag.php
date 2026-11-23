<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Snag: open -> rectified -> verified -> closed (blueprint §57). */
class Snag extends Model
{
    use Auditable;

    public const STATUSES = ['open' => 'Open', 'rectified' => 'Rectified', 'verified' => 'Verified', 'closed' => 'Closed'];
    public const NEXT = ['open' => 'rectified', 'rectified' => 'verified', 'verified' => 'closed'];

    protected $fillable = ['snag_no', 'project_id', 'qa_inspection_id', 'location', 'issue', 'trade', 'vendor_id', 'assigned_user_id', 'due_date', 'priority', 'status',
        'raised_by', 'rectified_at', 'rectified_by', 'verified_at', 'verified_by', 'closed_at', 'notes'];

    protected $casts = ['due_date' => 'date', 'rectified_at' => 'datetime', 'verified_at' => 'datetime', 'closed_at' => 'datetime'];

    public function project() { return $this->belongsTo(Project::class); }
    public function inspection() { return $this->belongsTo(QaInspection::class, 'qa_inspection_id'); }
    public function vendor() { return $this->belongsTo(Vendor::class); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_user_id'); }
    public function raiser() { return $this->belongsTo(User::class, 'raised_by'); }
    public function photos() { return $this->morphMany(SitePhoto::class, 'photoable'); }

    public function isOverdue(): bool { return $this->status === 'open' && $this->due_date && $this->due_date->isPast(); }

    protected static function booted()
    {
        static::creating(function (Snag $s) {
            $s->snag_no ??= 'SNAG-' . str_pad((string) ((static::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $s->raised_by ??= auth()->id();
        });
    }
}
