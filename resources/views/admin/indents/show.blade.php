@extends('layouts.admin')
@section('title', $indent->indent_no)

@section('content')
@php
    $u = auth()->user();
    $tone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'info', 'rejected' => 'neg', 'partially_ordered' => 'brand', 'ordered' => 'pos', 'closed' => 'muted', 'cancelled' => 'muted'];
    $open = in_array($indent->status, ['approved', 'partially_ordered'], true);
@endphp
<x-ins.page :title="$indent->indent_no . ($indent->project ? ' · ' . $indent->project->name : '')" eyebrow="Material indents" :printable="true"
            :subtitle="'Raised by ' . ($indent->requester?->name ?? '—') . ' · ' . $indent->created_at->format('d M Y') . ' · deliver to ' . ($indent->warehouse?->name ?? '—') . ' by ' . ($indent->required_by?->format('d M Y') ?? '—')">
    <x-slot:actions>
        <a href="{{ route('admin.indents.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Indents</a>
        @if($indent->isEditable() && $u->hasPermission('indents.edit'))<a href="{{ route('admin.indents.edit', $indent) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
        @if($open && $u->hasPermission('inventory.create'))<a href="{{ route('admin.stock.create', ['type' => 'issue', 'indent' => $indent->id]) }}" class="ins-btn"><i class="fa-solid fa-dolly"></i> Issue from stock</a>@endif
        @if($open && $u->hasPermission('purchase.create'))<a href="{{ route('admin.rfqs.create', ['indent' => $indent->id]) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-scale-balanced"></i> Get quotes (RFQ)</a>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Estimated value" :value="inr_short($indent->estimated_value)" icon="fa-indian-rupee-sign" tone="hero"><span>{{ $indent->items->count() }} lines</span></x-ins.kpi>
        <x-ins.kpi label="Status" :value="\App\Models\MaterialIndent::STATUSES[$indent->status]" icon="fa-flag" :tone="$tone[$indent->status] === 'neg' ? 'neg' : 'info'"><span>{{ ucfirst($indent->priority) }} priority</span></x-ins.kpi>
        <x-ins.kpi label="Budget check" :value="$indent->has_over_budget ? 'Over budget' : ($indent->project_id ? 'Within plan' : 'No project')" icon="fa-scale-balanced" :tone="$indent->has_over_budget ? 'neg' : 'pos'">
            <span>{{ $indent->items->where('over_budget', true)->count() }} of {{ $indent->items->count() }} lines flagged</span>
        </x-ins.kpi>
        <x-ins.kpi label="Ordered" :value="$indent->items->sum('quantity') > 0 ? round($indent->items->sum('ordered_qty') / $indent->items->sum('quantity') * 100) . '%' : '—'" icon="fa-cart-shopping">
            <span>{{ $indent->purchaseOrders->count() }} PO(s)</span>
        </x-ins.kpi>
    </div>

    @include('partials.approval-box', [
        'approval' => $approval, 'canDecide' => $canDecide,
        'submitRoute' => $indent->isEditable() && $u->hasPermission('indents.edit') ? route('admin.indents.submit', $indent) : null,
        'submitLabel' => $indent->status === 'rejected' ? 'Send for approval again' : 'Send for approval',
    ])

    @if($indent->has_over_budget)
        <div class="ins-note mb-3" style="border-left:4px solid var(--ins-neg)"><i class="fa-solid fa-triangle-exclamation"></i> <b>Over budget:</b>
            {{ $indent->over_budget_reason ?: 'No reason given yet - required before approval.' }}</div>
    @endif

    <x-ins.panel title="Items vs budget" :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Item</th><th class="text-end">Requested</th><th class="text-end">Budget qty</th><th class="text-end">Earlier indents</th><th class="text-end">Budget left</th>
                    <th class="text-end">In stock</th><th class="text-end">Est. rate</th><th class="text-end">Ordered</th><th></th></tr></thead>
                <tbody>
                @foreach($indent->items as $l)
                    @php $left = $l->budgetBalance(); @endphp
                    <tr>
                        <td><b>{{ $l->description }}</b>@if($l->costCode)<div class="os-muted">{{ $l->costCode->label() }}</div>@endif</td>
                        <td class="text-end fw-semibold">{{ rtrim(rtrim(number_format($l->quantity, 3), '0'), '.') }} {{ $l->uom }}</td>
                        <td class="text-end">{{ $l->budget_qty !== null ? rtrim(rtrim(number_format($l->budget_qty, 3), '0'), '.') : '—' }}</td>
                        <td class="text-end">{{ (float) $l->previously_requested ? rtrim(rtrim(number_format($l->previously_requested, 3), '0'), '.') : '—' }}</td>
                        <td class="text-end {{ $left !== null && $left < (float) $l->quantity ? 'ins-neg' : '' }}">{{ $left !== null ? rtrim(rtrim(number_format($left, 3), '0'), '.') : '—' }}</td>
                        <td class="text-end {{ (float) $l->available_stock >= (float) $l->quantity ? 'ins-pos' : '' }}">{{ rtrim(rtrim(number_format($l->available_stock, 3), '0'), '.') }}</td>
                        <td class="text-end">{{ inr($l->estimated_rate) }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format($l->ordered_qty, 3), '0'), '.') }}</td>
                        <td>@if($l->over_budget)<span class="os-pill is-neg">{{ $l->budget_qty === null ? 'Not in plan' : 'Over budget' }}</span>@elseif($indent->project_id)<span class="os-pill is-pos">OK</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="os-muted px-3 py-2 mb-0">Budget qty = procurement plan quantity plus allowed wastage. “In stock” counts the delivery location and the central warehouse - issue from stock before buying.</p>
    </x-ins.panel>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Quotations & orders">
            @forelse($indent->rfqs as $r)
                <a href="{{ route('admin.rfqs.show', $r) }}" class="d-flex justify-content-between py-2 text-decoration-none" style="border-bottom:1px solid var(--ins-line);color:var(--ins-ink)">
                    <span><b>{{ $r->rfq_no }}</b> · {{ $r->vendors->count() }} vendors</span><span class="os-pill is-info">{{ \App\Models\Rfq::STATUSES[$r->status] }}</span></a>
            @empty
            @endforelse
            @foreach($indent->purchaseOrders as $po)
                <a href="{{ route('admin.purchase-orders.show', $po->id) }}" class="d-flex justify-content-between py-2 text-decoration-none" style="border-bottom:1px solid var(--ins-line);color:var(--ins-ink)">
                    <span><b>{{ $po->po_number }}</b> · {{ $po->vendor?->user?->name }}</span><span>{{ inr($po->total_amount) }} · {{ ucwords(str_replace('_', ' ', $po->status)) }}</span></a>
            @endforeach
            @if($indent->rfqs->isEmpty() && $indent->purchaseOrders->isEmpty())<p class="os-muted mb-0">Nothing yet.</p>@endif
        </x-ins.panel>
        <x-ins.panel title="Details">
            <dl class="os-kv">
                <dt>Project</dt><dd>{{ $indent->project?->name ?? '—' }}</dd>
                <dt>WBS</dt><dd>{{ $indent->wbs ? $indent->wbs->code . ' · ' . $indent->wbs->name : '—' }}</dd>
                <dt>Deliver to</dt><dd>{{ $indent->warehouse?->name }}</dd>
                <dt>Notes</dt><dd>{{ $indent->notes ?: '—' }}</dd>
            </dl>
            @if(in_array($indent->status, ['pending', 'approved', 'partially_ordered', 'draft'], true) && $u->hasPermission('indents.edit'))
                <form method="POST" action="{{ route('admin.indents.status', $indent) }}" class="mt-3 d-flex gap-2 no-print">@csrf
                    @if($indent->status === 'partially_ordered')<button name="status" value="closed" class="ins-btn">Close (no more needed)</button>@endif
                    <button name="status" value="cancelled" class="ins-btn os-btn-danger" onclick="return confirm('Cancel {{ $indent->indent_no }}?')">Cancel indent</button>
                </form>
            @endif
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
