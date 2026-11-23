@extends('layouts.admin')
@section('title', 'Inventory valuation')

@section('content')
@php
    $inStock = $data->filter(fn ($r) => $r->qty > 0);
    $retail = $data->sum('retail');
    $retailEx = $data->sum('retail_ex');
    $top = $data->first();
@endphp
<x-ins.page title="Inventory valuation" export="iv-table"
            subtitle="Stock on hand valued at what it cost us (FIFO batches), as of {{ now()->format('d M Y') }}.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Stock value at cost" :value="inr($totalValue)" icon="fa-boxes-stacked" tone="hero">
            <span>{{ $inStock->count() }} of {{ $data->count() }} items in stock</span>
        </x-ins.kpi>
        <x-ins.kpi label="Value at selling price" :value="inr($retail)" icon="fa-tags" tone="info">
            <span>incl. GST, if all sold</span>
        </x-ins.kpi>
        <x-ins.kpi label="Potential margin" :value="$retailEx > 0 ? number_format(($retailEx - $totalValue) / $retailEx * 100, 1) . '%' : '–'" icon="fa-chart-pie" tone="pos">
            <span>{{ inr_short($retailEx - $totalValue) }} if sold at list price (ex-GST)</span>
        </x-ins.kpi>
        <x-ins.kpi label="Largest holding" :value="$top->name ?? '-'" icon="fa-cubes">
            @if($top && $totalValue > 0)<span>{{ number_format($top->value / $totalValue * 100, 0) }}% of stock value</span>@endif
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main-r">
        <x-ins.panel title="By category">
            <div class="ins-chart"><canvas id="ivDonut" role="img" aria-label="Stock value by category"></canvas></div>
            <div class="ins-legend">
                @foreach($byCategory as $cat => $v)
                    <span><i style="background:var(--ins-c{{ $loop->index % 8 + 1 }})"></i>{{ $cat }} · {{ inr_short($v) }}</span>
                @endforeach
            </div>
        </x-ins.panel>

        <x-ins.panel title="Items" sub="Click an item to see every movement" flush>
            <div class="ins-table-wrap">
                <table class="ins-table" id="iv-table" data-export="inventory-valuation">
                    <thead><tr><th>Item</th><th>Category</th><th class="num">On hand</th><th class="num">Avg. cost</th><th class="num">Stock value</th><th style="min-width:130px">Share</th></tr></thead>
                    <tbody>
                        @foreach($data as $r)
                            <tr>
                                <td class="name"><a href="{{ route('admin.reports.inventory.movement', $r->id) }}">{{ $r->name }}</a><small>{{ $r->sku }} · {{ $r->batches }} {{ \Illuminate\Support\Str::plural('batch', $r->batches) }}</small></td>
                                <td class="muted">{{ $categories[$r->id] ?? '–' }}</td>
                                <td class="num {{ $r->qty <= $r->minimum_stock ? 'ins-warn' : '' }}">{{ rtrim(rtrim(number_format($r->qty, 2), '0'), '.') }} <span class="muted">{{ $r->unit }}</span></td>
                                <td class="num">{{ inr($r->avg_cost, 2) }}</td>
                                <td class="num strong">{{ inr($r->value, 2) }}</td>
                                <td><div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill" style="width:{{ $totalValue > 0 ? $r->value / $totalValue * 100 : 0 }}%"></div></div><span class="ins-bar-val">{{ $totalValue > 0 ? number_format($r->value / $totalValue * 100, 1) : 0 }}%</span></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td>Total</td><td></td><td></td><td></td><td class="num">{{ inr($totalValue, 2) }}</td><td></td></tr></tfoot>
                </table>
            </div>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var c = @json($byCategory);
    Insights.donut('ivDonut', Object.keys(c), Object.values(c), { centreLabel: 'At cost' });
})();
</script>
@endpush
