<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Reimbursement;
use App\Models\SalaryAdvance;
use App\Models\StatutoryPayment;
use App\Notifications\AppNotification;
use App\Services\PayrollService;
use App\Support\CompanyContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Payroll (blueprint §54): monthly runs, payslips, statutory dues, salary advances and reimbursements. */
class PayrollController extends Controller
{
    public function __construct(private PayrollService $payroll) {}

    public function index()
    {
        $runs = PayrollRun::with(['approver', 'creator'])->orderByDesc('month')->get();

        return view('admin.payroll.index', ['runs' => $runs, 'next' => $this->nextMonth($runs),
            'claims' => Reimbursement::where('status', 'submitted')->count(), 'advances' => SalaryAdvance::where('status', 'requested')->count()]);
    }

    private function nextMonth($runs): string
    {
        $last = $runs->whereIn('status', ['approved', 'paid'])->max('month');

        return $last ? Carbon::createFromFormat('Y-m-d', $last . '-01')->addMonth()->format('Y-m') : today()->subMonth()->format('Y-m');
    }

    public function prepare(Request $r)
    {
        $d = $r->validate(['month' => 'required|date_format:Y-m']);
        $run = $this->payroll->prepare($d['month'], CompanyContext::id());

        return redirect()->route('admin.payroll.show', $run)->with('success', $run->label() . ': ' . $run->headcount . ' payslips worked out. Check them, then ask another person to approve.');
    }

    public function show(PayrollRun $payroll)
    {
        $payroll->load(['payslips.staff.user', 'payslips.staff.department', 'approver', 'creator', 'bank']);

        return view('admin.payroll.run', ['run' => $payroll, 'banks' => Account::money()->where('is_bank', true)]);
    }

    public function recompute(PayrollRun $payroll)
    {
        $run = $this->payroll->prepare($payroll->month, $payroll->company_id);

        return back()->with('success', 'Recalculated from the latest attendance, leave, salary structures, incentives and claims.');
    }

    /** Bonus / other deduction on a draft payslip. */
    public function updateSlip(Request $r, Payslip $payslip)
    {
        abort_unless($payslip->run->status === 'draft', 422, 'The payroll is approved - payslips are final.');
        $d = $r->validate(['bonus' => 'nullable|numeric|min:0', 'other_deduction' => 'nullable|numeric|min:0', 'other_deduction_note' => 'nullable|required_with:other_deduction|string|max:255']);
        $payslip->update(['bonus' => $d['bonus'] ?? 0, 'other_deduction' => $d['other_deduction'] ?? 0, 'other_deduction_note' => $d['other_deduction_note'] ?? null]);
        $this->payroll->computeSlip($payslip->run, $payslip->staff);
        $this->payroll->totals($payslip->run);

        return back()->with('success', $payslip->staff->name() . "'s payslip updated.");
    }

    public function approve(Request $r, PayrollRun $payroll)
    {
        $this->payroll->approve($payroll, $r->user());

        return back()->with('success', $payroll->label() . ' payroll approved and posted to the ledger. Payslips are now visible to staff.');
    }

    public function pay(Request $r, PayrollRun $payroll)
    {
        $d = $r->validate(['paid_on' => 'required|date|before_or_equal:today', 'bank_account_id' => 'required|exists:accounts,id', 'reference' => 'required|string|max:80'],
            ['reference.required' => 'Enter the bank batch / UTR reference.']);
        $this->payroll->pay($payroll, $d);

        return back()->with('success', 'Salaries of ' . inr($payroll->net_pay) . ' marked paid. Staff have been notified.');
    }

    public function payslip(Payslip $payslip)
    {
        return view('payroll.payslip', ['p' => $payslip->load(['run', 'staff.user', 'staff.department'])]);
    }

    /* ============================== Statutory dues ============================== */

    public function statutory()
    {
        $runs = PayrollRun::with('payslips')->whereIn('status', ['approved', 'paid'])->orderByDesc('month')->limit(12)->get();
        $paid = StatutoryPayment::get()->keyBy(fn ($p) => $p->kind . $p->period);
        $due = config('payroll.due');
        $rows = $runs->map(function ($run) use ($paid, $due) {
            $p = $run->payslips;
            $next = $run->monthStart()->addMonthNoOverflow();
            $mk = fn ($kind, $amt, $day) => (object) ['kind' => $kind, 'amount' => round($amt, 2), 'due' => $next->copy()->day($day), 'payment' => $paid[$kind . $run->month] ?? null];

            return (object) ['run' => $run, 'items' => [
                $mk('pf', $p->sum('pf_employee') + $p->sum('pf_employer'), $due['pf']),
                $mk('esi', $p->sum('esi_employee') + $p->sum('esi_employer'), $due['esi']),
                $mk('pt', $p->sum('professional_tax'), $due['pt']),
            ], 'tds' => round($p->sum('tds'), 2)];
        });

        return view('admin.payroll.statutory', ['rows' => $rows, 'banks' => Account::money()->where('is_bank', true)]);
    }

