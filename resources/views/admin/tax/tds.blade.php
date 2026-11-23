@extends('layouts.admin')
@section('title', 'TDS')

@section('content')
@php
    $u = auth()->user();
    $owed = $payable->filter(fn ($r) => !$r->challan)->sum('amount');
    $overdue = $payable->where('overdue', true);
@endphp
<x-ins.page title="TDS" eyebrow="Tax" :printable="true"
            subtitle="TDS we deduct from contractors (194C) and suppliers (194Q) and deposit by the 7th of the next month, and TDS our clients deduct from us.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($overdue->isNotEmpty())<div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> {{ $overdue->count() }} TDS deposit{{ $overdue->count() > 1 ? 's are' : ' is' }} overdue - interest runs at 1.5% a month until deposited.</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="To deposit" :value="inr($owed)" icon="fa-building-columns" :tone="$overdue->isNotEmpty() ? 'neg' : ($owed ? 'warn' : 'pos')"><span>{{ $overdue->isNotEmpty() ? $overdue->count() . ' overdue' : 'nothing overdue' }}</span></x-ins.kpi>
        <x-ins.kpi label="Deposited this year" :value="inr($challans->sum('amount'))" icon="fa-receipt" tone="pos"><span>{{ $challans->count() }} challans · interest {{ inr($challans->sum('interest')) }}</span></x-ins.kpi>
        <x-ins.kpi label="Deducted by clients" :value="inr($received->sum('tds_amount'))" icon="fa-hand-holding-dollar" tone="info"><span>claim against our tax</span></x-ins.kpi>
        <x-ins.kpi label="Form 16A pending" :value="$received->where('tds_certificate_received', false)->count()" icon="fa-file-circle-question" :tone="$received->where('tds_certificate_received', false)->count() ? 'warn' : 'pos'" />
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="TDS deducted by us" sub="By month and section, from the ledger" :flush="true">
            <table class="ins-table"><thead><tr><th>Month</th><th>Section</th><th>Deductees</th><th class="text-end">Amount</th><th>Due</th><th>Challan</th></tr></thead><tbody>
            @forelse($payable as $r)
                <tr>
                    <td class="text-nowrap fw-semibold">{{ \Carbon\Carbon::parse($r->period . '-01')->format('M Y') }}</td>
                    <td>{{ $r->section }}</td>
                    <td style="font-size:12px">@foreach($r->parties as $p)<div>{{ $p->name }} <span class="os-muted">{{ $p->pan ? 'PAN ' . $p->pan : 'PAN missing - 20% rate applies' }}</span> · {{ inr($p->amount, 2) }}</div>@endforeach</td>
                    <td class="text-end fw-semibold">{{ inr($r->amount, 2) }}</td>
                    <td class="text-nowrap">{{ $r->due_date->format('d M Y') }}</td>
                    <td>@if($r->challan)<span class="os-pill is-{{ $r->late_months ? 'warn' : 'pos' }}">{{ $r->challan->challan_no }} · {{ $r->challan->deposited_on->format('d M') }}</span>@if((float) $r->challan->interest)<div class="os-muted" style="font-size:11px">interest {{ inr($r->challan->interest) }}</div>@endif
                        @else<span class="os-pill is-{{ $r->overdue ? 'neg' : 'warn' }}">{{ $r->overdue ? 'Overdue' : 'Due' }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="ins-empty">No TDS deducted yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        @if($u->hasPermission('tax.create'))
            <x-ins.panel title="Record a challan (ITNS 281)">
                @php $next = $payable->first(fn ($r) => !$r->challan); @endphp
                <form method="POST" action="{{ route('admin.tds.challan') }}" class="d-grid gap-2">@csrf
                    <div class="d-flex gap-2"><select name="section" class="form-select">@foreach(\App\Models\TdsChallan::SECTIONS as $k => $l)<option value="{{ $k }}" @selected($next?->section === $k)>{{ $l }}</option>@endforeach</select>
                        <input type="month" name="period" class="form-control" value="{{ $next?->period ?? today()->subMonth()->format('Y-m') }}"></div>
                    <input type="number" step="0.01" min="1" name="amount" class="form-control" value="{{ $next?->amount }}" placeholder="TDS amount">
                    <div class="d-flex gap-2"><input name="challan_no" class="form-control" placeholder="Challan serial no." maxlength="20"><input name="bsr_code" class="form-control" placeholder="BSR code (7 digits)" maxlength="7"></div>
                    <div class="d-flex gap-2"><input type="date" name="deposited_on" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                        <select name="bank_account_id" class="form-select">@foreach($banks->where('is_bank', true) as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
                    <input type="number" step="1" min="0" name="interest" class="form-control" placeholder="Interest (blank = calculate 1.5%/month if late)">
                    <button class="ins-btn ins-btn-primary">Record & post</button>
                </form>
            </x-ins.panel>
        @endif
    </div>

    <x-ins.panel title="TDS deducted by clients" sub="Tick when the Form 16A arrives (and matches Form 26AS)" :flush="true">
        <table class="ins-table"><thead><tr><th>Receipt</th><th>Date</th><th>Client</th><th>Invoice</th><th class="text-end">Received</th><th class="text-end">TDS</th><th>Form 16A</th></tr></thead><tbody>
        @forelse($received as $p)
            @php $inv = $p->serviceInvoice ?? $p->invoice; @endphp
            <tr><td>{{ $p->receipt_no }}</td><td>{{ \Carbon\Carbon::parse($p->payment_date)->format('d M Y') }}</td><td>{{ $inv?->client?->user?->name }}</td><td>{{ $inv?->invoice_no }}</td>
                <td class="text-end">{{ inr($p->amount) }}</td><td class="text-end fw-semibold">{{ inr($p->tds_amount) }}</td>
                <td>@if($u->hasPermission('tax.edit'))<form method="POST" action="{{ route('admin.tds.certificate', $p) }}" class="m-0">@csrf<button class="os-pill is-{{ $p->tds_certificate_received ? 'pos' : 'warn' }} border-0">{{ $p->tds_certificate_received ? 'Received' : 'Pending' }}</button></form>
                    @else<span class="os-pill is-{{ $p->tds_certificate_received ? 'pos' : 'warn' }}">{{ $p->tds_certificate_received ? 'Received' : 'Pending' }}</span>@endif</td></tr>
        @empty
            <tr><td colspan="7"><div class="ins-empty">No client has deducted TDS yet.</div></td></tr>
        @endforelse
        </tbody></table>
    </x-ins.panel>
</x-ins.page>
@endsection
