@extends('layouts.admin')
@section('title', 'Project P&L')

@section('content')
@php
    $tone = fn ($m) => $m === null ? 'muted' : ($m < 0 ? 'neg' : ($m < 10 ? 'warn' : 'pos'));
    $live = $rows->filter(fn ($r) => $r->contract > 0);
@endphp
<x-ins.page title="Project P&L" eyebrow="Controls" :printable="true" export="pf-table"
            subtitle="Revenue and cost booked to each project, and the margin forecast at completion (contract incl. approved variations − forecast cost).">
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Contract value (live)" :value="inr_short($live->sum('contract'))" icon="fa-file-signature" tone="hero"><span>{{ $live->count() }} projects</span></x-ins.kpi>
        <x-ins.kpi label="Revenue booked" :value="inr_short($rows->sum('revenue'))" icon="fa-arrow-trend-up" tone="info" />
        <x-ins.kpi label="Cost booked" :value="inr_short($rows->sum('cost'))" icon="fa-helmet-safety" tone="warn" />
        <x-ins.kpi label="Forecast margin" :value="inr_short($live->sum('forecast_margin'))" icon="fa-bullseye" :tone="$live->sum('forecast_margin') >= 0 ? 'pos' : 'neg'">
            <span>{{ $live->sum('contract') ? round($live->sum('forecast_margin') / $live->sum('contract') * 100, 1) : 0 }}% of contract value</span></x-ins.kpi>
    </div>
    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="pf-table">
                <thead><tr><th>Project</th><th class="text-end">Progress</th><th class="text-end">Contract</th><th class="text-end">Revenue booked</th><th class="text-end">Cost booked</th><th class="text-end">Margin to date</th><th class="text-end">Forecast cost (EAC)</th><th class="text-end">Forecast margin</th><th class="text-end">Receivable</th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    <tr>
                        <td><a href="{{ route('admin.project-pl.show', $r->project) }}" class="fw-semibold">{{ $r->project->name }}</a></td>
                        <td class="text-end">{{ $r->progress }}%</td>
                        <td class="text-end">{{ $r->contract ? inr($r->contract) : '—' }}</td>
                        <td class="text-end">{{ inr($r->revenue) }}</td>
                        <td class="text-end">{{ inr($r->cost) }}</td>
                        <td class="text-end {{ $r->margin < 0 ? 'ins-neg' : '' }}">{{ inr($r->margin) }}@if($r->margin_pct !== null)<div class="os-muted">{{ $r->margin_pct }}%</div>@endif</td>
                        <td class="text-end">{{ $r->eac ? inr($r->eac) : '—' }}</td>
                        <td class="text-end">@if($r->contract)<span class="os-pill is-{{ $tone($r->forecast_margin_pct) }}">{{ $r->forecast_margin_pct }}%</span><div class="os-muted">{{ inr($r->forecast_margin) }}</div>@else — @endif</td>
                        <td class="text-end">{{ $r->receivable ? inr($r->receivable) : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <p class="ins-foot-note">Revenue and cost come from the general ledger (tax invoices, supplier and subcontract bills, site expenses tagged to the project). Office overheads are not allocated to projects.</p>
</x-ins.page>
@endsection