    public function storeStatutory(Request $r)
    {
        $d = $r->validate(['kind' => ['required', Rule::in(array_keys(StatutoryPayment::KINDS))], 'period' => 'required|date_format:Y-m', 'amount' => 'required|numeric|min:1',
            'paid_on' => 'required|date|before_or_equal:today', 'reference' => 'required|string|max:40', 'bank_account_id' => 'required|exists:accounts,id']);
        abort_if(StatutoryPayment::where('kind', $d['kind'])->where('period', $d['period'])->exists(), 422, 'Already recorded for that month.');
        StatutoryPayment::create($d + ['company_id' => CompanyContext::id(), 'created_by' => auth()->id()]);

        return back()->with('success', StatutoryPayment::KINDS[$d['kind']] . ' for ' . Carbon::parse($d['period'] . '-01')->format('M Y') . ' recorded and posted.');
    }

    /* ============================== Advances & reimbursements ============================== */

    public function claims()
    {
        return view('admin.payroll.claims', [
            'advances' => SalaryAdvance::with(['staff.user', 'approver'])->orderByRaw("FIELD(status, 'requested', 'approved', 'paid', 'recovered', 'rejected')")->latest('id')->get(),
            'reimbursements' => Reimbursement::with(['staff.user', 'project', 'decider'])->orderByRaw("FIELD(status, 'submitted', 'approved', 'paid', 'rejected')")->latest('claim_date')->limit(60)->get(),
            'banks' => Account::money(),
        ]);
    }

    public function decideAdvance(Request $r, SalaryAdvance $advance)
    {
        abort_unless($advance->status === 'requested', 422);
        abort_if($advance->staff?->user_id === $r->user()->id, 422, 'You cannot approve your own advance.');
        $d = $r->validate(['decision' => 'required|in:approved,rejected', 'monthly_recovery' => 'nullable|numeric|min:1']);
        $advance->update(['status' => $d['decision'], 'approved_by' => $r->user()->id, 'approved_at' => now()] + (isset($d['monthly_recovery']) ? ['monthly_recovery' => $d['monthly_recovery']] : []));
        $advance->staff?->user?->notify(new AppNotification($d['decision'] === 'approved' ? 'approved' : 'rejected', 'Salary advance ' . $d['decision'], inr($advance->amount), route('me.index')));

        return back()->with('success', 'Advance ' . $d['decision'] . '.');
    }

    public function payAdvance(Request $r, SalaryAdvance $advance)
    {
        abort_unless($advance->status === 'approved', 422, 'Approve the advance first.');
        $d = $r->validate(['paid_on' => 'required|date|before_or_equal:today', 'mode' => 'required|in:NEFT,IMPS,UPI,Cheque,Cash', 'reference' => 'nullable|required_unless:mode,Cash|string|max:80',
            'bank_account_id' => 'required|exists:accounts,id'], ['reference.required_unless' => 'Enter the UTR / cheque number.']);
        $advance->update($d + ['status' => 'paid']);

        return back()->with('success', 'Advance of ' . inr($advance->amount) . ' paid to ' . $advance->staff->name() . ' - recovered at ' . inr($advance->monthly_recovery) . ' a month from salary.');
    }

    public function decideClaim(Request $r, Reimbursement $claim)
    {
        abort_unless($claim->status === 'submitted', 422);
        abort_if($claim->staff?->user_id === $r->user()->id, 422, 'You cannot approve your own claim.');
        $d = $r->validate(['decision' => 'required|in:approved,rejected', 'note' => 'nullable|required_if:decision,rejected|string|max:500'], ['note.required_if' => 'Say why it is rejected.']);
        $claim->update(['status' => $d['decision'], 'decided_by' => $r->user()->id, 'decided_at' => now(), 'decision_note' => $d['note'] ?? null]);
        $claim->staff?->user?->notify(new AppNotification($d['decision'] === 'approved' ? 'approved' : 'rejected', 'Claim ' . $d['decision'] . ': ' . inr($claim->amount),
            $d['decision'] === 'approved' ? 'Paid with your next salary' : ($d['note'] ?? ''), route('me.index')));

        return back()->with('success', 'Claim of ' . inr($claim->amount) . ' ' . $d['decision'] . ($d['decision'] === 'approved' ? ' - it is paid with the next salary.' : '.'));
    }

    public function claimReceipt(Reimbursement $claim)
    {
        abort_unless($claim->receipt_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($claim->receipt_path), 404);
        $u = auth()->user();
        abort_unless($claim->staff?->user_id === $u->id || $u->hasPermission('payroll.view'), 403);

        return response()->file(\Illuminate\Support\Facades\Storage::disk('local')->path($claim->receipt_path));
    }
}
