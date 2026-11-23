<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Request for information (blueprint §25): open -> under review -> answered -> closed. */
class Rfi extends Model
{
    use Auditable;

    public const STATUSES = ['open' => 'Open', 'under_review' => 'Under review', 'answered' => 'Answered', 'closed' => 'Closed'];

    protected $fillable = ['rfi_no', 'project_id', 'wbs_id', 'drawing_id', 'subject', 'question', 'raised_by', 'raised_on', 'responsible_user_id', 'due_date',
        'response', 'responded_by', 'responded_at', 'status'];

    protected $casts = ['raised_on' => 'date', 'due_date' => 'date', 'responded_at' => 'datetime'];

    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function drawing() { return $this->belongsTo(Drawing::class); }
    public function raiser() { return $this->belongsTo(User::class, 'raised_by'); }
    public function responsible() { return $this->belongsTo(User::class, 'responsible_user_id'); }
    public function responder() { return $this->belongsTo(User::class, 'responded_by'); }

    public function isOverdue(): bool { return in_array($this->status, ['open', 'under_review'], true) && $this->due_date && $this->due_date->isPast(); }

    protected static function booted()
    {
        static::creating(function (Rfi $r) {
            $r->rfi_no ??= 'RFI-' . str_pad((string) ((static::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $r->raised_by ??= auth()->id();
        });
    }
}
