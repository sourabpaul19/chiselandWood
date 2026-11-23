<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class LeaveRequest extends Model
{
    use Auditable;

    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];
    public const TONES = ['pending' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'cancelled' => 'muted'];

    protected $fillable = ['staff_id', 'leave_type_id', 'from_date', 'to_date', 'half_day', 'days', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'];

    protected $casts = ['from_date' => 'date', 'to_date' => 'date', 'half_day' => 'boolean', 'decided_at' => 'datetime'];

    public function staff() { return $this->belongsTo(Staff::class); }
    public function type() { return $this->belongsTo(LeaveType::class, 'leave_type_id'); }
    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
}
