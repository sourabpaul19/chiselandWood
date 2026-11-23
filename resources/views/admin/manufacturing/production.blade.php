@extends('layouts.admin')
@section('title', 'Production')

@section('content')
@php $u = auth()->user(); @endphp
<x-ins.page title="Production" eyebrow="Factory" :printable="true" subtitle="Plan → material requirement → work order → job cards → QC → finished goods → dispatch.">
    <x-slot:actions>
        <a href="{{ route('admin.boms.index') }}" class="ins-btn"><i class="fa-solid fa-list-ul"></i> BOMs</a>
        @if($u->hasPermission('manufacturing.create'))<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#poModal"><i class="fa-solid fa-plus"></i> Work order</button>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Planned" :value="$orders->where('status', 'planned')->count()" icon="fa-calendar" tone="info" />
        <x-ins.kpi label="In production" :value="$orders->whereIn('status', ['in_progress', 'qc'])->count()" icon="fa-industry" tone="hero"><span>{{ $orders->where('status', 'qc')->count() }} awaiting QC</span></x-ins.kpi>
        <x-ins.kpi label="Ready to dispatch" :value="$orders->where('status', 'completed')->count()" icon="fa-truck" tone="pos" />
        <x-ins.kpi label="Late" :value="$orders->filter->isLate()->count()" icon="fa-clock" :tone="$orders->filter->isLate()->count() ? 'neg' : 'pos'" />
    </div>

    <x-ins.panel title="Work orders" :flush="true">
        <table class="ins-table"><thead><tr><th>Order</th><th>Product</th><th class="text-end">Qty</th><th>For</th><th>Planned</th><th class="text-end">Cost so far</th><th>Status</th></tr></thead><tbody>
        @forelse($orders as $o)
            <tr><td><a href="{{ route('admin.production.show', $o) }}" class="fw-semibold">{{ $o->order_no }}</a></td><td>{{ $o->product?->name }}<div class="os-muted">{{ $o->bom?->bom_no }}</div></td>
                <td class="text-end">{{ (float) $o->quantity }}</td><td>{{ $o->project?->name ?? 'stock' }}</td>
                <td class="{{ $o->isLate() ? 'ins-neg fw-semibold' : '' }}">{{ $o->planned_start->format('d M') }} - {{ $o->planned_end->format('d M') }}{{ $o->isLate() ? ' · late' : '' }}</td>
                <td class="text-end">{{ (float) $o->material_cost + (float) $o->labour_cost ? inr((float) $o->material_cost + (float) $o->labour_cost) : '—' }}</td>
                <td><span class="os-pill is-{{ \App\Models\ProductionOrder::TONES[$o->status] }}">{{ \App\Models\ProductionOrder::STATUSES[$o->status] }}</span></td></tr>
        @empty<tr><td colspan="7"><div class="ins-empty">No open work orders.</div></td></tr>@endforelse
        </tbody></table>
    </x-ins.panel>

    <x-ins.panel title="Material requirement" sub="For planned orders, against stock in the factory and the central store, and what is already on indent" :flush="true">
        @if($req->isNotEmpty() && $req->sum('to_buy') > 0 && $u->hasPermission('manufacturing.create'))
            <x-slot:head><form method="POST" action="{{ route('admin.production.indent') }}" class="m-0">@csrf<button class="ins-btn ins-btn-primary"><i class="fa-solid fa-cart-plus"></i> Raise indent for shortfall</button></form></x-slot:head>
        @endif
        <table class="ins-table"><thead><tr><th>Material</th><th class="text-end">Needed</th><th class="text-end">In factory</th><th class="text-end">In central store</th><th class="text-end">On indent</th><th class="text-end">To buy</th><th>For</th></tr></thead><tbody>
        @forelse($req as $r)
            <tr class="{{ $r->to_buy > 0 ? '' : 'os-muted' }}"><td>{{ $r->item->name }}</td><td class="text-end">{{ $r->required }}</td><td class="text-end">{{ $r->factory }}</td><td class="text-end">{{ $r->central }}</td>
                <td class="text-end">{{ $r->on_indent ?: '—' }}</td><td class="text-end fw-semibold {{ $r->to_buy > 0 ? 'ins-neg' : '' }}">{{ $r->to_buy ?: '—' }}</td><td class="os-muted" style="font-size:12px">{{ implode(', ', $r->orders) }}</td></tr>
        @empty<tr><td colspan="7"><div class="ins-empty">No planned orders - nothing needed.</div></td></tr>@endforelse
        </tbody></table>
        @if($req->filter(fn ($r) => $r->short_at_factory > 0 && $r->to_buy == 0)->isNotEmpty())<div class="p-2 os-muted" style="font-size:12px">Some items are in the central store but not at the factory - transfer them before issuing.</div>@endif
    </x-ins.panel>

    @if($done->isNotEmpty())
        <x-ins.panel title="Recently finished" :flush="true"><table class="ins-table"><tbody>
            @foreach($done as $o)<tr><td><a href="{{ route('admin.production.show', $o) }}">{{ $o->order_no }}</a> · {{ $o->product?->name }}</td><td class="text-end">{{ (float) $o->qc_passed }} good{{ (float) $o->qc_rejected ? ' · ' . (float) $o->qc_rejected . ' rejected' : '' }}</td><td class="text-end">{{ inr($o->unit_cost) }} each</td><td><span class="os-pill is-pos">{{ \App\Models\ProductionOrder::STATUSES[$o->status] }}</span></td></tr>@endforeach
        </tbody></table></x-ins.panel>
    @endif
</x-ins.page>

@if($u->hasPermission('manufacturing.create'))
<div class="modal fade" id="poModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog">
    <form method="POST" action="{{ route('admin.production.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">New work order</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body d-grid gap-2">
            <select name="bom_id" class="form-select" required>@foreach($boms as $b)<option value="{{ $b->id }}">{{ $b->bom_no }} · {{ $b->name }}</option>@endforeach</select>
            <div class="d-flex gap-2"><input type="number" min="1" name="quantity" class="form-control" value="1" placeholder="Qty"><select name="project_id" class="form-select"><option value="">For stock</option>@foreach($projects as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
            <div class="d-flex gap-2"><input type="date" name="planned_start" class="form-control" value="{{ today()->toDateString() }}"><input type="date" name="planned_end" class="form-control" value="{{ today()->addDays(7)->toDateString() }}"></div>
            <textarea name="notes" rows="2" class="form-control" placeholder="Notes (finish, colour, site measurements)"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Plan</button></div>
    </form></div></div>
@endif
@endsection
