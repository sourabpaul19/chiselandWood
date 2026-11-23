@extends('layouts.admin')
@section('title', $o->order_no)

@section('content')
@php
    $u = auth()->user();
    $c = $o->bom->costing();
    $steps = ['planned' => 0, 'in_progress' => 1, 'qc' => 2, 'completed' => 3, 'dispatched' => 4];
    $at = $steps[$o->status] ?? -1;
    $short = $req->filter(fn ($r) => $r->short_at_factory > 0);
@endphp
<x-ins.page :title="$o->order_no . ' · ' . (float) $o->quantity . ' × ' . $o->product?->name" eyebrow="Factory work order" :printable="true"
            :subtitle="$o->bom->bom_no . ' v' . $o->bom->version . ' · ' . ($o->project?->name ?? 'for stock') . ' · ' . $o->planned_start->format('d M') . ' - ' . $o->planned_end->format('d M Y') . ($o->isLate() ? ' · LATE' : '')">
    <x-slot:actions>
        <span class="os-pill is-{{ \App\Models\ProductionOrder::TONES[$o->status] }}">{{ \App\Models\ProductionOrder::STATUSES[$o->status] }}</span>
        @if($o->status === 'planned' && $u->hasPermission('manufacturing.edit'))
            <form method="POST" action="{{ route('admin.production.cancel', $o) }}" class="m-0" onsubmit="return confirm('Cancel {{ $o->order_no }}?')">@csrf<button class="ins-btn">Cancel</button></form>
        @endif
        <a href="{{ route('admin.production.index') }}" class="ins-btn">Production</a>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <x-ins.panel>
        <div class="d-flex gap-2 flex-wrap">
            @foreach(['Materials issued', 'Job cards', 'QC', 'Finished goods', 'Dispatched'] as $i => $s)
                <span class="os-pill is-{{ $i < $at || ($i === 4 && $at === 4) ? 'pos' : ($i === $at ? 'warn' : 'muted') }}">{{ $i + 1 }}. {{ $s }}</span>
            @endforeach
        </div>
        @if($o->notes)<div class="os-muted mt-2">{{ $o->notes }}</div>@endif
    </x-ins.panel>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:12px">
            @if($o->status === 'planned')
                <x-ins.panel title="Materials for this order" sub="Issued FIFO from {{ $o->warehouse?->name }}" :flush="true">
                    <table class="ins-table"><thead><tr><th>Material</th><th class="text-end">Needed</th><th class="text-end">In factory</th><th></th></tr></thead><tbody>
                    @foreach($req as $r)<tr><td>{{ $r->item->name }}</td><td class="text-end">{{ $r->required }}</td><td class="text-end">{{ $r->factory }}</td>
                        <td>@if($r->short_at_factory > 0)<span class="os-pill is-neg">short {{ $r->short_at_factory }}</span>@else<span class="os-pill is-pos">OK</span>@endif</td></tr>@endforeach
                    </tbody></table>
                    @if($u->hasPermission('manufacturing.edit'))
                        <div class="p-2">@if($short->isEmpty())<form method="POST" action="{{ route('admin.production.issue', $o) }}" class="m-0">@csrf<button class="ins-btn ins-btn-primary"><i class="fa-solid fa-dolly"></i> Issue materials & start</button></form>
                            @else<span class="os-muted">Get the short items to the factory first (transfer from the central store or raise an indent on the Production page).</span>@endif</div>
                    @endif
                </x-ins.panel>
            @endif
            <x-ins.panel title="Job cards" :flush="true">
                <table class="ins-table"><thead><tr><th>#</th><th>Operation</th><th>Worker</th><th class="text-end">Hours plan / actual</th><th class="text-end">Cost</th><th>Status</th></tr></thead><tbody>
                @foreach($o->jobCards as $j)
                    <tr><td class="os-muted">{{ $j->sequence }}</td><td>{{ $j->operation }}<div class="os-muted">{{ $j->workstation }}</div></td><td>{{ $j->staff?->name() ?? $j->worker_name ?? '—' }}</td>
                        <td class="text-end">{{ (float) $j->planned_hours }} / {{ $j->actual_hours !== null ? (float) $j->actual_hours : '—' }}</td><td class="text-end">{{ $j->cost() ? inr($j->cost()) : '—' }}</td>
                        <td>@if($o->status === 'in_progress' && $u->hasPermission('manufacturing.edit') && $j->status !== 'done')
                            <form method="POST" action="{{ route('admin.production.job', $j) }}" class="d-flex gap-1">@csrf
                                <input name="worker_name" class="form-control form-control-sm" style="width:100px" placeholder="Worker" value="{{ $j->worker_name }}">
                                @if($j->status === 'pending')<button name="status" value="in_progress" class="ins-btn">Start</button>
                                @else<input type="number" step="0.25" min="0.1" name="actual_hours" class="form-control form-control-sm" style="width:70px" placeholder="Hrs" value="{{ (float) $j->planned_hours }}"><button name="status" value="done" class="ins-btn ins-btn-primary">Done</button>@endif
                            </form>
                            @else<span class="os-pill is-{{ ['pending' => 'muted', 'in_progress' => 'info', 'done' => 'pos'][$j->status] }}">{{ str_replace('_', ' ', $j->status) }}</span>@endif</td></tr>
                @endforeach
                </tbody></table>
            </x-ins.panel>
            @if($ledger->isNotEmpty())
                <x-ins.panel title="Stock movements" :flush="true"><table class="ins-table" style="font-size:12.5px"><tbody>
                    @foreach($ledger as $l)<tr><td>{{ \App\Models\StockLedger::TYPES[$l->type] ?? $l->type }}</td><td>{{ $l->item?->name }}</td><td class="text-end">{{ (float) $l->qty_in ? '+' . (float) $l->qty_in : '−' . (float) $l->qty_out }}</td><td class="text-end">{{ inr($l->value) }}</td></tr>@endforeach
                </tbody></table></x-ins.panel>
            @endif
        </div>
        <div style="display:grid;gap:12px">
            <x-ins.panel title="Cost">
                <table class="table table-sm mb-0">
                    <tr class="os-muted"><td></td><td class="text-end">Plan</td><td class="text-end">Actual</td></tr>
                    <tr><td>Material</td><td class="text-end os-muted">{{ inr($c['material'] * $o->quantity) }}</td><td class="text-end">{{ (float) $o->material_cost ? inr($o->material_cost) : '—' }}</td></tr>
                    <tr><td>Labour</td><td class="text-end os-muted">{{ inr($c['labour'] * $o->quantity) }}</td><td class="text-end">{{ (float) $o->labour_cost ? inr($o->labour_cost) : '—' }}</td></tr>
                    <tr><td>Overhead</td><td class="text-end os-muted">{{ inr($c['overhead'] * $o->quantity) }}</td><td class="text-end">{{ (float) $o->overhead_cost ? inr($o->overhead_cost) : '—' }}</td></tr>
                    <tr class="fw-bold"><td>Per good unit</td><td class="text-end os-muted">{{ inr($c['cost']) }}</td><td class="text-end">{{ (float) $o->unit_cost ? inr($o->unit_cost) : '—' }}</td></tr>
                </table>
            </x-ins.panel>
            @if($o->status === 'qc' && $u->hasPermission('manufacturing.approve'))
                <x-ins.panel title="Quality check">
                    <form method="POST" action="{{ route('admin.production.qc', $o) }}" class="d-grid gap-2">@csrf
                        <div class="d-flex gap-2"><div><label class="form-label mb-0 os-muted" style="font-size:12px">Passed</label><input type="number" step="1" min="0" name="qc_passed" class="form-control" value="{{ (float) $o->quantity }}"></div>
                            <div><label class="form-label mb-0 os-muted" style="font-size:12px">Rejected</label><input type="number" step="1" min="0" name="qc_rejected" class="form-control" value="0"></div></div>
                        <textarea name="qc_notes" rows="2" class="form-control" placeholder="Checks done: alignment, edge banding, hardware, finish"></textarea>
                        <button class="ins-btn ins-btn-primary">Pass to finished goods</button></form>
                </x-ins.panel>
            @elseif($o->qc_by)
                <x-ins.panel title="Quality check"><div>{{ (float) $o->qc_passed }} passed · {{ (float) $o->qc_rejected }} rejected · by {{ $o->qcUser?->name }}</div>@if($o->qc_notes)<div class="os-muted">{{ $o->qc_notes }}</div>@endif</x-ins.panel>
            @endif
            @if($o->status === 'completed' && $u->hasPermission('manufacturing.edit'))
                <x-ins.panel title="Dispatch">
                    <form method="POST" action="{{ route('admin.production.dispatch', $o) }}" class="d-grid gap-2">@csrf
                        <select name="dispatch_warehouse_id" class="form-select">@foreach($destinations as $w)<option value="{{ $w->id }}" @selected($o->project_id && $w->project_id === $o->project_id)>{{ $w->name }}</option>@endforeach</select>
                        <input type="date" name="dispatched_on" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                        <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-truck"></i> Dispatch {{ (float) $o->qc_passed }}</button></form>
                </x-ins.panel>
            @elseif($o->status === 'dispatched')
                <x-ins.panel title="Dispatched">{{ $o->dispatched_on?->format('d M Y') }} to {{ $o->dispatchWarehouse?->name }}</x-ins.panel>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection
