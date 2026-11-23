<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalRuleStep extends Model
{
    public $timestamps = false;

    protected $fillable = ['approval_rule_id', 'sequence', 'access_role_id', 'user_id', 'min_amount', 'label'];

    public function role() { return $this->belongsTo(AccessRole::class, 'access_role_id'); }
    public function user() { return $this->belongsTo(User::class); }
}
