@extends('layouts.admin')
@section('title', 'Payroll · ' . $run->label())

@section('content')
@php
    $u = auth()->user();
    $slips = $run->payslips->sortBy(fn ($p) => $p->staff->name());
    $draft = $run->status === 'draft';
    $sum = fn ($k) => $slips->sum($k);
@endphp
<x-ins.page :title="'Payroll · ' . $run->label()" eyebrow="People" :printable="true" export="pay-table"
            :subtitle="$run->headcount . ' employees · prepared by ' . ($run->creator?->name ?? '—') . ($run->approver ? ' · approved by ' . $run->approver->name . ' ' . $run->approved_at?->timezone('Asia/Kolkata')->format('d M') : '') . ($run->paid_on ? ' · paid ' . $run->paid_on->format('d M Y') . ' from ' . ($run->bank?->name ?? '') : '')">
    <x-slot:actions>
        <span class="os-pill is-{{ \App\Models\PayrollRun::TONES[$run->status] }}">{{ \App\Models\PayrollRun::STATUSES[$run->status] }}</span>
        @if($draft && $u->hasPermission('payroll.edit'))<form method="POST" action="{{ route('admin.payroll.recompute', $run) }}" class="m-0">@csrf<button class="ins-btn"><i class="fa-solid fa-rotate"></i> Recalculate</button></form>@endif
        @if($draft && $u->hasPermission('payroll.approve'))<form method="POST" action="{{ route('admin.payroll.approve', $run) }}" class="m-0" onsubmit="return confirm('Approve {{ $run->label() }} payroll of {{ inr($run->net_pay) }}? Payslips become final and the salary journal is posted.')">@csrf<button class="ins-btn ins-btn-primary"><i class="fa-solid fa-check"></i> Approve</button></form>@endif
        <a href="{{ route('admin.payroll.index') }}" class="ins-btn">All months</a>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('admin.hr._nav', ['active' => 'payroll.index'])
    @if($draft)<div class="alert alert-info py-2"><i class="fa-solid fa-circle-info"></i> Draft - check attendance, bonus and deductions. {{ $run->created_by === $u->id ? 'Someone else must approve it.' : '' }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Gross earnings" :value="inr($sum('gross'))" icon="fa-coins" tone="hero"><span>incl. {{ inr($sum('incentive') + $sum('bonus')) }} incentives & bonus</span></x-ins.kpi>
        <x-ins.kpi label="Deductions" :value="inr($sum('total_deductions'))" icon="fa-scissors" tone="warn"><span>PF {{ inr_short($sum('pf_employee')) }} · TDS {{ inr_short($sum('tds')) }} · PT {{ inr_short($sum('professional_tax')) }}</span></x-ins.kpi>
        <x-ins.kpi label="Net pay" :value="inr($run->net_pay)" icon="fa-building-columns" tone="info"><span>incl. {{ inr($sum('reimbursement')) }} reimbursements</span></x-ins.kpi>
        <x-ins.kpi label="Cost to company" :value="inr($run->employer_cost)" icon="fa-building" tone="pos"><span>employer PF {{ inr_short($sum('pf_employer')) }} · ESI {{ inr_short($sum('esi_employer')) }}</span></x-ins.kpi>
    </div>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="pay-table" style="font-size:12.5px">
                <thead><tr><th>Employee</th><th class="text-end">Paid days</th><th class="text-end">Fixed pay</th><th class="text-end">Bonus / incentive</th><th class="text-end">Gross</th><th class="text-end">Reimb.</th>
                    <th class="text-end">PF</th><th class="text-end">ESI</th><th class="text-end">PT</th><th class="text-end">TDS</th><th class="text-end">Advance</th><th class="text-end">Other</th><th class="text-end">Net pay</th>@if($draft)<th></th>@endif</tr></thead>
                <tbody>
                @foreach($slips as $p)
                    <tr>
                        <td class="text-nowrap"><a href="{{ route('admin.payroll.payslip', $p) }}" class="fw-semibold">{{ $p->staff->name() }}</a><div class="os-muted">{{ $p->staff->designation }}</div></td>
                        <td class="text-end {{ (float) $p->lop_days ? 'ins-neg' : '' }}">{{ (float) $p->paid_days }}/{{ $p->days_in_month }}</td>
                        <td class="text-end">{{ inr((float) $p->gross - (float) $p->bonus - (float) $p->incentive) }}</td>
                        <td class="text-end">{{ (float) $p->bonus + (float) $p->incentive ? inr((float) $p->bonus + (float) $p->incentive) : '—' }}</td>
                        <td class="text-end fw-semibold">{{ inr($p->gross) }}</td>
                        <td class="text-end">{{ (float) $p->reimbursement ? inr($p->reimbursement) : '—' }}</td>
                        <td class="text-end">{{ (float) $p->pf_employee ? inr($p->pf_employee) : '—' }}</td>
                        <td class="text-end">{{ (float) $p->esi_employee ? inr($p->esi_employee) : '—' }}</td>
                        <td class="text-end">{{ (float) $p->professional_tax ? inr($p->professional_tax) : '—' }}</td>
                        <td class="text-end">{{ (float) $p->tds ? inr($p->tds) : '—' }}</td>
                        <td class="text-end">{{ (float) $p->advance_recovery ? inr($p->advance_recovery) : '—' }}</td>
                        <td class="text-end" title="{{ $p->other_deduction_note }}">{{ (float) $p->other_deduction ? inr($p->other_deduction) : '—' }}</td>
                        <td class="text-end fw-bold">{{ inr($p->net_pay) }}</td>
                        @if($draft)<td>@if($u->hasPermission('payroll.edit'))<button class="os-icon-btn" data-bs-toggle="collapse" data-bs-target="#ed{{ $p->id }}" title="Bonus / deduction"><i class="fa-solid fa-pen"></i></button>@endif</td>@endif
                    </tr>
                    @if($draft && $u->hasPermission('payroll.edit'))
                        <tr class="collapse" id="ed{{ $p->id }}"><td colspan="14">
                            <form method="POST" action="{{ route('admin.payroll.slip.update', $p) }}" class="d-flex gap-2 align-items-center flex-wrap">@csrf @method('PUT')
                                <label class="os-muted">Bonus</label><input type="number" min="0" name="bonus" value="{{ (float) $p->bonus }}" class="form-control form-control-sm" style="width:110px">
                                <label class="os-muted">Other deduction</label><input type="number" min="0" name="other_deduction" value="{{ (float) $p->other_deduction }}" class="form-control form-control-sm" style="width:110px">
                                <input name="other_deduction_note" value="{{ $p->other_deduction_note }}" class="form-control form-control-sm" style="width:240px" placeholder="Reason for deduction">
                                <button class="ins-btn">Save & recalculate</button></form></td></tr>
                    @endif
                @endforeach
                </tbody>
                <tfoot><tr><th>Total</th><th></th><th class="text-end">{{ inr($sum('gross') - $sum('bonus') - $sum('incentive')) }}</th><th class="text-end">{{ inr($sum('bonus') + $sum('incentive')) }}</th><th class="text-end">{{ inr($sum('gross')) }}</th>
                    <th class="text-end">{{ inr($sum('reimbursement')) }}</th><th class="text-end">{{ inr($sum('pf_employee')) }}</th><th class="text-end">{{ inr($sum('esi_employee')) }}</th><th class="text-end">{{ inr($sum('professional_tax')) }}</th>
                    <th class="text-end">{{ inr($sum('tds')) }}</th><th class="text-end">{{ inr($sum('advance_recovery')) }}</th><th class="text-end">{{ inr($sum('other_deduction')) }}</th><th class="text-end">{{ inr($sum('net_pay')) }}</th>@if($draft)<th></th>@endif</tr></tfoot>
            </table>
        </div>
    </x-ins.panel>

    @if($run->status === 'approved' && $u->hasPermission('payroll.approve'))
        <x-ins.panel title="Pay salaries" sub="One bank transfer batch for all net pay">
            <form method="POST" action="{{ route('admin.payroll.pay', $run) }}" class="d-flex gap-2 flex-wrap">@csrf
                <input type="date" name="paid_on" class="form-control" style="max-width:170px" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                <select name="bank_account_id" class="form-select" style="max-width:260px">@foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
                <input name="reference" class="form-control" style="max-width:240px" placeholder="Bank batch / UTR reference">
                <button class="ins-btn ins-btn-primary">Mark {{ inr($run->net_pay) }} paid</button>
            </form>
        </x-ins.panel>
    @endif
</x-ins.page>
@endsection
