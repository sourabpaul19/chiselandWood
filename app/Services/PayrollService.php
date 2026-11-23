<?php

namespace App\Services;

use App\Models\IncentiveAward;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Reimbursement;
use App\Models\SalaryAdvance;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\AppNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly payroll (blueprint §54): pro-rated salary, PF, ESI, professional tax, TDS on projected annual income,
 * bonus, approved incentives, advance recovery and reimbursements -> net pay. Rules come from config/payroll.php.
 * Draft -> approved (by someone other than the preparer; posts the salary journal) -> paid (posts the bank payment).
 */
class PayrollService
{
    public function __construct(private AttendanceService $att) {}

    /** Create (or refresh) the draft run for a month with every employee on the payroll. */
    public function prepare(string $ym, ?int $companyId = null): PayrollRun
    {
        $companyId ??= (int) DB::table('companies')->where('is_default', true)->value('id');
        $start = Carbon::createFromFormat('Y-m-d', $ym . '-01')->startOfDay();
        if ($start->gt(today()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => 'Payroll can be prepared for this month or earlier.']);
        }
        $run = PayrollRun::withoutGlobalScope('company')->firstOrCreate(['company_id' => $companyId, 'month' => $ym], ['status' => 'draft', 'created_by' => auth()->id()]);
        abort_unless($run->status === 'draft', 422, 'The ' . $run->label() . ' payroll is already ' . $run->status . '.');
        $eligible = Staff::with(['user', 'salaryStructures'])->where('company_id', $companyId)->get()
            ->filter(fn ($s) => $s->isOnPayroll($start->copy()->endOfMonth()) && $s->structureOn($start->copy()->endOfMonth()));
        DB::transaction(function () use ($run, $eligible) {
            $keep = [];
            foreach ($eligible as $s) {
                $keep[] = $this->computeSlip($run, $s)->id;
            }
            foreach ($run->payslips()->whereNotIn('id', $keep)->get() as $old) {
                $this->release($old);
                $old->delete();
            }
            $this->totals($run);
        });

