@extends('layouts.admin')
@section('title', 'Estimates & BOQ')

@section('content')
@php $tone = ['draft' => 'muted', 'in_approval' => 'warn', 'approved' => 'pos', 'quoted' => 'info', 'won' => 'brand', 'lost' => 'neg']; @endphp
<x-ins.page title="Estimates & BOQ" eyebrow="Pre-sales" :printable="false" export="estimates-table"
            subtitle="Cost build-up from material, labour, subcontract, transport, overheads, contingency and margin - versioned, never overwritten, and approved before it is quoted.">
    <x-slot:actions>
        <a href="{{ route('admin.rates.index') }}" class="ins-btn"><i class="fa-solid fa-book"></i> Rate library</a>
        @if(auth()->user()->hasPermission('estimates.create'))<a href="{{ route('admin.estimates.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> New estimate</a>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Open estimate value" :value="inr_short($stats['pipeline'])" icon="fa-calculator" tone="hero"><span>draft, approved and quoted</span></x-ins.kpi>
        <x-ins.kpi label="Average margin" :value="$stats['avg_margin'] === null ? '–' : $stats['avg_margin'] . '%'" icon="fa-percent"
                   :tone="$stats['avg_margin'] === null ? null : ($stats['avg_margin'] < 10 ? 'neg' : ($stats['avg_margin'] < 18 ? 'warn' : 'pos'))"><span>selling minus loaded cost</span></x-ins.kpi>
        <x-ins.kpi label="Waiting for approval" :value="$stats['in_approval']" icon="fa-stamp" :tone="$stats['in_approval'] ? 'warn' : null" :href="route('admin.estimates.index', ['status' => 'in_approval'])" />
        <x-ins.kpi label="Won" :value="inr_short($stats['won'])" icon="fa-trophy" tone="pos" />
    </div>

    <nav class="os-tabs">
        <a href="{{ route('admin.estimates.index') }}" class="{{ !request('status') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(\App\Models\Estimate::STATUSES as $k => $label)
            <a href="{{ route('admin.estimates.index', ['status' => $k]) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ $label }} <b>{{ $counts[$k] ?? 0 }}</b></a>
        @endforeach
    </nav>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Number or title">
                <button class="ins-btn"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="estimates-table">
                <thead><tr><th>Estimate</th><th>For</th><th>Version</th><th class="text-end">Cost</th><th class="text-end">Selling</th><th class="text-end">Margin</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($estimates as $e)
                    @php $v = $e->currentVersion; $m = $v?->marginPct(); @endphp
                    <tr>
                        <td><a href="{{ route('admin.estimates.show', $e) }}" class="fw-semibold">{{ $e->title }}</a>
                            <div class="os-muted">{{ $e->estimate_no }}{{ $e->owner ? ' · ' . $e->owner->name : '' }} · {{ $e->updated_at->diffForHumans() }}</div></td>
                        <td>{{ $e->partyLabel() }}
                            <div class="os-muted">@if($e->lead){{ $e->lead->lead_id }}@endif @if($e->tender){{ $e->tender->tender_no }}@endif</div></td>
                        <td>V{{ $v?->version_no }}@if($e->approvedVersion)<div class="os-muted">V{{ $e->approvedVersion->version_no }} approved</div>@endif</td>
                        <td class="text-end">{{ inr($v?->total_cost ?? 0) }}</td>
                        <td class="text-end fw-semibold">{{ inr($v?->selling_value ?? 0) }}</td>
                        <td class="text-end {{ $m === null ? '' : ($m < 10 ? 'ins-neg' : ($m < 18 ? 'ins-warn' : 'ins-pos')) }}">{{ $m === null ? '—' : $m . '%' }}</td>
                        <td><span class="os-pill is-{{ $tone[$e->status] ?? 'muted' }}">{{ \App\Models\Estimate::STATUSES[$e->status] ?? $e->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No estimates yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $estimates->links() }}</div>
</x-ins.page>
@endsection
