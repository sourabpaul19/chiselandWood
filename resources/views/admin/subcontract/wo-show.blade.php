@extends('layouts.admin')
@section('title', $wo->wo_no)

@section('content')
@php
    $woTone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'completed' => 'info', 'cancelled' => 'muted'];
    $billTone = ['draft' => 'muted', 'submitted' => 'warn', 'site_verified' => 'warn', 'certified' => 'warn', 'pm_approved' => 'info', 'accounts_verified' => 'info', 'partially_paid' => 'info', 'paid' => 'pos', 'rejected' => 'neg'];
    $u = auth()->user();
    $certVal = $wo->certifiedValue();
    $live = $wo->raBills->where('status', '!=', 'rejected');
@endphp
<x-ins.page :title="$wo->wo_no . ' · ' . $wo->title" eyebrow="Work order" :printable="true"
            :subtitle="($wo->vendor?->displayName() ?? '') . ' · ' . ($wo->project?->name ?? '') . ' · ' . $wo->start_date?->format('d M') . ' - ' . $wo->end_date?->format('d M Y')">
    <x-slot:actions>
        <span class="os-pill is-{{ $woTone[$wo->status] }}">{{ $wo->status === 'approved' ? 'Issued' : \App\Models\WorkOrder::STATUSES[$wo->status] }}</span>
        @if($wo->isEditable() && $u->hasPermission('subcontract.edit'))<a href="{{ route('admin.work-orders.edit', $wo) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
        @if($wo->status === 'approved' && $u->hasPermission('subcontract.create'))<a href="{{ route('admin.ra-bills.create', $wo) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-file-invoice"></i> Raise RA bill</a>@endif
        @if($wo->status === 'approved' && $u->hasPermission('subcontract.approve'))
            <form method="POST" action="{{ route('admin.work-orders.status', $wo) }}" class="m-0" onsubmit="return confirm('Mark {{ $wo->wo_no }} completed? No more RA bills can be raised.')">@csrf<input type="hidden" name="status" value="completed"><button class="ins-btn">Mark completed</button></form>
        @endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @include('partials.approval-box', ['approval' => $approval, 'canDecide' => $canDecide,
        'submitRoute' => $wo->isEditable() && $u->hasPermission('subcontract.edit') ? route('admin.work-orders.submit', $wo) : null, 'submitLabel' => 'Send for approval'])

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Work order value" :value="inr($wo->value)" icon="fa-file-contract" tone="hero"><span>+ {{ (float) $wo->gst_rate }}% GST</span></x-ins.kpi>
        <x-ins.kpi label="Certified" :value="inr($certVal)" icon="fa-stamp" tone="info"><span>{{ (float) $wo->value ? round($certVal / $wo->value * 100) : 0 }}% of value</span></x-ins.kpi>
        <x-ins.kpi label="Paid" :value="inr($live->sum('paid_amount'))" icon="fa-indian-rupee-sign" tone="pos"><span>{{ inr($live->sum(fn ($b) => $b->balance())) }} still due</span></x-ins.kpi>
        <x-ins.kpi label="Advance / retention" :value="inr($wo->advanceRecovered()) . ' / ' . inr($live->sum('retention_amount'))" icon="fa-vault"><span>advance recovered of {{ inr($wo->advanceAmount()) }} · retention held</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Rates & progress" :flush="true">
            <table class="ins-table">
                <thead><tr><th>#</th><th>Description</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Amount</th><th class="text-end">Certified</th><th style="width:120px"></th></tr></thead>
                <tbody>
                @foreach($wo->items as $it)
                    @php $c = $certified[$it->id] ?? 0; $p = (float) $it->quantity ? min(100, round($c / $it->quantity * 100)) : 0; @endphp
                    <tr><td class="os-muted">{{ $it->sort }}</td><td>{{ $it->description }}</td>
                        <td class="text-end">{{ (float) $it->quantity }} {{ $it->uom }}</td><td class="text-end">{{ inr($it->rate) }}</td><td class="text-end">{{ inr($it->amount) }}</td>
                        <td class="text-end">{{ (float) $c }} {{ $it->uom }}</td>
                        <td><div class="progress" style="height:6px" title="{{ $p }}%"><div class="progress-bar" style="width:{{ $p }}%"></div></div></td></tr>
                @endforeach
                </tbody>
                <tfoot><tr><th colspan="4" class="text-end">Total</th><th class="text-end">{{ inr($wo->value) }}</th><th class="text-end">{{ inr($certVal) }}</th><th></th></tr></tfoot>
            </table>
        </x-ins.panel>
        <x-ins.panel title="Terms">
            <dl class="row mb-0 small">
                <dt class="col-5 fw-normal os-muted">Contractor</dt><dd class="col-7">{{ $wo->vendor?->displayName() }}@if($wo->vendor?->pan)<div class="os-muted">PAN {{ $wo->vendor->pan }}</div>@endif</dd>
                <dt class="col-5 fw-normal os-muted">WBS</dt><dd class="col-7">{{ $wo->wbs ? $wo->wbs->code . ' · ' . $wo->wbs->name : '—' }}</dd>
                <dt class="col-5 fw-normal os-muted">Advance</dt><dd class="col-7">{{ (float) $wo->advance_pct }}% ({{ inr($wo->advanceAmount()) }})
                    @if((float) $wo->advance_pct)<div class="os-muted">paid {{ inr($wo->advancePaid()) }} · recovered {{ inr($wo->advanceRecovered()) }}</div>@endif</dd>
                <dt class="col-5 fw-normal os-muted">Retention</dt><dd class="col-7">{{ (float) $wo->retention_pct }}%</dd>
                <dt class="col-5 fw-normal os-muted">GST / TDS</dt><dd class="col-7">{{ (float) $wo->gst_rate }}% / {{ (float) $wo->tds_rate }}%</dd>
                <dt class="col-5 fw-normal os-muted">Payment terms</dt><dd class="col-7">{{ $wo->payment_terms ?: '—' }}</dd>
                <dt class="col-5 fw-normal os-muted">Created by</dt><dd class="col-7">{{ $wo->creator?->name }} · {{ $wo->created_at->format('d M Y') }}</dd>
            </dl>
            @if($wo->scope)<div class="os-muted mt-2" style="white-space:pre-line">{{ $wo->scope }}</div>@endif
            @php $advLeft = round($wo->advanceAmount() - $wo->advancePaid(), 2); @endphp
            @if($wo->status === 'approved' && $advLeft > 0 && $u->hasPermission('payables.create'))
                <hr><div class="fw-semibold mb-2">Pay mobilisation advance <span class="os-muted fw-normal">({{ inr($advLeft) }} due)</span></div>
                <form method="POST" action="{{ route('admin.work-orders.pay-advance', $wo) }}" class="d-grid gap-2">@csrf
                    <div class="d-flex gap-2"><input type="date" name="payment_date" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                        <input type="number" step="0.01" min="1" max="{{ $advLeft }}" name="amount" value="{{ $advLeft }}" class="form-control form-control-sm"></div>
                    <div class="d-flex gap-2"><select name="mode" class="form-select form-select-sm">@foreach(['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Cash'] as $m)<option>{{ $m }}</option>@endforeach</select>
                        <input name="reference" class="form-control form-control-sm" placeholder="UTR / cheque"></div>
                    <button class="ins-btn">Pay advance</button>
                </form>
            @endif
        </x-ins.panel>
    </div>

    <x-ins.panel title="RA bills" :flush="true">
        <table class="ins-table">
            <thead><tr><th>RA bill</th><th>Period to</th><th class="text-end">Gross</th><th class="text-end">Deductions</th><th class="text-end">Net payable</th><th class="text-end">Paid</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($wo->raBills as $b)
                <tr><td><a href="{{ route('admin.ra-bills.show', $b) }}" class="fw-semibold">{{ $b->ra_no }}</a></td><td>{{ $b->period_to?->format('d M Y') }}</td>
                    <td class="text-end">{{ inr($b->gross_amount) }}</td>
                    <td class="text-end os-muted">{{ inr((float) $b->advance_recovery + (float) $b->retention_amount + (float) $b->tds_amount + (float) $b->other_deductions) }}</td>
                    <td class="text-end fw-semibold">{{ inr($b->net_payable) }}</td><td class="text-end">{{ inr($b->paid_amount) }}</td>
                    <td><span class="os-pill is-{{ $billTone[$b->status] }}">{{ \App\Models\RaBill::STATUSES[$b->status] }}</span></td></tr>
            @empty
                <tr><td colspan="7"><div class="ins-empty">No RA bills yet.{{ $wo->status === 'approved' ? ' The contractor can claim from their portal, or raise one here.' : '' }}</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>
</x-ins.page>
@endsection
