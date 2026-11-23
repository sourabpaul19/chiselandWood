<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['approval_request_id', 'step', 'user_id', 'action', 'comment', 'is_override'];

    protected $casts = ['is_override' => 'boolean'];

    public function user() { return $this->belongsTo(User::class); }
}
