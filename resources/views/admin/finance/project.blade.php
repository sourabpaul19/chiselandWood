@extends('layouts.admin')
@section('title', 'P&L · ' . $project->name)

@section('content')
@php
    $mTone = $pl['forecast_margin_pct'] === null ? null : ($pl['forecast_margin_pct'] < 0 ? 'neg' : ($pl['forecast_margin_pct'] < 10 ? 'warn' : 'pos'));
    $typeLabel = ['material_cost' => 'Material', 'subcontract_cost' => 'Subcontract', 'site_expense' => 'Site exp.'];
@endphp
<x-ins.page :title="$project->name" eyebrow="Project P&L & cost control" :printable="true" export="cc-table"
            :subtitle="($project->client?->user?->name ?? '') . ' · ' . $pl['progress'] . '% complete · contract ' . inr($pl['contract']) . ($project->contract ? ' (' . $project->contract->contract_no . ')' : '')">
    <x-slot:actions>
        <a href="{{ route('admin.projects.show', $project) }}" class="ins-btn">Project</a>
        <a href="{{ route('admin.project-pl.index') }}" class="ins-btn">All projects</a>
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Revenue booked" :value="inr_short($pl['revenue'])" icon="fa-arrow-trend-up" tone="hero"><span>work done ≈ {{ inr_short($pl['work_done_value']) }} at {{ $pl['progress'] }}%</span></x-ins.kpi>
        <x-ins.kpi label="Cost booked" :value="inr_short($pl['cost'])" icon="fa-helmet-safety" tone="warn"><span>+ {{ inr_short($cc['committed']) }} committed (open POs & WOs)</span></x-ins.kpi>
        <x-ins.kpi label="Forecast cost at completion" :value="inr_short($cc['eac'])" icon="fa-bullseye" :tone="$cc['vac'] < 0 ? 'neg' : 'pos'"><span>budget {{ inr_short($cc['budget']) }} · {{ $cc['vac'] < 0 ? 'over by ' . inr_short(-$cc['vac']) : 'under by ' . inr_short($cc['vac']) }}</span></x-ins.kpi>
        <x-ins.kpi label="Forecast margin" :value="($pl['forecast_margin_pct'] ?? '—') . '%'" icon="fa-sack-dollar" :tone="$mTone"><span>{{ inr($pl['forecast_margin']) }}{{ $cc['cpi'] ? ' · CPI ' . $cc['cpi'] : '' }}</span></x-ins.kpi>
    </div>

    <x-ins.panel title="Budget vs actual by WBS" sub="EAC: where work is let (POs, work orders) - budget or cost + commitments, whichever is higher; otherwise cost to date + remaining work at today's cost efficiency (CPI)" :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="cc-table">
                <thead><tr><th>WBS line</th><th class="text-end">Budget</th><th class="text-end">Actual</th><th class="text-end">Committed</th><th style="width:150px">Spent + committed</th><th class="text-end">Progress</th><th class="text-end">Earned</th><th class="text-end">CPI</th><th class="text-end">EAC</th><th class="text-end">Variance</th></tr></thead>
                <tbody>
                @foreach($cc['rows'] as $r)
                    @php $sp = $r->spent_pct; @endphp
                    <tr>
                        <td>{{ $r->label }}@if($r->actual)<div class="os-muted" style="font-size:11px">{{ $r->by_type->filter()->map(fn ($v, $k) => $typeLabel[$k] . ' ' . inr_short($v))->implode(' · ') }}</div>@endif</td>
                        <td class="text-end">{{ $r->budget ? inr($r->budget) : '—' }}</td>
                        <td class="text-end">{{ $r->actual ? inr($r->actual) : '—' }}</td>
                        <td class="text-end os-muted">{{ $r->committed ? inr($r->committed) : '—' }}</td>
                        <td>@if($sp !== null)<div class="progress" style="height:7px" title="{{ $sp }}% of budget"><div class="progress-bar {{ $sp > 100 ? 'bg-danger' : ($sp > 85 ? 'bg-warning' : '') }}" style="width:{{ min(100, $sp) }}%"></div></div><div class="os-muted" style="font-size:11px">{{ $sp }}%</div>@endif</td>
                        <td class="text-end">{{ $r->progress !== null ? round($r->progress) . '%' : '—' }}</td>
                        <td class="text-end os-muted">{{ $r->earned ? inr($r->earned) : '—' }}</td>
                        <td class="text-end {{ $r->cpi !== null && $r->cpi < 0.9 ? 'ins-neg fw-semibold' : '' }}">{{ $r->cpi ?? '—' }}</td>
                        <td class="text-end fw-semibold">{{ inr($r->eac) }}</td>
                        <td class="text-end text-nowrap {{ $r->vac < 0 ? 'ins-neg fw-semibold' : 'ins-pos' }}">{{ $r->vac < 0 ? '−' . inr(-$r->vac) : inr($r->vac) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><th>Total</th><th class="text-end">{{ inr($cc['budget']) }}</th><th class="text-end">{{ inr($cc['actual']) }}</th><th class="text-end">{{ inr($cc['committed']) }}</th><th></th><th class="text-end">{{ $cc['progress'] }}%</th><th class="text-end">{{ inr($cc['earned']) }}</th><th class="text-end">{{ $cc['cpi'] ?? '—' }}</th><th class="text-end">{{ inr($cc['eac']) }}</th><th class="text-end {{ $cc['vac'] < 0 ? 'ins-neg' : 'ins-pos' }}">{{ $cc['vac'] < 0 ? '−' . inr(-$cc['vac']) : inr($cc['vac']) }}</th></tr></tfoot>
            </table>
        </div>
    </x-ins.panel>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Profit & loss to date" sub="From the general ledger" :flush="true">
            <table class="ins-table"><tbody>
                <tr class="table-light"><td colspan="2" class="fw-semibold">Income</td></tr>
                @forelse($lines['income'] as $r)<tr><td class="ps-4"><a href="{{ route('admin.ledger.index', ['account' => $r->account->id, 'project' => $project->id, 'from' => '2026-04-01']) }}">{{ $r->account->name }}</a></td><td class="text-end">{{ inr($r->amount, 2) }}</td></tr>@empty<tr><td colspan="2" class="os-muted ps-4">Nothing invoiced yet</td></tr>@endforelse
                <tr class="table-light"><td colspan="2" class="fw-semibold">Costs</td></tr>
                @forelse($lines['expense'] as $r)<tr><td class="ps-4"><a href="{{ route('admin.ledger.index', ['account' => $r->account->id, 'project' => $project->id, 'from' => '2026-04-01']) }}">{{ $r->account->name }}</a></td><td class="text-end">{{ inr($r->amount, 2) }}</td></tr>@empty<tr><td colspan="2" class="os-muted ps-4">No cost booked</td></tr>@endforelse
            </tbody><tfoot><tr><th>Margin to date{{ $pl['margin_pct'] !== null ? ' (' . $pl['margin_pct'] . '%)' : '' }}</th><th class="text-end {{ $pl['margin'] < 0 ? 'ins-neg' : 'ins-pos' }}">{{ inr($pl['margin'], 2) }}</th></tr></tfoot></table>
        </x-ins.panel>
        <x-ins.panel title="Billing position">
            <table class="table table-sm mb-0">
                <tr><td>Contract incl. approved variations</td><td class="text-end">{{ inr($pl['contract']) }}</td></tr>
                <tr><td>Work done ({{ $pl['progress'] }}%)</td><td class="text-end">{{ inr($pl['work_done_value']) }}</td></tr>
                <tr><td>Certified by client (RA bills)</td><td class="text-end">{{ inr($pl['certified']) }}</td></tr>
                <tr><td>Revenue invoiced</td><td class="text-end">{{ inr($pl['revenue']) }}</td></tr>
                <tr class="{{ $pl['work_done_value'] - $pl['revenue'] > 0 ? 'fw-semibold' : '' }}"><td>Work done not yet billed</td><td class="text-end">{{ inr(max(0, $pl['work_done_value'] - $pl['revenue'])) }}</td></tr>
                <tr><td>Receivable</td><td class="text-end">{{ inr($pl['receivable']) }}</td></tr>
                <tr><td>Retention held by client</td><td class="text-end">{{ inr($pl['retention']) }}</td></tr>
            </table>
            @if($project->contract && auth()->user()->hasPermission('client_billing.create'))
                <a href="{{ route('admin.client-ra-bills.create', $project->contract) }}" class="ins-btn ins-btn-primary w-100 mt-3"><i class="fa-solid fa-file-invoice"></i> New RA bill</a>
            @endif
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
