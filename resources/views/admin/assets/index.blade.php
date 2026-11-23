@extends('layouts.admin')
@section('title', 'Assets')

@section('content')
@php
    $u = auth()->user();
    $cats = config('assets.categories');
    $prev = session('preview');
    [$fyStart] = \App\Services\FinancialStatements::fy();
    $lastRun = $runs->first();
    $nextFrom = $lastRun ? $lastRun->period_to->copy()->addDay() : $fyStart;
@endphp
<x-ins.page title="Asset register" eyebrow="Operations" :printable="true" export="asset-table"
            subtitle="Machinery, tools, vehicles, computers, site equipment, furniture and factory equipment - where each is, who has it, its book value and upkeep.">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 m-0">
            <select name="category" class="form-select" onchange="this.form.submit()"><option value="">All categories</option>@foreach($cats as $k => $c)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $c['label'] }}</option>@endforeach</select>
            <select name="status" class="form-select" onchange="this.form.submit()"><option value="live">In service</option>@foreach(\App\Models\Asset::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach<option value="all" @selected(request('status') === 'all')>All</option></select>
        </form>
        @if($u->hasPermission('assets.create'))<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#assetModal"><i class="fa-solid fa-plus"></i> Asset</button>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Assets in service" :value="$live->count()" icon="fa-toolbox" tone="hero"><span>{{ $live->where('status', 'at_site')->count() }} at sites · {{ $live->where('status', 'under_repair')->count() }} under repair</span></x-ins.kpi>
        <x-ins.kpi label="Original cost" :value="inr_short($live->sum('cost'))" icon="fa-tags" tone="info" />
        <x-ins.kpi label="Book value" :value="inr_short($live->sum(fn ($a) => $a->bookValue()))" icon="fa-scale-balanced" tone="pos"><span>depreciation this year {{ inr_short($runs->where('period_from', '>=', $fyStart)->sum('amount')) }}</span></x-ins.kpi>
        <x-ins.kpi label="Maintenance due" :value="$due->count()" icon="fa-wrench" :tone="$due->count() ? 'warn' : 'pos'"><span>within 7 days or overdue</span></x-ins.kpi>
    </div>

    @if($due->isNotEmpty())
        <x-ins.panel title="Maintenance due" :flush="true"><table class="ins-table"><tbody>
            @foreach($due as $a)<tr><td><a href="{{ route('admin.assets.show', $a) }}" class="fw-semibold">{{ $a->asset_code }}</a> {{ $a->name }}</td><td>{{ $a->location() }}</td>
                <td class="{{ $a->next_maintenance_on->isPast() ? 'ins-neg fw-semibold' : 'ins-warn' }}">{{ $a->next_maintenance_on->isPast() ? 'overdue since ' : 'due ' }}{{ $a->next_maintenance_on->format('d M') }}</td></tr>@endforeach
        </tbody></table></x-ins.panel>
    @endif

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="asset-table">
                <thead><tr><th>Asset</th><th>Category</th><th>Where · with</th><th>Bought</th><th class="text-end">Cost</th><th class="text-end">Book value</th><th>Warranty</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($assets as $a)
                    <tr>
                        <td><a href="{{ route('admin.assets.show', $a) }}" class="fw-semibold">{{ $a->asset_code }}</a> {{ $a->name }}<div class="os-muted">{{ $a->make_model }}{{ $a->serial_no ? ' · SN ' . $a->serial_no : '' }}</div></td>
                        <td>{{ $cats[$a->category]['label'] ?? $a->category }}<div class="os-muted">{{ (float) $a->depreciation_rate }}% WDV</div></td>
                        <td>{{ $a->location() }}<div class="os-muted">{{ $a->custodian?->name() ?? '—' }}</div></td>
                        <td class="text-nowrap">{{ $a->purchase_date->format('d M Y') }}</td>
                        <td class="text-end">{{ inr($a->cost) }}</td>
                        <td class="text-end fw-semibold">{{ $a->status === 'disposed' ? '—' : inr($a->bookValue()) }}</td>
                        <td>@if($a->warranty_until)<span class="os-pill is-{{ $a->inWarranty() ? 'pos' : 'muted' }}">{{ $a->inWarranty() ? 'till ' : 'ended ' }}{{ $a->warranty_until->format('M Y') }}</span>@else — @endif</td>
                        <td><span class="os-pill is-{{ \App\Models\Asset::TONES[$a->status] }}">{{ \App\Models\Asset::STATUSES[$a->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="ins-empty">No assets here.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Depreciation runs" sub="Written-down value, pro rata by days; posted Dr depreciation / Cr accumulated depreciation" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($runs as $r)<tr><td>{{ $r->period_from->format('d M Y') }} - {{ $r->period_to->format('d M Y') }}</td><td class="os-muted">{{ count($r->lines ?? []) }} assets</td><td class="text-end fw-semibold">{{ inr($r->amount) }}</td></tr>
            @empty<tr><td><div class="ins-empty">None yet.</div></td></tr>@endforelse
            </tbody></table>
            @if($prev)
                <div class="p-3" style="border-top:1px solid var(--ins-line)">
                    <b>Preview {{ \Carbon\Carbon::parse($prev['from'])->format('d M') }} - {{ \Carbon\Carbon::parse($prev['to'])->format('d M Y') }}: {{ inr($prev['total']) }}</b>
                    <table class="table table-sm mt-2 mb-2" style="font-size:12.5px">@foreach($prev['lines'] as $l)<tr><td>{{ $l['asset'] }}</td><td class="text-end">{{ inr($l['opening']) }} × {{ $l['rate'] }}% × {{ $l['days'] }}/365</td><td class="text-end">{{ inr($l['amount']) }}</td></tr>@endforeach</table>
                    @if($u->hasPermission('assets.approve'))
                        <form method="POST" action="{{ route('admin.assets.depreciation') }}" class="m-0">@csrf<input type="hidden" name="period_from" value="{{ $prev['from'] }}"><input type="hidden" name="period_to" value="{{ $prev['to'] }}"><input type="hidden" name="post" value="1">
                            <button class="ins-btn ins-btn-primary">Post {{ inr($prev['total']) }}</button></form>
                    @endif
                </div>
            @endif
        </x-ins.panel>
        @if($u->hasPermission('assets.approve'))
            <x-ins.panel title="Run depreciation">
                <form method="POST" action="{{ route('admin.assets.depreciation') }}" class="d-grid gap-2">@csrf
                    <div class="d-flex gap-2"><input type="date" name="period_from" class="form-control" value="{{ $nextFrom->toDateString() }}"><input type="date" name="period_to" class="form-control" value="{{ min(today(), $nextFrom->copy()->addMonths(6)->subDay())->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                    <button class="ins-btn">Preview</button>
                </form>
            </x-ins.panel>
        @endif
    </div>
</x-ins.page>

@if($u->hasPermission('assets.create'))
<div class="modal fade" id="assetModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('admin.assets.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">Add an asset</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <div class="col-md-8"><label class="form-label">Name *</label><input name="name" class="form-control" required placeholder="e.g. Panel saw, Festool track saw, Tata Ace"></div>
            <div class="col-md-4"><label class="form-label">Category *</label><select name="category" class="form-select">@foreach($cats as $k => $c)<option value="{{ $k }}">{{ $c['label'] }} ({{ $c['rate'] }}%)</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Make / model</label><input name="make_model" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Serial / reg. no.</label><input name="serial_no" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Bought on *</label><input type="date" name="purchase_date" class="form-control" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}"></div>
            <div class="col-md-4"><label class="form-label">Cost (excl. GST) *</label><input type="number" step="0.01" min="1" name="cost" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Warranty until</label><input type="date" name="warranty_until" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Supplier</label><input name="supplier" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Invoice ref</label><input name="invoice_ref" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Kept at</label><select name="warehouse_id" class="form-select"><option value="">—</option>@foreach($form['warehouses'] as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">or at site</label><select name="project_id" class="form-select"><option value="">—</option>@foreach($form['projects'] as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Custodian</label><select name="custodian_staff_id" class="form-select"><option value="">—</option>@foreach($form['staff'] as $s)<option value="{{ $s->id }}">{{ $s->name() }}</option>@endforeach</select></div>
            <div class="col-12 d-flex gap-2 align-items-center"><label class="form-check mb-0"><input type="checkbox" name="capitalise_now" value="1" class="form-check-input" checked> Post the purchase to the books, paid from</label>
                <select name="bank_account_id" class="form-select form-select-sm" style="max-width:240px">@foreach($form['banks'] as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Add</button></div>
    </form></div></div>
@endif
@endsection
