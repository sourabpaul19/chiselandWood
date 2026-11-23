@extends('layouts.admin')
@section('title', $rate->code . ' · ' . $rate->name)

@section('content')
@php
    $canEdit = auth()->user()->hasPermission('rates.edit');
    $hist = $rate->history->sortBy(fn ($h) => $h->effective_from->format('Ymd') . str_pad($h->id, 8, '0', STR_PAD_LEFT))->values();
@endphp
<x-ins.page :title="$rate->name" eyebrow="Rate library" :printable="true"
            :subtitle="$rate->code . ' · ' . \App\Models\RateItem::TYPES[$rate->type] . ' · per ' . $rate->uom . ($rate->costCode ? ' · ' . $rate->costCode->label() : '')">
    <x-slot:actions>
        <a href="{{ route('admin.rates.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Library</a>
        @if($canEdit)<button class="ins-btn" data-bs-toggle="modal" data-bs-target="#editRate"><i class="fa-solid fa-pen"></i> Edit details</button>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Current rate" :value="inr($rate->current_rate)" icon="fa-tag" tone="hero">
            <span>per {{ $rate->uom }}{{ (float) $rate->wastage_pct ? ' · +' . (float) $rate->wastage_pct . '% wastage' : '' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Last purchase" :value="$lastPurchase ? inr($lastPurchase['rate']) : '—'" icon="fa-cart-shopping" tone="info">
            <span>{{ $lastPurchase ? \Carbon\Carbon::parse($lastPurchase['date'])->format('d M Y') . ($lastPurchase['vendor'] ? ' · ' . $lastPurchase['vendor'] : '') : ($rate->inventory_item_id ? 'no PO yet' : 'link an inventory item') }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Average (12 months)" :value="$average !== null ? inr($average) : '—'" icon="fa-scale-balanced"><span>{{ $hist->count() }} recorded rates</span></x-ins.kpi>
        <x-ins.kpi label="Trend (12 months)" :value="$trend === null ? '–' : sprintf('%+.1f%%', $trend)" icon="fa-arrow-trend-up" :tone="$trend === null ? null : ($trend > 5 ? 'neg' : ($trend < 0 ? 'pos' : null))">
            <span>{{ $trend > 0 ? 'getting dearer' : ($trend < 0 ? 'getting cheaper' : 'steady') }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:16px;min-width:0">
            <x-ins.panel title="Rate trend">
                <div class="ins-chart" style="height:240px"><canvas id="rate-trend"></canvas></div>
            </x-ins.panel>

            <x-ins.panel title="Rate history" sub="Never overwritten - every change is kept" :flush="true">
                <div class="ins-table-wrap">
                    <table class="ins-table">
                        <thead><tr><th>From</th><th class="text-end">Rate</th><th class="text-end">Change</th><th>Source</th><th>Supplier</th><th>Note</th><th>By</th></tr></thead>
                        <tbody>
                        @foreach($hist->reverse()->values() as $i => $h)
                            @php $prev = $hist->reverse()->values()[$i + 1] ?? null; $chg = $prev && (float) $prev->rate ? ((float) $h->rate - (float) $prev->rate) / (float) $prev->rate * 100 : null; @endphp
                            <tr>
                                <td class="text-nowrap">{{ $h->effective_from->format('d M Y') }}</td>
                                <td class="text-end fw-semibold">{{ inr($h->rate) }}</td>
                                <td class="text-end">@if($chg !== null && abs($chg) >= 0.05)<span class="{{ $chg > 0 ? 'ins-neg' : 'ins-pos' }}">{{ sprintf('%+.1f%%', $chg) }}</span>@else — @endif</td>
                                <td><span class="os-pill is-{{ ['manual' => 'muted', 'quote' => 'info', 'purchase' => 'brand'][$h->source] ?? 'muted' }}">{{ ucfirst($h->source) }}</span></td>
                                <td>{{ $h->vendorLabel() ?? '—' }}</td>
                                <td class="os-muted">{{ $h->note ?: '—' }}</td>
                                <td class="os-muted">{{ $h->user?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ins.panel>
        </div>

        <div style="display:grid;gap:16px;min-width:0">
            @if($canEdit)
                <x-ins.panel title="Record a new rate" sub="Becomes the current rate if it is the latest">
                    <form method="POST" action="{{ route('admin.rates.add-rate', $rate) }}" class="d-grid gap-2">
                        @csrf
                        <div class="input-group"><span class="input-group-text">₹</span><input type="number" min="0" step="0.01" name="rate" class="form-control" required placeholder="{{ (float) $rate->current_rate }}"><span class="input-group-text">/{{ $rate->uom }}</span></div>
                        <div class="d-flex gap-2">
                            <input type="date" name="effective_from" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required>
                            <select name="source" class="form-select"><option value="manual">Manual</option><option value="quote">Supplier quote</option><option value="purchase">Purchase</option></select>
                        </div>
                        <select name="inventory_vendor_id" class="form-select"><option value="">Supplier (from suppliers)…</option>@foreach($vendors as $v)<option value="{{ $v->id }}">{{ $v->user?->name }}</option>@endforeach</select>
                        <input name="vendor_name" class="form-control" placeholder="…or supplier / contractor name" maxlength="255">
                        <input name="note" class="form-control" placeholder="Note, e.g. Diwali price hike" maxlength="255">
                        <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Save rate</button>
                    </form>
                </x-ins.panel>
            @endif

            <x-ins.panel title="Rates by vendor" sub="Latest rate from each vendor">
                @forelse($vendorRates as $h)
                    <div class="d-flex justify-content-between py-2" style="border-bottom:1px solid var(--ins-line)">
                        <span>{{ $h->vendorLabel() }}<div class="os-muted">{{ $h->effective_from->format('d M Y') }} · {{ $h->source }}</div></span>
                        <b class="{{ (float) $h->rate <= (float) $vendorRates->min('rate') ? 'ins-pos' : '' }}">{{ inr($h->rate) }}</b>
                    </div>
                @empty
                    <p class="os-muted mb-0">No vendor-specific rates yet.</p>
                @endforelse
            </x-ins.panel>

            <x-ins.panel title="Details">
                <dl class="os-kv">
                    <dt>Specification</dt><dd>{{ $rate->specification ?: '—' }}</dd>
                    <dt>GST</dt><dd>{{ $rate->gst_rate !== null ? (float) $rate->gst_rate . '%' : '—' }}</dd>
                    <dt>Inventory item</dt><dd>{{ $rate->inventoryItem?->name ?? '—' }}</dd>
                    <dt>Status</dt><dd><span class="os-pill is-{{ $rate->status }}">{{ ucfirst($rate->status) }}</span></dd>
                    <dt>Used in</dt><dd>@forelse($usedIn as $e)<a href="{{ route('admin.estimates.show', $e->id) }}" class="d-block">{{ $e->estimate_no }} · {{ \Illuminate\Support\Str::limit($e->title, 30) }}</a>@empty — @endforelse</dd>
                </dl>
                @if(auth()->user()->hasPermission('rates.delete'))
                    <form method="POST" action="{{ route('admin.rates.destroy', $rate) }}" class="mt-3" onsubmit="return confirm('Remove {{ $rate->code }}?')">@csrf @method('DELETE')
                        <button class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i> Remove</button></form>
                @endif
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>

@if($canEdit)
<div class="modal fade" id="editRate" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('admin.rates.update', $rate) }}" class="modal-content">
            @csrf @method('PUT')
            <div class="modal-header"><h5 class="modal-title">Edit {{ $rate->code }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">@include('admin.rates._fields', ['rate' => $rate])<p class="os-muted mt-3 mb-0">To change the price, use “Record a new rate” so the history is kept.</p></div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
Insights.chart('rate-trend', @json($hist->map(fn ($h) => $h->effective_from->format('d M y'))), [
    {label: 'Rate', data: @json($hist->map(fn ($h) => (float) $h->rate)), type: 'line', fill: true, points: true}
], {type: 'line'});
</script>
@endpush
