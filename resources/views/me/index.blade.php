@extends(\App\Support\SiteAccess::layout())
@section('title', 'My pay & leave')

@section('content')
@php
    $t = $month['totals'];
    $leaveTypes = $types;
@endphp
<x-ins.page title="My pay & leave" :eyebrow="$s->name() . ' · ' . $s->staff_id" :printable="false"
            :subtitle="($s->designation ?? '') . ($s->manager ? ' · reports to ' . $s->manager->name() : '') . ($s->date_of_joining ? ' · with us since ' . $s->date_of_joining->format('M Y') : '')">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Last salary" :value="$payslips->first() ? inr($payslips->first()->net_pay) : '—'" icon="fa-wallet" tone="hero"><span>{{ $payslips->first()?->run->label() ?? 'no payslip yet' }}</span></x-ins.kpi>
        <x-ins.kpi label="This month" :value="(float) $month['paid_days'] . ' / ' . $month['days_in_month']" icon="fa-calendar-check" :tone="$month['lop'] ? 'warn' : 'pos'"><span>paid days{{ $month['lop'] ? ' · ' . (float) $month['lop'] . ' unpaid' : '' }}{{ $t['site'] ? ' · ' . $t['site'] . ' site check-ins' : '' }}</span></x-ins.kpi>
        @foreach(collect($balances)->filter(fn ($b) => $b->left !== null)->take(2) as $k => $b)
            <x-ins.kpi :label="$b->type->name . ' left'" :value="$b->left" icon="fa-umbrella-beach" :tone="$b->left > 2 ? 'info' : 'warn'"><span>of {{ $b->quota }} · {{ $b->taken }} taken{{ $b->pending ? ' · ' . $b->pending . ' pending' : '' }}</span></x-ins.kpi>
        @endforeach
    </div>

    @if($team->isNotEmpty())
        <x-ins.panel title="Your team's leave requests" id="team" :flush="true">
            <table class="ins-table"><tbody>
            @foreach($team as $l)
                <tr><td><b>{{ $l->staff->name() }}</b><div class="os-muted">{{ $l->type->name }} · {{ $l->from_date->format('d M') }}{{ $l->days > 1 ? ' - ' . $l->to_date->format('d M') : '' }}{{ $l->half_day ? ' (½)' : '' }} · {{ (float) $l->days }} day(s) · {{ $l->reason }}</div></td>
                    <td class="text-end"><form method="POST" action="{{ route('me.leave.decide', $l) }}" class="d-flex gap-1 justify-content-end">@csrf
                        <input name="note" class="form-control form-control-sm" style="width:140px" placeholder="Note (to reject)">
                        <button name="decision" value="approved" class="ins-btn ins-btn-primary">Approve</button><button name="decision" value="rejected" class="ins-btn os-btn-danger">Reject</button></form></td></tr>
            @endforeach
            </tbody></table>
        </x-ins.panel>
    @endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Payslips" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($payslips as $p)
                <tr><td><a href="{{ route('me.payslip', $p) }}" class="fw-semibold">{{ $p->run->label() }}</a><div class="os-muted">{{ (float) $p->paid_days }} paid days{{ (float) $p->incentive ? ' · incentive ' . inr($p->incentive) : '' }}</div></td>
                    <td class="text-end">{{ inr($p->gross) }} gross</td><td class="text-end fw-semibold">{{ inr($p->net_pay) }}</td>
                    <td><span class="os-pill is-{{ $p->run->status === 'paid' ? 'pos' : 'info' }}">{{ $p->run->status === 'paid' ? 'paid' : 'approved' }}</span></td></tr>
            @empty
                <tr><td><div class="ins-empty">No payslips yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Apply for leave">
            <form method="POST" action="{{ route('me.leave') }}" class="d-grid gap-2">@csrf
                <select name="leave_type_id" class="form-select">@foreach($leaveTypes as $lt)<option value="{{ $lt->id }}" @selected(old('leave_type_id') == $lt->id)>{{ $lt->name }}{{ isset($balances[$lt->code]) && $balances[$lt->code]->left !== null ? ' (' . $balances[$lt->code]->left . ' left)' : '' }}</option>@endforeach</select>
                <div class="d-flex gap-2"><input type="date" name="from_date" class="form-control" required value="{{ old('from_date') }}"><input type="date" name="to_date" class="form-control" required value="{{ old('to_date') }}"></div>
                <label class="form-check"><input type="checkbox" name="half_day" value="1" class="form-check-input"> Half day</label>
                <input name="reason" class="form-control" required maxlength="500" value="{{ old('reason') }}" placeholder="Reason">
                <button class="ins-btn ins-btn-primary">Apply</button>
                <div class="os-muted" style="font-size:12px">Goes to {{ $s->manager?->name() ?? 'HR' }}. Sundays and holidays in between are not counted.</div>
            </form>
        </x-ins.panel>
    </div>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="My leave" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($leaves as $l)
                <tr><td>{{ $l->type->name }}<div class="os-muted">{{ $l->from_date->format('d M') }}{{ $l->days > 1 ? ' - ' . $l->to_date->format('d M') : '' }} · {{ (float) $l->days }}d{{ $l->decision_note ? ' · ' . $l->decision_note : '' }}</div></td>
                    <td><span class="os-pill is-{{ \App\Models\LeaveRequest::TONES[$l->status] }}">{{ \App\Models\LeaveRequest::STATUSES[$l->status] }}</span></td>
                    <td class="text-end">@if($l->status === 'pending' || ($l->status === 'approved' && $l->from_date->isFuture()))<form method="POST" action="{{ route('me.leave.cancel', $l) }}" class="m-0" onsubmit="return confirm('Cancel this leave?')">@csrf<button class="ins-btn">Cancel</button></form>@endif</td></tr>
            @empty
                <tr><td><div class="ins-empty">No leave taken.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Incentives" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($awards as $a)
                <tr><td><a href="{{ route('me.award', $a) }}">{{ $a->plan->name }} · {{ $a->period }}</a><div class="os-muted">score {{ round($a->score * 100) }}%</div></td><td class="text-end fw-semibold">{{ inr($a->amount) }}</td>
                    <td><span class="os-pill is-{{ \App\Models\IncentiveAward::TONES[$a->status] }}">{{ $a->status === 'calculated' ? 'provisional' : $a->status }}</span></td></tr>
            @empty
                <tr><td><div class="ins-empty">No incentive plan covers your role yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
    </div>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Expense claims" :flush="true">
            <form method="POST" action="{{ route('me.claim') }}" enctype="multipart/form-data" class="row g-2 p-3">@csrf
                <div class="col-6"><input type="date" name="claim_date" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                <div class="col-6"><select name="category" class="form-select form-select-sm">@foreach(\App\Models\Reimbursement::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div class="col-4"><input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm" placeholder="₹" required></div>
                <div class="col-8"><select name="project_id" class="form-select form-select-sm"><option value="">No project</option>@foreach($projects as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                <div class="col-12"><input name="description" class="form-control form-control-sm" required placeholder="What for"></div>
                <div class="col-8"><input type="file" name="receipt" accept="image/*,application/pdf" capture="environment" class="form-control form-control-sm" required></div>
                <div class="col-4"><button class="ins-btn w-100">Submit</button></div>
            </form>
            <table class="ins-table"><tbody>
            @foreach($claims as $c)
                <tr><td>{{ \App\Models\Reimbursement::CATEGORIES[$c->category] ?? $c->category }}<div class="os-muted">{{ $c->claim_date->format('d M') }} · {{ \Illuminate\Support\Str::limit($c->description, 40) }}{{ $c->decision_note ? ' · ' . $c->decision_note : '' }}</div></td>
                    <td class="text-end">{{ inr($c->amount) }}</td><td><span class="os-pill is-{{ \App\Models\Reimbursement::TONES[$c->status] }}">{{ $c->status }}</span></td></tr>
            @endforeach
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Salary advance">
            @forelse($advances as $a)
                <div class="d-flex justify-content-between py-1"><span>{{ inr($a->amount) }} · {{ $a->reason }}</span><span class="os-pill is-{{ \App\Models\SalaryAdvance::TONES[$a->status] }}">{{ \App\Models\SalaryAdvance::STATUSES[$a->status] }}{{ $a->status === 'paid' ? ' · ' . inr($a->outstanding()) . ' left' : '' }}</span></div>
            @empty
                <div class="os-muted mb-2">No advances.</div>
            @endforelse
            @unless($advances->whereIn('status', ['requested', 'approved', 'paid'])->count())
                <form method="POST" action="{{ route('me.advance') }}" class="d-grid gap-2 mt-2">@csrf
                    <div class="d-flex gap-2"><input type="number" min="1000" name="amount" class="form-control" placeholder="Amount" required><input type="number" min="500" name="monthly_recovery" class="form-control" placeholder="Recover per month" required></div>
                    <input name="reason" class="form-control" required placeholder="Reason">
                    <button class="ins-btn">Request advance</button>
                    @if($structure)<div class="os-muted" style="font-size:12px">Up to two months' gross ({{ inr($structure->gross() * 2) }}).</div>@endif
                </form>
            @endunless
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