        return $run->fresh();
    }

    /** Work out one payslip. Manual bonus / other deduction already on the slip are kept. */
    public function computeSlip(PayrollRun $run, Staff $s): Payslip
    {
        $start = $run->monthStart();
        $end = $start->copy()->endOfMonth();
        $st = $s->structureOn($end);
        $slip = Payslip::firstOrNew(['payroll_run_id' => $run->id, 'staff_id' => $s->id]);
        if ($slip->exists) {
            $this->release($slip);
        }
        $reg = $this->att->month($s, $run->month);
        $dim = $reg['days_in_month'];
        $paid = $reg['paid_days'];
        $f = $dim ? $paid / $dim : 0;
        $e = fn ($v) => round((float) $v * $f, 0);
        $earn = ['basic' => $e($st->basic), 'hra' => $e($st->hra), 'conveyance' => $e($st->conveyance), 'special_allowance' => $e($st->special_allowance), 'other_allowance' => $e($st->other_allowance)];
        $bonus = round((float) ($slip->bonus ?? 0), 0);

        // Approved incentives and reimbursements not yet paid
        $slip->fill(['days_in_month' => $dim, 'paid_days' => $paid, 'lop_days' => $reg['lop']])->fill($earn)->save();
        $awards = IncentiveAward::where('staff_id', $s->id)->where('status', 'approved')->whereNull('payslip_id')->get();
        $incentive = round((float) $awards->sum('amount'), 0);
        $reimb = Reimbursement::where('staff_id', $s->id)->where('status', 'approved')->whereNull('payslip_id')->where('claim_date', '<=', $end->toDateString())->get();
        $gross = array_sum($earn) + $bonus + $incentive;

        // PF on basic (up to the wage ceiling), ESI when the fixed monthly gross is within the threshold, PT by slab
        $pfc = config('payroll.pf');
        $pfBase = $st->pf_applicable ? ($pfc['cap_at_ceiling'] ? min($earn['basic'], $pfc['wage_ceiling']) : $earn['basic']) : 0;
        $pfEe = round($pfBase * $pfc['employee_rate'] / 100);
        $pfEr = round($pfBase * $pfc['employer_rate'] / 100);
        $esic = config('payroll.esi');
        $esiApplies = $st->gross() <= $esic['threshold'];
        $esiEe = $esiApplies ? (int) ceil($gross * $esic['employee_rate'] / 100) : 0;
        $esiEr = $esiApplies ? (int) ceil($gross * $esic['employer_rate'] / 100) : 0;
        $pt = $st->pt_applicable ? $this->professionalTax($gross) : 0;
        [$tds, $taxWork] = $this->monthlyTds($s, $run, $gross, $st->gross());

        // Advance recovery: the monthly instalment, never more than outstanding or take-home
        $advLines = [];
        $room = max(0, $gross + $reimb->sum('amount') - $pfEe - $esiEe - $pt - $tds - (float) ($slip->other_deduction ?? 0));
        foreach (SalaryAdvance::where('staff_id', $s->id)->where('status', 'paid')->orderBy('paid_on')->get() as $adv) {
            $take = min((float) $adv->monthly_recovery, $adv->outstanding($slip->id), $room);
            if ($take > 0) {
                $advLines[$adv->id] = round($take, 0);
                $room -= $take;
            }
        }
        $advance = array_sum($advLines);
        $other = round((float) ($slip->other_deduction ?? 0), 0);
        $ded = $pfEe + $esiEe + $pt + $tds + $advance + $other;
        $slip->update([
            'bonus' => $bonus, 'incentive' => $incentive, 'gross' => $gross, 'reimbursement' => round((float) $reimb->sum('amount'), 2),
            'pf_employee' => $pfEe, 'esi_employee' => $esiEe, 'professional_tax' => $pt, 'tds' => $tds, 'advance_recovery' => $advance, 'other_deduction' => $other,
            'total_deductions' => $ded, 'net_pay' => round($gross + (float) $reimb->sum('amount') - $ded, 2), 'pf_employer' => $pfEr, 'esi_employer' => $esiEr,
            'workings' => ['structure' => ['id' => $st->id, 'from' => $st->effective_from->toDateString(), 'gross' => $st->gross()],
                'attendance' => $reg['totals'] + ['days_in_month' => $dim, 'paid_days' => $paid],
                'pf' => ['base' => $pfBase, 'rate' => $pfc['employee_rate'], 'ceiling' => $pfc['cap_at_ceiling'] ? $pfc['wage_ceiling'] : null, 'applicable' => (bool) $st->pf_applicable],
                'esi' => ['applies' => $esiApplies, 'threshold' => $esic['threshold'], 'fixed_gross' => $st->gross()],
                'tax' => $taxWork, 'advances' => $advLines,
                'incentives' => $awards->map(fn ($a) => ['id' => $a->id, 'period' => $a->period, 'plan' => $a->plan?->name, 'amount' => (float) $a->amount])->values()->all(),
                'reimbursements' => $reimb->map(fn ($r) => ['id' => $r->id, 'date' => $r->claim_date->toDateString(), 'category' => $r->category, 'amount' => (float) $r->amount, 'project_id' => $r->project_id])->values()->all()],
        ]);
        IncentiveAward::whereIn('id', $awards->pluck('id'))->update(['payslip_id' => $slip->id]);
        Reimbursement::whereIn('id', $reimb->pluck('id'))->update(['payslip_id' => $slip->id]);

        return $slip->fresh();
    }

    /** Free incentives and reimbursements a draft slip had picked up (before recomputing or removing it). */
    private function release(Payslip $slip): void
    {
        IncentiveAward::where('payslip_id', $slip->id)->where('status', 'approved')->update(['payslip_id' => null]);
        Reimbursement::where('payslip_id', $slip->id)->where('status', 'approved')->update(['payslip_id' => null]);
    }

    public function professionalTax(float $gross): int
    {
        foreach (config('payroll.professional_tax.slabs') as [$upTo, $tax]) {
            if ($gross <= $upTo) {
                return (int) $tax;
            }
        }

        return 0;
    }

    /** Annual income tax (new regime) on taxable income, with the 87A rebate and marginal relief, plus cess. */
    public function annualTax(float $taxable): float
    {
        $c = config('payroll.income_tax');
        $tax = 0;
        $prev = 0;
        foreach ($c['slabs'] as [$upTo, $rate]) {
            if ($taxable > $prev) {
                $tax += (min($taxable, $upTo) - $prev) * $rate / 100;
            }
            $prev = $upTo;
        }
        if ($taxable <= $c['rebate_limit']) {
            $tax = 0;
        } else {
            $tax = min($tax, $taxable - $c['rebate_limit']);   // marginal relief just above the rebate limit
        }

        return round($tax * (1 + $c['cess'] / 100), 0);
    }

    /** TDS for the month = (tax on projected annual salary - TDS already deducted this year) / months left. */
    public function monthlyTds(Staff $s, PayrollRun $run, float $gross, float $fixedGross): array
    {
        $m = $run->monthStart();
        [$fyStart, $fyEnd] = FinancialStatements::fy($m);
        $prior = Payslip::where('staff_id', $s->id)->whereHas('run', fn ($q) => $q->where('month', '>=', $fyStart->format('Y-m'))->where('month', '<', $run->month))->get();
        $left = (int) $m->diffInMonths($fyEnd->copy()->startOfMonth()) + 1;   // incl. this month
        // Months of this year before payroll ran here (or before joining): salary at the structure rate if employed then;
        // their tax is taken as already deducted by the earlier process, pro rata
        $before = 0;
        $beforeGross = 0.0;
        for ($x = $fyStart->copy(); $x->lt($m); $x->addMonth()) {
            if ($prior->contains(fn ($p) => $p->run && $p->run->month === $x->format('Y-m'))) {
                continue;
            }
            $st = $s->structureOn($x->copy()->endOfMonth());
            if ($st && (!$s->date_of_joining || $s->date_of_joining->lte($x->copy()->endOfMonth()))) {
                $before++;
                $beforeGross += $st->gross();
            }
        }
        $projected = (float) $prior->sum('gross') + $beforeGross + $gross + $fixedGross * ($left - 1);
        $taxable = max(0, $projected - config('payroll.income_tax.standard_deduction'));
        $annual = $this->annualTax($taxable);
        $assumed = $projected > 0 ? round($annual * $beforeGross / $projected, 0) : 0;
        $paid = (float) $prior->sum('tds') + $assumed;
        // Rates are the new regime (the default); old-regime declarations are not captured yet, so it is applied to everyone
        $tds = max(0, round(($annual - $paid) / $left, 0));

        return [$tds, ['regime' => $s->tax_regime, 'ytd_gross' => (float) $prior->sum('gross') + $beforeGross, 'months_before_system' => $before, 'tds_before_system' => $assumed, 'months_left' => $left, 'projected_income' => round($projected),
            'standard_deduction' => config('payroll.income_tax.standard_deduction'), 'taxable' => round($taxable), 'annual_tax' => $annual, 'tds_so_far' => $paid]];
    }

    public function totals(PayrollRun $run): void
    {
        $p = $run->payslips()->get();
        $run->update(['gross' => $p->sum('gross') + $p->sum('reimbursement'), 'deductions' => $p->sum('total_deductions'), 'net_pay' => $p->sum('net_pay'),
            'employer_cost' => $p->sum('gross') + $p->sum('pf_employer') + $p->sum('esi_employer'), 'headcount' => $p->count()]);
    }

    /** A second person approves: the salary journal posts and payslips become visible to staff. */
    public function approve(PayrollRun $run, User $by): void
    {
        abort_unless($run->status === 'draft', 422, 'Already ' . $run->status . '.');
        abort_if($run->created_by === $by->id && !$by->isSuperAdmin(), 422, 'You prepared this payroll - another person must approve it.');
        abort_if($run->payslips()->where('net_pay', '<', 0)->exists(), 422, 'A payslip has negative net pay - fix it first.');
        DB::transaction(function () use ($run, $by) {
            $run->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
            IncentiveAward::whereIn('payslip_id', $run->payslips()->pluck('id'))->update(['status' => 'paid']);
            Reimbursement::whereIn('payslip_id', $run->payslips()->pluck('id'))->update(['status' => 'paid']);
            foreach (SalaryAdvance::where('status', 'paid')->get() as $adv) {
                if ($adv->outstanding() <= 0) {
                    $adv->update(['status' => 'recovered']);
                }
            }
        });
    }

    public function pay(PayrollRun $run, array $d): void
    {
        abort_unless($run->status === 'approved', 422, 'Approve the payroll first.');
        DB::transaction(function () use ($run, $d) {
            $run->update(['status' => 'paid', 'paid_on' => $d['paid_on'], 'bank_account_id' => $d['bank_account_id'], 'payment_reference' => $d['reference'] ?? null]);
            app(AccountingService::class)->postPayrollPayment($run->fresh());
        });
        foreach ($run->payslips()->with('staff.user')->get() as $p) {
            $p->staff?->user?->notify(new AppNotification('approved', 'Salary for ' . $run->label() . ' paid', inr($p->net_pay) . ' credited to your bank', route('me.payslip', $p)));
        }
    }
}
