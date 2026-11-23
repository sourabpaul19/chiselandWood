<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class IncentiveAward extends Model
{
    use Auditable;

    public const STATUSES = ['calculated' => 'Calculated', 'approved' => 'Approved - paid with salary', 'rejected' => 'Not approved', 'paid' => 'Paid'];
    public const TONES = ['calculated' => 'warn', 'approved' => 'info', 'rejected' => 'neg', 'paid' => 'pos'];

    protected $fillable = ['incentive_plan_id', 'staff_id', 'period', 'period_from', 'period_to', 'base_amount', 'score', 'amount', 'breakdown', 'status', 'approved_by', 'approved_at', 'note', 'payslip_id'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'breakdown' => 'array', 'approved_at' => 'datetime'];

    public function plan() { return $this->belongsTo(IncentivePlan::class, 'incentive_plan_id'); }
    public function staff() { return $this->belongsTo(Staff::class); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
