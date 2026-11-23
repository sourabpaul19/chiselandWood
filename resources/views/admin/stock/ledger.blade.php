@extends('layouts.admin')
@section('title', 'Stock ledger · ' . $item->name)

@section('content')
@php
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3), '0'), '.');
    $in = ['opening', 'purchase', 'sale_return', 'transfer_in', 'return'];
@endphp
<x-ins.page :title="$item->name" eyebrow="Stock ledger" :printable="true" export="ledger-table"
            :subtitle="$item->sku . ' · ' . $fmt($item->stocks) . ' ' . ($item->unit?->short_name ?? '') . ' in total' . ($item->allowedWastagePct() !== null ? ' · allowed wastage ' . $item->allowedWastagePct() . '%' : '')">
    <x-slot:actions><a href="{{ route('admin.stock.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Stock</a></x-slot:actions>

    <div class="ins-grid ins-g-4">
        @foreach($byWarehouse as $w)
            <x-ins.kpi :label="$w->warehouse->name" :value="$fmt($w->quantity)" icon="fa-warehouse" :tone="$loop->first ? 'hero' : null" :href="route('admin.stock.ledger', [$item, 'warehouse' => $w->warehouse_id])"><span>{{ $item->unit?->short_name }}</span></x-ins.kpi>
        @endforeach
    </div>

    <div class="ins-grid ins-g-5">
        @foreach(['purchase' => 'Purchased', 'issue' => 'Issued to sites', 'return' => 'Returned', 'sale' => 'Sold', 'wastage' => 'Wasted'] as $k => $label)
            <div class="ins-note"><span class="os-muted">{{ $label }}</span><br><b>{{ $fmt(in_array($k, $in) ? ($totals[$k]->i ?? 0) : ($totals[$k]->o ?? 0)) }}</b></div>
        @endforeach
    </div>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                <select name="warehouse" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All locations</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse') == $w->id)>{{ $w->name }}</option>@endforeach</select>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="ledger-table">
                <thead><tr><th>When</th><th>Location</th><th>Movement</th><th>Reference</th><th>Project</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Balance</th><th class="text-end">Rate</th><th>By</th></tr></thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td class="text-nowrap">{{ $r->posted_at->timezone('Asia/Kolkata')->format('d M Y') }}<div class="os-muted">{{ $r->posted_at->timezone('Asia/Kolkata')->format('h:i A') }}</div></td>
                        <td>{{ $r->warehouse?->code }}</td>
                        <td><span class="os-pill is-{{ $r->qty_in > 0 ? 'pos' : 'warn' }}">{{ \App\Models\StockLedger::TYPES[$r->type] ?? $r->type }}</span></td>
                        <td>@if($r->reference_type === 'material_movement' && $r->reference_id)<a href="{{ route('admin.stock.movement', $r->reference_id) }}">{{ $r->reference_no }}</a>@else{{ $r->reference_no ?: str_replace('_', ' ', (string) $r->reference_type) }}@endif
                            @if($r->note)<div class="os-muted">{{ \Illuminate\Support\Str::limit($r->note, 50) }}</div>@endif</td>
                        <td>{{ $r->project?->name ?? '' }}</td>
                        <td class="text-end ins-pos">{{ (float) $r->qty_in ? $fmt($r->qty_in) : '' }}</td>
                        <td class="text-end ins-neg">{{ (float) $r->qty_out ? $fmt($r->qty_out) : '' }}</td>
                        <td class="text-end fw-semibold">{{ $fmt($r->balance) }}</td>
                        <td class="text-end">{{ $r->rate !== null ? inr($r->rate) : '' }}</td>
                        <td class="os-muted">{{ $r->user?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10"><div class="ins-empty">No movements.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $rows->links() }}</div>
</x-ins.page>
@endsection
