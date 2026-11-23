<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceMark;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\SalaryStructure;
use App\Models\Staff;
use App\Services\AttendanceService;
use App\Services\FinancialStatements;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** HR (blueprint §53): people dashboard, employee master, salary structures, leave, holidays and the attendance register. */
class HrController extends Controller
{
    public function __construct(private AttendanceService $att) {}

    public function dashboard()
    {
        $staff = Staff::with(['user', 'department'])->get();
        $active = $staff->where('status', 'active');
        $month = today()->format('Y-m');
        $reg = $active->map(fn ($s) => $this->att->month($s, $month));
        $workedDays = $reg->sum(fn ($r) => $r['totals']['present']);
        $expected = $reg->sum(fn ($r) => $r['totals']['present'] + $r['totals']['paid_leave'] + $r['totals']['lop'] - $r['totals']['not_joined']);
        [$fyStart] = FinancialStatements::fy();
        $revenue = app(FinancialStatements::class)->profitAndLoss($fyStart, today())['income']->where('account.group', 'Direct income')->sum('amount');
        $runs = PayrollRun::whereIn('status', ['approved', 'paid'])->orderByDesc('month')->limit(6)->get()->sortBy('month')->values();
        $months = max(1, $fyStart->diffInMonths(today()) + 1);

        return view('admin.hr.dashboard', [
            'active' => $active, 'byDept' => $active->groupBy(fn ($s) => $s->department?->name ?? 'Not set')->map->count()->sortDesc(),
            'joiners' => $staff->filter(fn ($s) => $s->date_of_joining && $s->date_of_joining->gte($fyStart))->count(),
            'exits' => $staff->filter(fn ($s) => $s->date_of_exit && $s->date_of_exit->gte($fyStart))->count(),
            'attendancePct' => $expected > 0 ? round($workedDays / $expected * 100, 1) : null,
            'onLeaveToday' => LeaveRequest::with(['staff.user', 'type'])->where('status', 'approved')->whereDate('from_date', '<=', today())->whereDate('to_date', '>=', today())->get(),
            'pendingLeave' => LeaveRequest::with(['staff.user', 'type'])->where('status', 'pending')->orderBy('from_date')->get(),
            'runs' => $runs, 'revenuePerHead' => $active->count() ? round($revenue / $active->count() / $months * 12) : 0,
            'payrollPct' => $revenue > 0 ? round((float) PayrollRun::whereIn('status', ['approved', 'paid'])->where('month', '>=', $fyStart->format('Y-m'))->sum('employer_cost') / $revenue * 100, 1) : null,
            'upcoming' => Holiday::where('holiday_date', '>=', today())->orderBy('holiday_date')->limit(5)->get(),
            'siteManDays' => (float) DB::table('dpr_manpower as m')->join('daily_reports as r', 'r.id', '=', 'm.daily_report_id')->where('r.report_date', '>=', today()->startOfMonth())->sum(DB::raw('m.headcount * m.hours / 8')),
        ]);
    }

    public function employees(Request $r)
    {
        $q = Staff::with(['user', 'department', 'manager.user', 'salaryStructures'])
            ->when($r->filled('department'), fn ($w) => $w->where('department_id', $r->department))
            ->when($r->input('status', 'active') !== 'all', fn ($w) => $w->where('status', $r->input('status', 'active')))
            ->get()->sortBy(fn ($s) => $s->name());

        return view('admin.hr.employees', ['staff' => $q, 'departments' => Department::orderBy('name')->get(),
            // back-office logins with no employee record yet - HR can add one (pay, leave, attendance)
            'unlinked' => \App\Models\User::where('role', 'admin')->where('status', 'active')->whereDoesntHave('staff')
                ->whereHas('accessRole', fn ($r) => $r->where('is_super', false))->orderBy('name')->get(),
            'types' => \App\Models\EmployeeType::orderBy('name')->get()]);
    }

