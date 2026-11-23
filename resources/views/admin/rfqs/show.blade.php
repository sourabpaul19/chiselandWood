@extends('layouts.admin')
@section('title', $rfq->rfq_no . ' · ' . $rfq->title)

@section('content')
@php
    $u = auth()->user();
    $open = !in_array($rfq->status, ['awarded', 'cancelled'], true);
    $quoted = $rfq->vendors->where('status', 'quoted')->sortBy('landed_total');
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3), '0'), '.');
@endphp
<x-ins.page :title="$rfq->title" eyebrow="RFQs" :printable="true"
            :subtitle="$rfq->rfq_no . ($rfq->project ? ' · ' . $rfq->project->name : '') . ' · deliver to ' . ($rfq->warehouse?->name ?? '—') . ' · quotes by ' . ($rfq->quote_due_date?->format('d M Y') ?? '—')">
    <x-slot:actions>
        <a href="{{ route('admin.rfqs.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> RFQs</a>
        @if($rfq->indent)<a href="{{ route('admin.indents.show', $rfq->indent) }}" class="ins-btn">{{ $rfq->indent->indent_no }}</a>@endif
        @if($rfq->status === 'draft' && $u->hasPermission('purchase.edit'))
            <form method="POST" action="{{ route('admin.rfqs.sent', $rfq) }}" class="m-0">@csrf<button class="ins-btn"><i class="fa-solid fa-paper-plane"></i> Mark sent</button></form>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($rfq->status === 'awarded')
        <div class="os-approval is-approved mb-3"><div class="os-approval-head"><div>
            <div class="os-approval-kicker"><i class="fa-solid fa-trophy"></i> Awarded</div>
            <div class="os-approval-state">{{ $rfq->awardedVendor?->displayName() }}</div>
            @if($rfq->award_reason)<div class="os-step-comment">“{{ $rfq->award_reason }}”</div>@endif
        </div>
        <div>@foreach($rfq->purchaseOrders as $po)<a href="{{ route('admin.purchase-orders.show', $po->id) }}" class="ins-btn ins-btn-primary">{{ $po->po_number }} · {{ inr($po->total_amount) }}</a>@endforeach</div></div></div>
    @endif

    {{-- ===================== Comparison ===================== --}}
    <x-ins.panel title="Comparison" id="compare" :sub="$quoted->count() . ' of ' . $rfq->vendors->count() . ' suppliers quoted' . ($l1 ? ' · L1 ' . $l1->vendor->displayName() . ' at ' . inr($l1->landed_total) : '')" :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead>
                <tr><th>Item</th><th class="text-end">Qty</th>
                    @foreach($quoted as $v)<th class="text-end" style="min-width:150px">{{ $v->vendor->displayName() }}@if($l1 && $l1->id === $v->id) <span class="os-pill is-pos">L1</span>@endif</th>@endforeach
                </tr>
                </thead>
                <tbody>
                @foreach($rfq->items as $it)
                    <tr>
                        <td><b>{{ $it->description }}</b></td>
                        <td class="text-end">{{ $fmt($it->quantity) }} {{ $it->uom }}</td>
                        @foreach($quoted as $v)
                            @php $q = $v->quotes->firstWhere('rfq_item_id', $it->id); @endphp
                            <td class="text-end {{ $q && $best[$it->id] !== null && (float) $q->rate <= $best[$it->id] ? 'ins-pos fw-semibold' : '' }}">
                                @if($q){{ inr($q->rate) }}<div class="os-muted">+{{ (float) $q->gst_rate }}% · {{ inr($q->rate * $it->quantity) }}</div>@else <span class="os-muted">not quoted</span>@endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
                @if($quoted->isNotEmpty())
                    <tfoot>
                    @foreach(['subtotal' => 'Material', 'gst_amount' => 'GST', 'freight' => 'Freight'] as $k => $label)
                        <tr><td colspan="2" class="text-end os-muted">{{ $label }}</td>@foreach($quoted as $v)<td class="text-end">{{ inr($v->{$k}) }}</td>@endforeach</tr>
                    @endforeach
                    <tr class="fw-semibold"><td colspan="2" class="text-end">Landed total</td>@foreach($quoted as $v)<td class="text-end {{ $l1 && $l1->id === $v->id ? 'ins-pos' : '' }}">{{ inr($v->landed_total) }}
                        @if($l1 && $l1->id !== $v->id)<div class="os-muted">+{{ inr($v->landed_total - $l1->landed_total) }} vs L1</div>@endif</td>@endforeach</tr>
                    <tr><td colspan="2" class="text-end os-muted">Delivery</td>@foreach($quoted as $v)<td class="text-end">{{ $v->delivery_days !== null ? $v->delivery_days . ' days' : '—' }}</td>@endforeach</tr>
                    <tr><td colspan="2" class="text-end os-muted">Credit</td>@foreach($quoted as $v)<td class="text-end">{{ $v->credit_days !== null ? $v->credit_days . ' days' : '—' }}</td>@endforeach</tr>
                    <tr><td colspan="2" class="text-end os-muted">Warranty</td>@foreach($quoted as $v)<td class="text-end">{{ $v->warranty ?: '—' }}</td>@endforeach</tr>
                    <tr><td colspan="2" class="text-end os-muted">Valid until</td>@foreach($quoted as $v)<td class="text-end {{ $v->valid_until?->isPast() ? 'ins-neg' : '' }}">{{ $v->valid_until?->format('d M Y') ?? '—' }}</td>@endforeach</tr>
                    <tr><td colspan="2" class="text-end os-muted">Supplier grade / rating</td>@foreach($quoted as $v)<td class="text-end">{{ $v->vendor->grade ?? '—' }}{{ $v->vendor->overallRating() ? ' · ' . $v->vendor->overallRating() . '★' : '' }}</td>@endforeach</tr>
                    </tfoot>
                @endif
            </table>
        </div>
        @if($open && $quoted->isNotEmpty() && $u->hasPermission('purchase.edit'))
            <form method="POST" action="{{ route('admin.rfqs.award', $rfq) }}" class="d-flex gap-2 flex-wrap align-items-end p-3 no-print" style="border-top:1px solid var(--ins-line)">
                @csrf
                <div><label class="form-label small mb-1">Award to</label>
                    <select name="rfq_vendor_id" class="form-select">@foreach($quoted as $v)<option value="{{ $v->id }}">{{ $v->vendor->displayName() }} · {{ inr($v->landed_total) }}{{ $l1 && $l1->id === $v->id ? ' (L1)' : '' }}</option>@endforeach</select></div>
                <div class="flex-grow-1"><label class="form-label small mb-1">Reason (required if not L1)</label><input name="award_reason" class="form-control" maxlength="1000" value="{{ old('award_reason') }}" placeholder="e.g. L2 delivers in 3 days vs 15; better warranty"></div>
                <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-trophy"></i> Award & create PO</button>
            </form>
        @endif
    </x-ins.panel>

    {{-- ===================== Quote entry per supplier ===================== --}}
    <div class="ins-section-title">Supplier quotes</div>
    <div class="ins-grid ins-g-2" style="align-items:start">
        @foreach($rfq->vendors as $v)
            <x-ins.panel :title="$v->vendor->displayName()" :sub="ucfirst($v->status) . ($v->vendor->grade ? ' · grade ' . $v->vendor->grade : '') . ' · ' . $v->vendor->inventory_vendor_state">
                @if($open && $u->hasPermission('purchase.edit'))
                    <form method="POST" action="{{ route('admin.rfqs.quote', $v) }}">
                        @csrf
                        <table class="os-rows">
                            @foreach($rfq->items as $it)
                                @php $q = $v->quotes->firstWhere('rfq_item_id', $it->id); @endphp
                                <tr><td>{{ $it->description }} <span class="os-muted">× {{ $fmt($it->quantity) }}</span></td>
                                    <td style="width:120px"><input type="number" step="0.01" min="0" name="rates[{{ $it->id }}]" value="{{ $q ? (float) $q->rate : '' }}" class="form-control form-control-sm" placeholder="Rate ₹"></td>
                                    <td style="width:86px"><select name="gst[{{ $it->id }}]" class="form-select form-select-sm">@foreach([18, 12, 28, 5, 0] as $g)<option value="{{ $g }}" @selected(($q ? (float) $q->gst_rate : 18) == $g)>{{ $g }}%</option>@endforeach</select></td></tr>
                            @endforeach
                        </table>
                        <div class="row g-2 mt-2">
                            <div class="col-4"><input type="number" step="1" min="0" name="freight" value="{{ (float) $v->freight ?: '' }}" class="form-control form-control-sm" placeholder="Freight ₹"></div>
                            <div class="col-4"><input type="number" min="0" name="delivery_days" value="{{ $v->delivery_days }}" class="form-control form-control-sm" placeholder="Delivery days"></div>
                            <div class="col-4"><input type="number" min="0" name="credit_days" value="{{ $v->credit_days }}" class="form-control form-control-sm" placeholder="Credit days"></div>
                            <div class="col-6"><input name="warranty" value="{{ $v->warranty }}" class="form-control form-control-sm" placeholder="Warranty"></div>
                            <div class="col-6"><input type="date" name="valid_until" value="{{ $v->valid_until?->format('Y-m-d') }}" class="form-control form-control-sm" title="Quote valid until"></div>
                        </div>
                        <div class="d-flex gap-2 justify-content-end mt-2">
                            <button name="status" value="declined" class="ins-btn os-btn-danger" formnovalidate>Declined</button>
                            <button name="status" value="quoted" class="ins-btn ins-btn-primary">Save quote</button>
                        </div>
                    </form>
                @else
                    <dl class="os-kv mb-0"><dt>Landed</dt><dd>{{ inr($v->landed_total) }}</dd><dt>Delivery</dt><dd>{{ $v->delivery_days ?? '—' }} days</dd><dt>Credit</dt><dd>{{ $v->credit_days ?? '—' }} days</dd></dl>
                @endif
            </x-ins.panel>
        @endforeach
    </div>

    @if($open && $u->hasPermission('purchase.edit'))
        <div class="d-flex justify-content-between mt-3 no-print">
            <form method="POST" action="{{ route('admin.rfqs.add-vendor', $rfq) }}" class="d-flex gap-2">@csrf
                <select name="inventory_vendor_id" class="form-select form-select-sm">@foreach(\App\Models\InventoryVendor::with('user')->whereNotIn('id', $rfq->vendors->pluck('inventory_vendor_id'))->get() as $nv)<option value="{{ $nv->id }}">{{ $nv->displayName() }}</option>@endforeach</select>
                <button class="ins-btn">Invite another supplier</button></form>
            <form method="POST" action="{{ route('admin.rfqs.cancel', $rfq) }}" onsubmit="return confirm('Cancel this RFQ?')">@csrf<button class="ins-btn os-btn-danger">Cancel RFQ</button></form>
        </div>
    @endif

    @if($rfq->terms)<div class="ins-note mt-3" style="white-space:pre-line"><b>Terms sent to suppliers:</b> {{ $rfq->terms }}</div>@endif
</x-ins.page>
@endsection
