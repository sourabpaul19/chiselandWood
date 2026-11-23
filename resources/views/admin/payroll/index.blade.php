@extends('layouts.admin')
@section('title', 'Payroll')

@section('content')
@php $u = auth()->user(); $last = $runs->first(); @endphp
<x-ins.page title="Payroll" eyebrow="People" :printable="true"
            subtitle="Monthly payroll: prepared from attendance, leave, salary structures, approved incentives and claims; approved by a second person; then paid.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('admin.hr._nav', ['active' => 'payroll.index'])

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Last payroll" :value="$last ? inr_short($last->net_pay) : '—'" icon="fa-money-check-dollar" tone="hero"><span>{{ $last ? $last->label() . ' · ' . $last->headcount . ' people · ' . $last->status : 'none yet' }}</span></x-ins.kpi>
        <x-ins.kpi label="Cost to company this year" :value="inr_short($runs->whereIn('status', ['approved', 'paid'])->where('month', '>=', \App\Services\FinancialStatements::fy()[0]->format('Y-m'))->sum('employer_cost'))" icon="fa-building" tone="info" />
        <x-ins.kpi label="Claims to decide" :value="$claims" icon="fa-receipt" :tone="$claims ? 'warn' : 'pos'"><span><a href="{{ route('admin.payroll.claims') }}">review</a></span></x-ins.kpi>
        <x-ins.kpi label="Advance requests" :value="$advances" icon="fa-hand-holding-dollar" :tone="$advances ? 'warn' : 'pos'"><span><a href="{{ route('admin.payroll.claims') }}">review</a></span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Payroll runs" :flush="true">
            <table class="ins-table">
                <thead><tr><th>Month</th><th class="text-end">People</th><th class="text-end">Gross</th><th class="text-end">Deductions</th><th class="text-end">Net pay</th><th class="text-end">Cost to company</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($runs as $r)
                    <tr><td><a href="{{ route('admin.payroll.show', $r) }}" class="fw-semibold">{{ $r->label() }}</a></td><td class="text-end">{{ $r->headcount }}</td>
                        <td class="text-end">{{ inr($r->gross) }}</td><td class="text-end os-muted">{{ inr($r->deductions) }}</td><td class="text-end fw-semibold">{{ inr($r->net_pay) }}</td>
                        <td class="text-end">{{ inr($r->employer_cost) }}</td>
                        <td><span class="os-pill is-{{ \App\Models\PayrollRun::TONES[$r->status] }}">{{ \App\Models\PayrollRun::STATUSES[$r->status] }}</span>
                            <div class="os-muted" style="font-size:11px">{{ $r->status === 'paid' ? 'paid ' . $r->paid_on?->format('d M') : ($r->approver ? 'approved by ' . $r->approver->name : 'prepared by ' . ($r->creator?->name ?? '—')) }}</div></td></tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No payroll yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </x-ins.panel>
        @if($u->hasPermission('payroll.create'))
            <x-ins.panel title="Prepare payroll" sub="Re-running a draft month refreshes it; approved months are final">
                <form method="POST" action="{{ route('admin.payroll.store') }}" class="d-grid gap-2">@csrf
                    <input type="month" name="month" class="form-control" value="{{ $next }}" max="{{ today()->format('Y-m') }}">
                    <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-calculator"></i> Work out payslips</button>
                </form>
                <div class="os-muted mt-2" style="font-size:12px">Rules: PF {{ config('payroll.pf.employee_rate') }}% on basic up to {{ inr(config('payroll.pf.wage_ceiling')) }} · ESI {{ config('payroll.esi.employee_rate') }}% / {{ config('payroll.esi.employer_rate') }}% up to {{ inr(config('payroll.esi.threshold')) }} gross · PT {{ config('payroll.professional_tax.state') }} slabs · TDS new regime on projected annual salary. Set in config/payroll.php.</div>
            </x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection
