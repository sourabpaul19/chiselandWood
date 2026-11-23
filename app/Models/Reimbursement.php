<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Reimbursement extends Model
{
    use Auditable;

    public const CATEGORIES = ['travel' => 'Travel & conveyance', 'site_purchase' => 'Site purchase', 'food' => 'Food & client meeting', 'mobile' => 'Mobile & internet', 'other' => 'Other'];
    public const STATUSES = ['submitted' => 'Submitted', 'approved' => 'Approved - paid with salary', 'rejected' => 'Rejected', 'paid' => 'Paid'];
    public const TONES = ['submitted' => 'warn', 'approved' => 'info', 'rejected' => 'neg', 'paid' => 'pos'];

    protected $fillable = ['staff_id', 'claim_date', 'category', 'amount', 'description', 'project_id', 'receipt_path', 'status', 'decided_by', 'decided_at', 'decision_note', 'payslip_id'];

    protected $casts = ['claim_date' => 'date', 'decided_at' => 'datetime'];

    public function staff() { return $this->belongsTo(Staff::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
}
