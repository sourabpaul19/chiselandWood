<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class DrawingRevision extends Model
{
    use Auditable;

    protected $fillable = ['drawing_id', 'revision', 'revision_date', 'designer_id', 'path', 'original_name', 'change_note', 'status', 'review_comment', 'reviewed_by', 'reviewed_at'];
    protected $casts = ['revision_date' => 'date', 'reviewed_at' => 'datetime'];
    public function drawing() { return $this->belongsTo(Drawing::class); }
    public function designer() { return $this->belongsTo(User::class, 'designer_id'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