    /** Make an employee record for an existing back-office login (managers, accounts, EC sales...). One record per person. */
    public function storeEmployee(Request $r)
    {
        $d = $r->validate(['user_id' => ['required', \Illuminate\Validation\Rule::exists('users', 'id')->where('role', 'admin')],
            'department_id' => 'required|exists:departments,id', 'employee_type_id' => 'nullable|exists:employee_types,id',
            'designation' => 'required|string|max:120', 'date_of_joining' => 'required|date|before_or_equal:today', 'phone' => 'nullable|string|max:20']);
        abort_if(Staff::withTrashed()->where('user_id', $d['user_id'])->exists(), 422, 'This person already has an employee record.');
        $s = Staff::create($d + ['status' => 'active', 'company_id' => \App\Models\User::find($d['user_id'])->default_company_id]);

        return redirect()->route('admin.hr.employee', $s)->with('success', $s->name() . ' is now employee ' . $s->staff_id . ' - add the salary structure next.');
    }

    public function employee(Staff $staff)
    {
        $staff->load(['user', 'department', 'employeeType', 'manager.user', 'reports.user', 'salaryStructures', 'projects', 'payslips.run', 'advances', 'reimbursements', 'incentiveAwards.plan', 'leaveRequests.type']);
        $managers = Staff::with('user')->where('status', 'active')->where('id', '!=', $staff->id)->get()->sortBy(fn ($s) => $s->name());

        return view('admin.hr.employee', ['s' => $staff, 'managers' => $managers, 'balances' => $this->att->balances($staff),
            'month' => $this->att->month($staff, today()->format('Y-m')), 'departments' => Department::orderBy('name')->get(),
            'docs' => DB::table('documents')->where('user_id', $staff->user_id)->latest()->get()]);
    }

    public function updateEmployee(Request $r, Staff $staff)
    {
        $d = $r->validate([
            'designation' => 'nullable|string|max:120', 'department_id' => 'nullable|exists:departments,id', 'reporting_manager_id' => 'nullable|exists:staff,id|not_in:' . $staff->id,
            'date_of_joining' => 'nullable|date', 'date_of_exit' => 'nullable|date|after_or_equal:date_of_joining', 'work_location' => 'nullable|string|max:120',
            'date_of_birth' => 'nullable|date|before:-16 years', 'gender' => 'nullable|in:female,male,other',
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'], 'uan' => 'nullable|digits:12', 'esi_no' => 'nullable|digits_between:10,17',
            'bank_name' => 'nullable|string|max:80', 'bank_account' => 'nullable|digits_between:9,18', 'ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'tax_regime' => 'required|in:new,old', 'emergency_contact' => 'nullable|string|max:120', 'skills' => 'nullable|string|max:500',
            'performance_rating' => 'nullable|numeric|min:1|max:5', 'performance_note' => 'nullable|string|max:500', 'status' => 'required|in:active,inactive',
        ], ['pan.regex' => 'PAN looks like ABCDE1234F.', 'ifsc.regex' => 'IFSC looks like HDFC0001234.']);
        if ($r->filled('bank_account')) {
            $staff->setBankAccount($d['bank_account']);
        }
        unset($d['bank_account']);
        $staff->fill($d)->save();

        return back()->with('success', $staff->name() . ' updated.');
    }

    public function storeStructure(Request $r, Staff $staff)
    {
        $d = $r->validate(['effective_from' => 'required|date', 'basic' => 'required|numeric|min:1', 'hra' => 'nullable|numeric|min:0', 'conveyance' => 'nullable|numeric|min:0',
            'special_allowance' => 'nullable|numeric|min:0', 'other_allowance' => 'nullable|numeric|min:0', 'pf_applicable' => 'nullable|boolean', 'pt_applicable' => 'nullable|boolean', 'note' => 'nullable|string|max:255']);
        $d['effective_from'] = Carbon::parse($d['effective_from'])->startOfMonth();
        abort_if(PayrollRun::whereIn('status', ['approved', 'paid'])->where('month', '>=', $d['effective_from']->format('Y-m'))->exists(), 422,
            'Payroll for ' . $d['effective_from']->format('M Y') . ' or later is already approved - the revision must start after it.');
        SalaryStructure::updateOrCreate(['staff_id' => $staff->id, 'effective_from' => $d['effective_from']->toDateString()],
            $d + ['pf_applicable' => $r->boolean('pf_applicable'), 'pt_applicable' => $r->boolean('pt_applicable'), 'created_by' => auth()->id()]);
        $staff->update(['salary' => round((float) $d['basic'] + (float) ($d['hra'] ?? 0) + (float) ($d['conveyance'] ?? 0) + (float) ($d['special_allowance'] ?? 0) + (float) ($d['other_allowance'] ?? 0))]);

        return back()->with('success', 'Salary structure from ' . $d['effective_from']->format('M Y') . ' saved.');
    }

