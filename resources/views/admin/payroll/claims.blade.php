@extends('layouts.admin')
@section('title', 'Advances & claims')

@section('content')
@php $u = auth()->user(); $canDecide = $u->hasPermission('payroll.approve'); @endphp
<x-ins.page title="Advances & claims" eyebrow="Payroll" :printable="true"
            subtitle="Salary advances (paid now, recovered in instalments from salary) and expense claims (approved claims are paid with the next salary).">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('admin.hr._nav', ['active' => 'payroll.claims'])

    <x-ins.panel title="Expense claims" :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Date</th><th>Employee</th><th>What</th><th>Project</th><th class="text-end">Amount</th><th>Receipt</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($reimbursements as $c)
                    <tr>
                        <td class="text-nowrap">{{ $c->claim_date->format('d M Y') }}</td>
                        <td class="fw-semibold">{{ $c->staff->name() }}</td>
                        <td>{{ \App\Models\Reimbursement::CATEGORIES[$c->category] ?? $c->category }}<div class="os-muted">{{ $c->description }}</div>@if($c->decision_note)<div class="os-step-comment">{{ $c->decider?->name }}: {{ $c->decision_note }}</div>@endif</td>
                        <td class="os-muted">{{ $c->project?->name ?? '—' }}</td>
                        <td class="text-end fw-semibold">{{ inr($c->amount, 2) }}</td>
                        <td>@if($c->receipt_path)<a href="{{ route('admin.payroll.claims.receipt', $c) }}" target="_blank"><i class="fa-regular fa-file-image"></i> view</a>@endif</td>
                        <td>@if($c->status === 'submitted' && $canDecide && $c->staff->user_id !== $u->id)
                            <form method="POST" action="{{ route('admin.payroll.claims.decide', $c) }}" class="d-flex gap-1">@csrf
                                <input name="note" class="form-control form-control-sm" style="width:110px" placeholder="Note">
                                <button name="decision" value="approved" class="ins-btn ins-btn-primary">Approve</button><button name="decision" value="rejected" class="ins-btn os-btn-danger">Reject</button></form>
                            @else<span class="os-pill is-{{ \App\Models\Reimbursement::TONES[$c->status] }}">{{ \App\Models\Reimbursement::STATUSES[$c->status] }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No claims.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>

    <x-ins.panel title="Salary advances" :flush="true">
        <table class="ins-table">
            <thead><tr><th>Employee</th><th>Reason</th><th class="text-end">Amount</th><th class="text-end">Per month</th><th class="text-end">Outstanding</th><th>Status</th><th style="min-width:360px"></th></tr></thead>
            <tbody>
            @forelse($advances as $a)
                <tr>
                    <td class="fw-semibold">{{ $a->staff->name() }}</td><td>{{ $a->reason }}</td>
                    <td class="text-end">{{ inr($a->amount) }}</td><td class="text-end">{{ inr($a->monthly_recovery) }}</td>
                    <td class="text-end">{{ $a->status === 'paid' ? inr($a->outstanding()) : '—' }}</td>
                    <td><span class="os-pill is-{{ \App\Models\SalaryAdvance::TONES[$a->status] }}">{{ \App\Models\SalaryAdvance::STATUSES[$a->status] }}</span>@if($a->paid_on)<div class="os-muted" style="font-size:11px">paid {{ $a->paid_on->format('d M') }}</div>@endif</td>
                    <td>@if($canDecide && $a->staff->user_id !== $u->id)
                        @if($a->status === 'requested')
                            <form method="POST" action="{{ route('admin.payroll.advances.decide', $a) }}" class="d-flex gap-1">@csrf
                                <input type="number" name="monthly_recovery" value="{{ (float) $a->monthly_recovery }}" class="form-control form-control-sm" style="width:100px" title="Monthly recovery">
                                <button name="decision" value="approved" class="ins-btn ins-btn-primary">Approve</button><button name="decision" value="rejected" class="ins-btn os-btn-danger">Reject</button></form>
                        @elseif($a->status === 'approved')
                            <form method="POST" action="{{ route('admin.payroll.advances.pay', $a) }}" class="d-flex gap-1">@csrf
                                <input type="date" name="paid_on" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" style="width:135px">
                                <select name="mode" class="form-select form-select-sm" style="width:85px">@foreach(['NEFT', 'IMPS', 'UPI', 'Cheque', 'Cash'] as $m)<option>{{ $m }}</option>@endforeach</select>
                                <select name="bank_account_id" class="form-select form-select-sm" style="width:110px">@foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
                                <input name="reference" class="form-control form-control-sm" placeholder="UTR" style="width:90px"><button class="ins-btn">Pay</button></form>
                        @endif
                    @endif</td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="ins-empty">No advances.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>
</x-ins.page>
@endsection
