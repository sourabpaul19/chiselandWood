@extends('layouts.admin')
@section('title', 'Work orders & RA bills')

@section('content')
@php
    $woTone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'completed' => 'info', 'cancelled' => 'muted'];
    $woLabel = ['approved' => 'Issued'];
@endphp
<x-ins.page title="Work orders & RA bills" eyebrow="Subcontract" export="wo-table"
            subtitle="Contractor work orders, running-account bills and their path to payment.">
    <x-slot:actions>
        @if(auth()->user()->hasPermission('subcontract.create'))<a href="{{ route('admin.work-orders.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Work order</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Work orders issued" :value="inr_short($stats['value'])" icon="fa-file-contract" tone="hero"><span>value before GST</span></x-ins.kpi>
        <x-ins.kpi label="Certified to date" :value="inr_short($stats['certified'])" icon="fa-stamp" tone="info"><span>{{ $stats['value'] ? round($stats['certified'] / $stats['value'] * 100) : 0 }}% of issued value</span></x-ins.kpi>
        <x-ins.kpi label="Ready to pay" :value="inr_short($stats['payable'])" icon="fa-indian-rupee-sign" :tone="$stats['payable'] ? 'warn' : 'pos'"><span>verified by accounts</span></x-ins.kpi>
        <x-ins.kpi label="Retention held" :value="inr_short($stats['retention'])" icon="fa-vault" tone="pos"><span>{{ $stats['in_flow'] }} bills in certification</span></x-ins.kpi>
    </div>

    @if($pendingBills->isNotEmpty())
        <x-ins.panel title="RA bills in progress" sub="Oldest first - each one waits for the stage shown" :flush="true">
            <table class="ins-table">
                <thead><tr><th>RA bill</th><th>Contractor</th><th>Project</th><th>Claimed</th><th class="text-end">Gross</th><th>Waiting for</th><th></th></tr></thead>
                <tbody>
                @foreach($pendingBills as $b)
                    @php $f = \App\Models\RaBill::FLOW[$b->status]; @endphp
                    <tr><td><a href="{{ route('admin.ra-bills.show', $b) }}" class="fw-semibold">{{ $b->ra_no }}</a></td>
                        <td>{{ $b->workOrder->vendor?->displayName() }}</td><td>{{ $b->workOrder->project?->name }}</td>
                        <td class="os-muted">{{ $b->created_at->diffForHumans() }}</td><td class="text-end">{{ inr($b->gross_amount) }}</td>
                        <td><span class="os-pill is-warn">{{ $f[1] }}</span></td>
                        <td class="text-end">@if(auth()->user()->hasPermission($f[2]))<a href="{{ route('admin.ra-bills.show', $b) }}" class="ins-btn">Open</a>@endif</td></tr>
                @endforeach
                </tbody>
            </table>
        </x-ins.panel>
    @endif

    <nav class="os-tabs">
        <a href="{{ route('admin.work-orders.index', request()->except('status', 'page')) }}" class="{{ !request('status') ? 'is-on' : '' }}">All</a>
        @foreach(\App\Models\WorkOrder::STATUSES as $k => $l)<a href="{{ route('admin.work-orders.index', ['status' => $k] + request()->except('status', 'page')) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ $woLabel[$k] ?? $l }}</a>@endforeach
        <form method="GET" class="ms-auto m-0">@if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
            <select name="project" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All projects</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->name }}</option>@endforeach</select></form>
    </nav>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="wo-table">
                <thead><tr><th>WO</th><th>Contractor</th><th>Project</th><th>Scope</th><th>Period</th><th class="text-end">Value</th><th class="text-end">Certified</th><th>RA bills</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($orders as $w)
                    @php $cert = $w->certifiedValue(); @endphp
                    <tr>
                        <td><a href="{{ route('admin.work-orders.show', $w) }}" class="fw-semibold">{{ $w->wo_no }}</a></td>
                        <td>{{ $w->vendor?->displayName() }}</td>
                        <td>{{ $w->project?->name }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($w->title, 40) }}</td>
                        <td class="os-muted text-nowrap">{{ $w->start_date?->format('d M') }} - {{ $w->end_date?->format('d M y') }}</td>
                        <td class="text-end">{{ inr($w->value) }}</td>
                        <td class="text-end">{{ inr($cert) }}<div class="os-muted">{{ (float) $w->value ? round($cert / $w->value * 100) : 0 }}%</div></td>
                        <td>{{ $w->raBills->count() ?: '—' }}</td>
                        <td><span class="os-pill is-{{ $woTone[$w->status] ?? 'muted' }}">{{ $woLabel[$w->status] ?? \App\Models\WorkOrder::STATUSES[$w->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="ins-empty">No work orders yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    {{ $orders->links() }}
</x-ins.page>
@endsection
