<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SalaryAdvance extends Model
{
    use Auditable;

    public const STATUSES = ['requested' => 'Requested', 'approved' => 'Approved', 'paid' => 'Recovering', 'recovered' => 'Recovered', 'rejected' => 'Rejected'];
    public const TONES = ['requested' => 'warn', 'approved' => 'info', 'paid' => 'info', 'recovered' => 'pos', 'rejected' => 'neg'];

    protected $fillable = ['staff_id', 'amount', 'monthly_recovery', 'reason', 'status', 'paid_on', 'mode', 'reference', 'bank_account_id', 'approved_by', 'approved_at'];

    protected $casts = ['paid_on' => 'date', 'approved_at' => 'datetime'];

    public function staff() { return $this->belongsTo(Staff::class); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }

    /** Recovered so far through payslips (on approved / paid payroll runs). */
    public function recovered(?int $exceptPayslipId = null): float
    {
        return round((float) Payslip::where('staff_id', $this->staff_id)->when($exceptPayslipId, fn ($q) => $q->where('id', '!=', $exceptPayslipId))
            ->whereHas('run', fn ($q) => $q->where('month', '>=', $this->paid_on?->format('Y-m') ?? '0000-00'))
            ->get()->sum(fn ($p) => (float) (($p->workings['advances'][$this->id] ?? 0))), 2);
    }

    public function outstanding(?int $exceptPayslipId = null): float
    {
        return $this->status === 'paid' ? round(max(0, (float) $this->amount - $this->recovered($exceptPayslipId)), 2) : 0;
    }
}
