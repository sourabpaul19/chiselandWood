<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class PayrollRun extends Model
{
    use BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'approved' => 'Approved', 'paid' => 'Paid'];
    public const TONES = ['draft' => 'warn', 'approved' => 'info', 'paid' => 'pos'];

    protected $fillable = ['company_id', 'month', 'status', 'gross', 'deductions', 'net_pay', 'employer_cost', 'headcount', 'created_by', 'approved_by', 'approved_at',
        'paid_on', 'bank_account_id', 'payment_reference'];

    protected $casts = ['approved_at' => 'datetime', 'paid_on' => 'date'];

    public function payslips() { return $this->hasMany(Payslip::class); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function bank() { return $this->belongsTo(Account::class, 'bank_account_id'); }

    public function monthStart(): Carbon { return Carbon::createFromFormat('Y-m-d', $this->month . '-01')->startOfDay(); }
    public function label(): string { return $this->monthStart()->format('F Y'); }
}
