@extends('layouts.admin')
@section('title', 'Rate library')

@section('content')
@php
    $canCreate = auth()->user()->hasPermission('rates.create');
    $typeIcon = ['material' => 'fa-cubes', 'labour' => 'fa-person-digging', 'subcontract' => 'fa-handshake', 'equipment' => 'fa-screwdriver-wrench', 'transport' => 'fa-truck', 'overhead' => 'fa-building'];
@endphp
<x-ins.page title="Rate library" eyebrow="Pre-sales" :printable="true" export="rates-table"
            subtitle="One source of truth for material, labour, subcontract, equipment and transport rates. Every change is kept, so estimates always use today's numbers.">
    <x-slot:actions>
        @if($canCreate)<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#rateModal"><i class="fa-solid fa-plus"></i> Add rate</button>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Active rates" :value="$stats['total']" icon="fa-book" tone="hero" />
        <x-ins.kpi label="Changed in 30 days" :value="$stats['changed_30']" icon="fa-arrow-trend-up" tone="info" />
        <x-ins.kpi label="Not reviewed in 6 months" :value="$stats['stale']" icon="fa-clock" :tone="$stats['stale'] ? 'warn' : 'pos'"><span>{{ $stats['stale'] ? 'check these before quoting' : 'all fresh' }}</span></x-ins.kpi>
    </div>

    <nav class="os-tabs">
        <a href="{{ route('admin.rates.index', request()->except(['type', 'page'])) }}" class="{{ !request('type') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(\App\Models\RateItem::TYPES as $k => $label)
            <a href="{{ route('admin.rates.index', ['type' => $k] + request()->except(['type', 'page'])) }}" class="{{ request('type') === $k ? 'is-on' : '' }}"><i class="fa-solid {{ $typeIcon[$k] }}"></i> {{ $label }} <b>{{ $counts[$k] ?? 0 }}</b></a>
        @endforeach
    </nav>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                @if(request('type'))<input type="hidden" name="type" value="{{ request('type') }}">@endif
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Code or name">
                <select name="cost_code" class="form-select form-select-sm"><option value="">All cost codes</option>@foreach($costCodes as $c)<option value="{{ $c->id }}" @selected(request('cost_code') == $c->id)>{{ $c->label() }}</option>@endforeach</select>
                <button class="ins-btn"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="rates-table">
                <thead><tr><th>Code</th><th>Item</th><th>Type</th><th>Cost code</th><th class="text-end">Current</th><th class="text-end">12-mo avg</th><th class="text-end">Trend</th><th style="width:110px" class="no-print"></th></tr></thead>
                <tbody>
                @forelse($items as $r)
                    @php
                        $a = $avg[$r->id] ?? null; $f = (float) ($first[$r->id] ?? 0);
                        $trend = $f > 0 ? round(((float) $r->current_rate - $f) / $f * 100, 1) : null;
                    @endphp
                    <tr class="{{ $r->status === 'inactive' ? 'opacity-50' : '' }}">
                        <td><span class="os-code">{{ $r->code }}</span></td>
                        <td><a href="{{ route('admin.rates.show', $r) }}" class="fw-semibold">{{ $r->name }}</a>
                            @if($r->specification)<div class="os-muted">{{ \Illuminate\Support\Str::limit($r->specification, 70) }}</div>@endif</td>
                        <td><i class="fa-solid {{ $typeIcon[$r->type] }} me-1" style="color:var(--ins-brand)"></i>{{ \App\Models\RateItem::TYPES[$r->type] }}</td>
                        <td class="os-muted">{{ $r->costCode?->label() ?? '—' }}</td>
                        <td class="text-end fw-semibold text-nowrap">{{ inr($r->current_rate) }}<span class="os-muted">/{{ $r->uom }}</span>
                            @if((float) $r->wastage_pct)<div class="os-muted">+{{ (float) $r->wastage_pct }}% wastage</div>@endif</td>
                        <td class="text-end">{{ $a ? inr($a->a) : '—' }}</td>
                        <td class="text-end text-nowrap">@if($trend !== null)<span class="{{ $trend > 0 ? 'ins-neg' : ($trend < 0 ? 'ins-pos' : 'os-muted') }}">{{ $trend > 0 ? '▲' : ($trend < 0 ? '▼' : '') }} {{ abs($trend) }}%</span>@else — @endif</td>
                        <td class="no-print">@if(($spark[$r->id] ?? collect())->count() > 1)<div style="height:28px;width:100px"><canvas id="sp-{{ $r->id }}"></canvas></div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="ins-empty">No rates yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $items->links() }}</div>
    <p class="ins-foot-note"><i class="fa-solid fa-circle-info"></i> Trend compares today's rate with the earliest rate recorded in the last 12 months. Red means it got more expensive.</p>
</x-ins.page>

@if($canCreate)
<div class="modal fade" id="rateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('admin.rates.store') }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Add rate</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">@include('admin.rates._fields', ['rate' => null])</div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Add to library</button></div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
@foreach($spark as $id => $data)
    @if($data->count() > 1) Insights.spark('sp-{{ $id }}', @json($data)); @endif
@endforeach
</script>
@endpush