    /* ============================== Leave & holidays ============================== */

    public function leave(Request $r)
    {
        $q = LeaveRequest::with(['staff.user', 'type', 'decider'])->when($r->filled('status'), fn ($w) => $w->where('status', $r->status), fn ($w) => $w->where('status', 'pending'))
            ->orderBy('from_date');

        return view('admin.hr.leave', ['requests' => $q->get(), 'counts' => LeaveRequest::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'holidays' => Holiday::whereYear('holiday_date', '>=', today()->year - 1)->orderBy('holiday_date')->get(), 'types' => LeaveType::orderBy('id')->get(),
            'staff' => Staff::with('user')->where('status', 'active')->get()->sortBy(fn ($s) => $s->name())]);
    }

    public function storeLeave(Request $r)
    {
        $d = $r->validate(['staff_id' => 'required|exists:staff,id', 'leave_type_id' => 'required|exists:leave_types,id', 'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date', 'half_day' => 'nullable|boolean', 'reason' => 'required|string|max:500']);
        $lr = $this->att->apply(Staff::findOrFail($d['staff_id']), $d);

        return back()->with('success', 'Leave of ' . $lr->days . ' day(s) recorded for ' . $lr->staff->name() . ' - waiting for approval.');
    }

    public function decideLeave(Request $r, LeaveRequest $leave)
    {
        $d = $r->validate(['decision' => 'required|in:approved,rejected', 'note' => 'nullable|required_if:decision,rejected|string|max:500'], ['note.required_if' => 'Say why it is rejected.']);
        $this->att->decide($leave, $r->user(), $d['decision'], $d['note'] ?? null);

        return back()->with('success', $leave->staff->name() . "'s leave " . $d['decision'] . '.');
    }

    public function storeHoliday(Request $r)
    {
        $d = $r->validate(['holiday_date' => 'required|date', 'name' => 'required|string|max:80', 'optional' => 'nullable|boolean']);
        Holiday::updateOrCreate(['company_id' => \App\Support\CompanyContext::id(), 'holiday_date' => $d['holiday_date']], ['name' => $d['name'], 'optional' => $r->boolean('optional')]);

        return back()->with('success', $d['name'] . ' added to the holiday calendar.');
    }

    public function destroyHoliday(Holiday $holiday)
    {
        $holiday->delete();

        return back()->with('success', $holiday->name . ' removed.');
    }

    /* ============================== Attendance register ============================== */

    public function attendance(Request $r)
    {
        $month = $r->input('month', today()->format('Y-m'));
        $staff = Staff::with(['user', 'department'])->where('status', 'active')->get()->sortBy(fn ($s) => $s->name());

        return view('admin.hr.attendance', ['month' => Carbon::createFromFormat('Y-m-d', $month . '-01'),
            'rows' => $staff->map(fn ($s) => (object) ['staff' => $s, 'reg' => $this->att->month($s, $month)])]);
    }

    public function mark(Request $r)
    {
        $d = $r->validate(['staff_id' => 'required|exists:staff,id', 'work_date' => 'required|date|before_or_equal:today', 'status' => 'required|in:present,wfh,half_day,absent,clear',
            'note' => 'nullable|string|max:255']);
        abort_if(PayrollRun::whereIn('status', ['approved', 'paid'])->where('month', Carbon::parse($d['work_date'])->format('Y-m'))->exists(), 422, 'Payroll for that month is approved - attendance is locked.');
        if ($d['status'] === 'clear') {
            AttendanceMark::where('staff_id', $d['staff_id'])->whereDate('work_date', $d['work_date'])->delete();
        } else {
            AttendanceMark::updateOrCreate(['staff_id' => $d['staff_id'], 'work_date' => $d['work_date']], ['status' => $d['status'], 'note' => $d['note'] ?? null, 'marked_by' => auth()->id()]);
        }

        return back()->with('success', 'Attendance updated.');
    }
}
