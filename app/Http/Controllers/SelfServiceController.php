<?php

namespace App\Http\Controllers;

use App\Models\IncentiveAward;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Payslip;
use App\Models\Project;
use App\Models\Reimbursement;
use App\Models\SalaryAdvance;
use App\Models\Staff;
use App\Notifications\AppNotification;
use App\Services\AttendanceService;
use Illuminate\Http\Request;

/** "My pay & leave" for every employee - back office and staff portal (blueprint §53-55). */
class SelfServiceController extends Controller
{
    public function __construct(private AttendanceService $att) {}

    private function me(): Staff
    {
        $s = Staff::forUser(auth()->user());
        abort_unless($s, 404, 'There is no employee record for your login yet - ask HR to add you.');

        return $s;
    }

    public function index()
    {
        $s = $this->me()->load(['manager.user', 'department']);
        $team = LeaveRequest::with(['staff.user', 'type'])->where('status', 'pending')
            ->whereIn('staff_id', Staff::where('reporting_manager_id', $s->id)->pluck('id'))->orderBy('from_date')->get();

        return view('me.index', [
            's' => $s, 'balances' => $this->att->balances($s), 'month' => $this->att->month($s, today()->format('Y-m')),
            'leaves' => LeaveRequest::with('type')->where('staff_id', $s->id)->latest('from_date')->limit(12)->get(),
            'payslips' => Payslip::with('run')->where('staff_id', $s->id)->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->latest('id')->limit(12)->get(),
            'claims' => Reimbursement::with('project')->where('staff_id', $s->id)->latest('claim_date')->limit(12)->get(),
            'advances' => SalaryAdvance::where('staff_id', $s->id)->latest('id')->get(),
            'awards' => IncentiveAward::with('plan')->where('staff_id', $s->id)->latest('period_to')->limit(8)->get(),
            'team' => $team, 'types' => LeaveType::where('status', 'active')->orderBy('id')->get(),
            'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'structure' => $s->structureOn(today()),
        ]);
    }

    public function applyLeave(Request $r)
    {
        $d = $r->validate(['leave_type_id' => 'required|exists:leave_types,id', 'from_date' => 'required|date|after_or_equal:-30 days', 'to_date' => 'required|date|after_or_equal:from_date',
            'half_day' => 'nullable|boolean', 'reason' => 'required|string|max:500']);
        $lr = $this->att->apply($this->me(), $d);

        return back()->with('success', 'Leave of ' . $lr->days . ' day(s) sent to ' . ($this->me()->manager?->name() ?? 'HR') . ' for approval.');
    }

    public function cancelLeave(LeaveRequest $leave)
    {
        abort_unless($leave->staff_id === $this->me()->id && in_array($leave->status, ['pending', 'approved'], true), 404);
        abort_if($leave->status === 'approved' && $leave->from_date->isPast(), 422, 'Leave that has started cannot be cancelled - ask HR.');
        $leave->update(['status' => 'cancelled']);

        return back()->with('success', 'Leave cancelled.');
    }

    /** Reporting manager decides a team member's leave. */
    public function decideLeave(Request $r, LeaveRequest $leave)
    {
        $d = $r->validate(['decision' => 'required|in:approved,rejected', 'note' => 'nullable|required_if:decision,rejected|string|max:500'], ['note.required_if' => 'Say why it is rejected.']);
        $this->att->decide($leave, $r->user(), $d['decision'], $d['note'] ?? null);

        return back()->with('success', $leave->staff->name() . "'s leave " . $d['decision'] . '.');
    }

    public function claim(Request $r)
    {
        $d = $r->validate(['claim_date' => 'required|date|before_or_equal:today|after_or_equal:-60 days', 'category' => 'required|in:' . implode(',', array_keys(Reimbursement::CATEGORIES)),
            'amount' => 'required|numeric|min:1|max:50000', 'description' => 'required|string|max:500', 'project_id' => 'nullable|exists:projects,id',
            'receipt' => 'required|file|mimes:jpg,jpeg,png,pdf|max:8192'], ['receipt.required' => 'Attach the bill or receipt.']);
        $s = $this->me();
        $c = Reimbursement::create(collect($d)->except('receipt')->all() + ['staff_id' => $s->id, 'status' => 'submitted',
            'receipt_path' => $r->file('receipt')->store('reimbursements/' . $s->id, 'local')]);

        return back()->with('success', 'Claim of ' . inr($c->amount) . ' submitted. Once approved it is paid with your salary.');
    }

    public function requestAdvance(Request $r)
    {
        $s = $this->me();
        $st = $s->structureOn(today());
        $max = $st ? $st->gross() * 2 : 0;
        $d = $r->validate(['amount' => 'required|numeric|min:1000|max:' . max(1000, $max), 'monthly_recovery' => 'required|numeric|min:500|lte:amount', 'reason' => 'required|string|max:500'],
            ['amount.max' => 'An advance can be up to two months\' gross salary (' . inr($max) . ').']);
        abort_if(SalaryAdvance::where('staff_id', $s->id)->whereIn('status', ['requested', 'approved', 'paid'])->exists(), 422, 'You already have an advance in progress.');
        SalaryAdvance::create($d + ['staff_id' => $s->id, 'status' => 'requested']);
        foreach (\App\Models\User::where('status', 'active')->get()->filter(fn ($u) => $u->hasPermission('payroll.approve') && $u->id !== auth()->id())->take(3) as $u) {
            $u->notify(new AppNotification('approval', $s->name() . ' asked for a salary advance', inr($d['amount']) . ' · ' . $d['reason'], route('admin.payroll.claims')));
        }

        return back()->with('success', 'Advance request sent to accounts.');
    }

    public function payslip(Payslip $payslip)
    {
        abort_unless($payslip->staff_id === $this->me()->id && in_array($payslip->run->status, ['approved', 'paid'], true), 404);

        return view('payroll.payslip', ['p' => $payslip->load(['run', 'staff.user', 'staff.department'])]);
    }

    public function award(IncentiveAward $award)
    {
        abort_unless($award->staff_id === $this->me()->id, 404);

        return view('admin.incentives.award', ['a' => $award->load(['plan', 'staff.user', 'approver']), 'self' => true]);
    }
}
