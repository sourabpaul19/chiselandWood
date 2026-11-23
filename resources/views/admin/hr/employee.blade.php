@extends('layouts.admin')
@section('title', $s->name())

@section('content')
@php
    $u = auth()->user();
    $canEdit = $u->hasPermission('hr.edit');
    $st = $s->salaryStructures->first();
    $pay = $u->hasPermission('payroll.view');   // salary details only for payroll people
@endphp
<x-ins.page :title="$s->name()" :eyebrow="$s->staff_id . ' · ' . ($s->department?->name ?? 'HR')" :printable="true"
            :subtitle="($s->designation ?? '') . ($s->manager ? ' · reports to ' . $s->manager->name() : '') . ($s->date_of_joining ? ' · joined ' . $s->date_of_joining->format('d M Y') : '') . ($s->work_location ? ' · ' . $s->work_location : '')">
    <x-slot:actions>
        <span class="os-pill is-{{ $s->status === 'active' ? 'pos' : 'muted' }}">{{ ucfirst($s->status) }}</span>
        <a href="{{ route('admin.hr.employees') }}" class="ins-btn">All employees</a>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        @if($pay)<x-ins.kpi label="Monthly gross" :value="$st ? inr($st->gross()) : '—'" icon="fa-wallet" tone="hero"><span>{{ $st ? 'CTC ' . inr($st->ctcMonthly()) . '/month · from ' . $st->effective_from->format('M Y') : 'set a salary structure' }}</span></x-ins.kpi>@else<x-ins.kpi label="Reports to" :value="$s->manager?->name() ?? '—'" icon="fa-sitemap" tone="hero" />@endif
        <x-ins.kpi label="This month" :value="$month['paid_days'] . ' / ' . $month['days_in_month']" icon="fa-calendar-check" :tone="$month['lop'] ? 'warn' : 'pos'"><span>paid days · {{ (float) $month['lop'] }} LOP</span></x-ins.kpi>
        <x-ins.kpi label="Leave left" :value="collect($balances)->filter(fn ($b) => $b->left !== null)->sum('left')" icon="fa-umbrella-beach" tone="info"><span>{{ collect($balances)->filter(fn ($b) => $b->left !== null)->map(fn ($b, $k) => $k . ' ' . $b->left)->implode(' · ') }}</span></x-ins.kpi>
        <x-ins.kpi label="Performance" :value="$s->performance_rating ? (float) $s->performance_rating . ' / 5' : '—'" icon="fa-star" :tone="$s->performance_rating >= 4 ? 'pos' : ($s->performance_rating && $s->performance_rating < 3 ? 'warn' : null)"><span>{{ \Illuminate\Support\Str::limit($s->performance_note, 40) ?: 'last review' }}</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Employee record">
            <form method="POST" action="{{ route('admin.hr.update', $s) }}">@csrf @method('PUT')
                <fieldset @disabled(!$canEdit)>
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label">Designation</label><input name="designation" class="form-control" value="{{ old('designation', $s->designation) }}"></div>
                    <div class="col-md-4"><label class="form-label">Department</label><select name="department_id" class="form-select"><option value="">—</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($s->department_id == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Reports to</label><select name="reporting_manager_id" class="form-select"><option value="">—</option>@foreach($managers as $m)<option value="{{ $m->id }}" @selected($s->reporting_manager_id == $m->id)>{{ $m->name() }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Joined</label><input type="date" name="date_of_joining" class="form-control" value="{{ $s->date_of_joining?->toDateString() }}"></div>
                    <div class="col-md-3"><label class="form-label">Exit date</label><input type="date" name="date_of_exit" class="form-control" value="{{ $s->date_of_exit?->toDateString() }}"></div>
                    <div class="col-md-3"><label class="form-label">Date of birth</label><input type="date" name="date_of_birth" class="form-control" value="{{ $s->date_of_birth?->toDateString() }}"></div>
                    <div class="col-md-3"><label class="form-label">Gender</label><select name="gender" class="form-select"><option value="">—</option>@foreach(['female', 'male', 'other'] as $g)<option @selected($s->gender === $g)>{{ $g }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Work location</label><input name="work_location" class="form-control" value="{{ $s->work_location }}" placeholder="Head office / site / experience centre"></div>
                    <div class="col-md-4"><label class="form-label">PAN</label><input name="pan" class="form-control text-uppercase" maxlength="10" value="{{ old('pan', $s->pan) }}"></div>
                    <div class="col-md-4"><label class="form-label">Tax regime</label><select name="tax_regime" class="form-select"><option value="new">New (default)</option><option value="old" @selected($s->tax_regime === 'old')>Old</option></select></div>
                    <div class="col-md-4"><label class="form-label">UAN (PF)</label><input name="uan" class="form-control" maxlength="12" value="{{ old('uan', $s->uan) }}"></div>
                    <div class="col-md-4"><label class="form-label">ESI number</label><input name="esi_no" class="form-control" maxlength="17" value="{{ old('esi_no', $s->esi_no) }}"></div>
                    <div class="col-md-4"><label class="form-label">Emergency contact</label><input name="emergency_contact" class="form-control" value="{{ $s->emergency_contact }}"></div>
                    <div class="col-md-4"><label class="form-label">Bank</label><input name="bank_name" class="form-control" value="{{ $s->bank_name }}"></div>
                    <div class="col-md-4"><label class="form-label">Account no. @if($s->bank_account_last4)<span class="os-muted">(··{{ $s->bank_account_last4 }} on file)</span>@endif</label><input name="bank_account" class="form-control" inputmode="numeric" placeholder="Enter to change" autocomplete="off"></div>
                    <div class="col-md-4"><label class="form-label">IFSC</label><input name="ifsc" class="form-control text-uppercase" maxlength="11" value="{{ old('ifsc', $s->ifsc) }}"></div>
                    <div class="col-12"><label class="form-label">Skills</label><input name="skills" class="form-control" value="{{ $s->skills }}"></div>
                    <div class="col-md-3"><label class="form-label">Rating (1-5)</label><input type="number" step="0.5" min="1" max="5" name="performance_rating" class="form-control" value="{{ $s->performance_rating }}"></div>
                    <div class="col-md-6"><label class="form-label">Review note</label><input name="performance_note" class="form-control" value="{{ $s->performance_note }}"></div>
                    <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="inactive" @selected($s->status !== 'active')>Inactive</option></select></div>
                </div>
                @if($canEdit)<div class="text-end mt-3"><button class="ins-btn ins-btn-primary">Save</button></div>@endif
                </fieldset>
            </form>
        </x-ins.panel>
        <div style="display:grid;gap:12px">
            @if($pay)
            <x-ins.panel title="Salary structure" :sub="$st ? 'From ' . $st->effective_from->format('M Y') : 'Not set'">
                @if($st)
                    <table class="table table-sm mb-2">
                        @foreach(['basic' => 'Basic', 'hra' => 'HRA', 'conveyance' => 'Conveyance', 'special_allowance' => 'Special allowance', 'other_allowance' => 'Other allowance'] as $k => $l)
                            @if((float) $st->$k)<tr><td>{{ $l }}</td><td class="text-end">{{ inr($st->$k) }}</td></tr>@endif
                        @endforeach
                        <tr class="fw-bold"><td>Gross / month</td><td class="text-end">{{ inr($st->gross()) }}</td></tr>
                        <tr class="os-muted"><td>{{ $st->pf_applicable ? 'PF on' : 'No PF' }}{{ $st->gross() <= config('payroll.esi.threshold') ? ' · ESI' : '' }}{{ $st->pt_applicable ? ' · PT' : '' }}</td><td class="text-end">CTC {{ inr($st->ctcMonthly() * 12) }}/yr</td></tr>
                    </table>
                @endif
                @if($u->hasPermission('hr.edit'))
                    <details @if(!$st) open @endif><summary class="os-muted" style="cursor:pointer">{{ $st ? 'Revise salary' : 'Set salary' }}</summary>
                        <form method="POST" action="{{ route('admin.hr.structure', $s) }}" class="row g-2 mt-1">@csrf
                            <div class="col-6"><label class="form-label mb-0">From month</label><input type="month" name="effective_from" class="form-control form-control-sm" value="{{ today()->format('Y-m') }}"></div>
                            <div class="col-6"><label class="form-label mb-0">Basic</label><input type="number" name="basic" class="form-control form-control-sm" value="{{ $st?->basic }}"></div>
                            <div class="col-6"><label class="form-label mb-0">HRA</label><input type="number" name="hra" class="form-control form-control-sm" value="{{ $st?->hra }}"></div>
                            <div class="col-6"><label class="form-label mb-0">Conveyance</label><input type="number" name="conveyance" class="form-control form-control-sm" value="{{ $st?->conveyance }}"></div>
                            <div class="col-6"><label class="form-label mb-0">Special</label><input type="number" name="special_allowance" class="form-control form-control-sm" value="{{ $st?->special_allowance }}"></div>
                            <div class="col-6"><label class="form-label mb-0">Other</label><input type="number" name="other_allowance" class="form-control form-control-sm" value="{{ $st?->other_allowance }}"></div>
                            <div class="col-12 d-flex gap-3"><label class="form-check"><input type="checkbox" name="pf_applicable" value="1" class="form-check-input" @checked($st?->pf_applicable ?? true)> PF</label>
                                <label class="form-check"><input type="checkbox" name="pt_applicable" value="1" class="form-check-input" @checked($st?->pt_applicable ?? true)> Professional tax</label></div>
                            <div class="col-12"><input name="note" class="form-control form-control-sm" placeholder="Reason, e.g. annual increment 8%"></div>
                            <div class="col-12"><button class="ins-btn w-100">Save structure</button></div>
                        </form>
                    </details>
                @endif
            </x-ins.panel>
            @endif
            <x-ins.panel title="Team & projects">
                <div class="os-muted mb-1">Reports</div>
                <div>{{ $s->reports->map(fn ($r) => $r->name())->implode(', ') ?: 'None' }}</div>
                <div class="os-muted mt-2 mb-1">Projects</div>
                <div>{{ $s->projects->pluck('name')->implode(', ') ?: 'None assigned' }}</div>
                @if($docs->isNotEmpty())<div class="os-muted mt-2 mb-1">Documents</div>@foreach($docs as $d)<div>{{ $d->title }} @if($d->is_signed)<span class="os-pill is-pos">signed</span>@endif</div>@endforeach @endif
            </x-ins.panel>
        </div>
    </div>

    <div class="ins-grid ins-g-2" style="align-items:start">
        @if($pay)
        <x-ins.panel title="Payslips" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($s->payslips->take(8) as $p)
                <tr><td><a href="{{ route('admin.payroll.payslip', $p) }}">{{ $p->run->label() }}</a> <span class="os-pill is-{{ \App\Models\PayrollRun::TONES[$p->run->status] }}">{{ $p->run->status }}</span></td>
                    <td class="text-end">{{ inr($p->gross) }} gross</td><td class="text-end fw-semibold">{{ inr($p->net_pay) }} net</td></tr>
            @empty<tr><td><div class="ins-empty">No payslips yet.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
        @endif
        <x-ins.panel title="Leave this year" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($s->leaveRequests->take(8) as $l)
                <tr><td>{{ $l->type->name }}<div class="os-muted">{{ $l->from_date->format('d M') }}{{ $l->days > 1 ? ' - ' . $l->to_date->format('d M') : '' }} · {{ $l->reason }}</div></td><td>{{ (float) $l->days }}d</td>
                    <td><span class="os-pill is-{{ \App\Models\LeaveRequest::TONES[$l->status] }}">{{ $l->status }}</span></td></tr>
            @empty<tr><td><div class="ins-empty">No leave taken.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
        @if($pay)
        <x-ins.panel title="Incentives" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($s->incentiveAwards as $a)
                <tr><td><a href="{{ route('admin.incentives.show', $a) }}">{{ $a->plan->name }} · {{ $a->period }}</a></td><td class="text-end">{{ inr($a->amount) }}</td>
                    <td><span class="os-pill is-{{ \App\Models\IncentiveAward::TONES[$a->status] }}">{{ $a->status }}</span></td></tr>
            @empty<tr><td><div class="ins-empty">None.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Advances & claims" :flush="true">
            <table class="ins-table"><tbody>
            @foreach($s->advances as $a)<tr><td>Advance {{ inr($a->amount) }}<div class="os-muted">{{ $a->reason }}</div></td><td class="text-end">{{ $a->status === 'paid' ? inr($a->outstanding()) . ' left' : '' }}</td><td><span class="os-pill is-{{ \App\Models\SalaryAdvance::TONES[$a->status] }}">{{ \App\Models\SalaryAdvance::STATUSES[$a->status] }}</span></td></tr>@endforeach
            @foreach($s->reimbursements->take(6) as $c)<tr><td>{{ \App\Models\Reimbursement::CATEGORIES[$c->category] ?? $c->category }}<div class="os-muted">{{ $c->claim_date->format('d M') }} · {{ \Illuminate\Support\Str::limit($c->description, 50) }}</div></td><td class="text-end">{{ inr($c->amount) }}</td><td><span class="os-pill is-{{ \App\Models\Reimbursement::TONES[$c->status] }}">{{ $c->status }}</span></td></tr>@endforeach
            @if($s->advances->isEmpty() && $s->reimbursements->isEmpty())<tr><td><div class="ins-empty">None.</div></td></tr>@endif
            </tbody></table>
        </x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection
