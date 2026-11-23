@extends('layouts.admin')
@section('title', 'Supplier bills')

@section('content')
@php
    $tone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'info', 'rejected' => 'neg', 'partially_paid' => 'brand', 'paid' => 'pos', 'cancelled' => 'muted'];
    $u = auth()->user();
@endphp
<x-ins.page title="Supplier bills" eyebrow="Payables" :printable="false" export="bills-table"
            subtitle="Supplier invoices checked against the PO and goods received, approved, then paid.">
    <x-slot:actions>
        <a href="{{ route('admin.vendor-payments.index') }}" class="ins-btn"><i class="fa-solid fa-money-bill-transfer"></i> Payments</a>
        @if($u->hasPermission('payables.create'))<a href="{{ route('admin.vendor-bills.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Enter bill</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-5">
        <x-ins.kpi label="Outstanding" :value="inr_short($stats['outstanding'])" icon="fa-file-invoice-dollar" tone="hero" :href="route('admin.vendor-bills.index', ['status' => 'unpaid'])"><span>approved, unpaid</span></x-ins.kpi>
        <x-ins.kpi label="Overdue" :value="inr_short($stats['overdue'])" icon="fa-clock" :tone="$stats['overdue'] ? 'neg' : 'pos'" :href="route('admin.vendor-bills.index', ['status' => 'overdue'])" />
        <x-ins.kpi label="Due in 7 days" :value="inr_short($stats['due_week'])" icon="fa-calendar-week" tone="warn" />
        <x-ins.kpi label="Match problems" :value="$stats['mismatch']" icon="fa-not-equal" :tone="$stats['mismatch'] ? 'neg' : 'pos'" :href="route('admin.vendor-bills.index', ['status' => 'mismatch'])"><span>PO / GRN / invoice differ</span></x-ins.kpi>
        <x-ins.kpi label="Paid, 30 days" :value="inr_short($stats['paid_30'])" icon="fa-money-bill-transfer" tone="info"><span>{{ $stats['pending'] }} bills awaiting approval</span></x-ins.kpi>
    </div>

    <x-ins.panel title="Payables aging">
        <div class="ins-grid ins-g-5" style="margin:0">
            @foreach($aging as $k => $v)
                <div><div class="os-muted">{{ $k === 'current' ? 'Not yet due' : $k . ' days overdue' }}</div><div class="fw-semibold {{ $k !== 'current' && $v > 0 ? 'ins-neg' : '' }}" style="font-size:18px">{{ inr($v) }}</div>
                    <div class="os-budget-track"><div class="os-budget-fill {{ $k === 'current' ? '' : 'is-neg' }}" style="width:{{ $stats['outstanding'] > 0 ? max(2, round($v / $stats['outstanding'] * 100)) : 0 }}%"></div></div></div>
            @endforeach
        </div>
    </x-ins.panel>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                <select name="status" class="form-select form-select-sm"><option value="">All bills</option>
                    @foreach(['unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'mismatch' => 'Match problems', 'pending' => 'Awaiting approval', 'draft' => 'Draft', 'paid' => 'Paid'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
                <select name="vendor" class="form-select form-select-sm"><option value="">All suppliers</option>@foreach($vendors as $v)<option value="{{ $v->id }}" @selected(request('vendor') == $v->id)>{{ $v->displayName() }}</option>@endforeach</select>
                <button class="ins-btn"><i class="fa-solid fa-filter"></i></button>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="bills-table">
                <thead><tr><th>Bill</th><th>Supplier</th><th>PO</th><th>Due</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Match</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($bills as $b)
                    <tr>
                        <td><a href="{{ route('admin.vendor-bills.show', $b) }}" class="fw-semibold">{{ $b->bill_no }}</a><div class="os-muted">inv {{ $b->vendor_invoice_no }} · {{ $b->vendor_invoice_date->format('d M Y') }}</div></td>
                        <td><a href="{{ route('admin.payables.vendor', $b->inventory_vendor_id) }}">{{ $b->vendor?->displayName() }}</a></td>
                        <td>{{ $b->purchaseOrder?->po_number ?? '—' }}@if($b->project)<div class="os-muted">{{ $b->project->name }}</div>@endif</td>
                        <td class="{{ $b->isOverdue() ? 'ins-neg' : '' }}">{{ $b->due_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ inr($b->total) }}</td>
                        <td class="text-end fw-semibold">{{ $b->balance() > 0 ? inr($b->balance()) : '—' }}</td>
                        <td><span class="os-pill is-{{ ['matched' => 'pos', 'mismatch' => 'neg', 'not_applicable' => 'muted'][$b->match_status] }}">{{ ['matched' => 'Matched', 'mismatch' => 'Mismatch', 'not_applicable' => 'No PO'][$b->match_status] }}</span></td>
                        <td><span class="os-pill is-{{ $b->isOverdue() ? 'neg' : $tone[$b->status] }}">{{ $b->isOverdue() ? 'Overdue' : \App\Models\VendorBill::STATUSES[$b->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="ins-empty">No supplier bills yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $bills->links() }}</div>
</x-ins.page>
@endsection
