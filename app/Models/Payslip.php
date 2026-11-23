<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payslip extends Model
{
    protected $fillable = ['payroll_run_id', 'staff_id', 'days_in_month', 'paid_days', 'lop_days', 'basic', 'hra', 'conveyance', 'special_allowance', 'other_allowance',
        'bonus', 'incentive', 'gross', 'reimbursement', 'pf_employee', 'esi_employee', 'professional_tax', 'tds', 'advance_recovery', 'other_deduction',
        'other_deduction_note', 'total_deductions', 'net_pay', 'pf_employer', 'esi_employer', 'workings'];

    protected $casts = ['workings' => 'array'];

    public function run() { return $this->belongsTo(PayrollRun::class, 'payroll_run_id'); }
    public function staff() { return $this->belongsTo(Staff::class); }

    public const EARNINGS = ['basic' => 'Basic', 'hra' => 'House rent allowance', 'conveyance' => 'Conveyance', 'special_allowance' => 'Special allowance',
        'other_allowance' => 'Other allowance', 'bonus' => 'Bonus', 'incentive' => 'Incentive'];
    public const DEDUCTIONS = ['pf_employee' => 'Provident fund (12%)', 'esi_employee' => 'ESI (0.75%)', 'professional_tax' => 'Professional tax',
        'tds' => 'Income tax (TDS)', 'advance_recovery' => 'Salary advance recovery', 'other_deduction' => 'Other deduction'];
}
