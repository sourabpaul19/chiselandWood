@extends('layouts.admin')
@section('title', 'Revenue trend')

@section('content')
@php
    $change = pct_change($total, $prevTotal);
    $product = array_sum(array_column($months, 'product_revenue'));
    $service = array_sum(array_column($months, 'service_revenue'));
    $avg = count($active) ? $total / count($active) : 0;
@endphp
<x-ins.page title="Revenue trend" :period="$period" export="rev-table"
            subtitle="Monthly revenue excluding GST, split into products and services, against {{ $prev->label() }}.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Total revenue" :value="inr($total)" icon="fa-chart-line" tone="hero" :delta="$change" delta-label="vs previous period" />
        <x-ins.kpi label="Average month" :value="inr($avg)" icon="fa-calendar">
            <span>across {{ count($active) }} {{ \Illuminate\Support\Str::plural('month', count($active)) }} with sales</span>
        </x-ins.kpi>
        <x-ins.kpi label="Best month" :value="$best && $best['revenue'] > 0 ? $best['label'] : '-'" icon="fa-trophy" tone="pos">
            @if($best && $best['revenue'] > 0)<span>{{ inr($best['revenue']) }}</span>@endif
        </x-ins.kpi>
        <x-ins.kpi label="Service share" :value="$total > 0 ? number_format($service / $total * 100, 0) . '%' : '–'" icon="fa-pen-ruler" tone="info">
            <span>{{ inr_short($service) }} services · {{ inr_short($product) }} products</span>
        </x-ins.kpi>
    </div>

    <x-ins.panel title="Revenue by month" sub="Stacked: products + services · dashed: previous period">
        <div class="ins-chart is-lg"><canvas id="revChart" role="img" aria-label="Monthly revenue"></canvas></div>
        <div class="ins-legend">
            <span><i style="background:var(--ins-c1)"></i>Products</span>
            <span><i style="background:var(--ins-c2)"></i>Services</span>
            <span><i style="background:var(--ins-muted)"></i>Previous period</span>
        </div>
    </x-ins.panel>

    <div style="height:16px"></div>

    <x-ins.panel title="Monthly figures" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="rev-table" data-export="revenue-trend">
                <thead><tr><th>Month</th><th class="num">Products</th><th class="num">Services</th><th class="num">Returns</th><th class="num">Net revenue</th><th class="num">Billed incl. GST</th><th class="num">Previous period</th><th>Share of total</th></tr></thead>
                <tbody>
                    @foreach(array_values($months) as $i => $m)
                        <tr>
                            <td class="strong">{{ $m['label'] }}</td>
                            <td class="num">{{ inr($m['product_revenue']) }}</td>
                            <td class="num">{{ inr($m['service_revenue']) }}</td>
                            <td class="num {{ $m['returns'] > 0 ? 'ins-neg' : 'muted' }}">{{ $m['returns'] > 0 ? '−' . inr($m['returns']) : '–' }}</td>
                            <td class="num strong">{{ inr($m['revenue']) }}</td>
                            <td class="num muted">{{ inr($m['sales_incl_gst']) }}</td>
                            <td class="num muted">{{ inr($prevMonths[$i]['revenue'] ?? 0) }}</td>
                            <td>
                                <div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill" style="width:{{ $total > 0 ? max(0, $m['revenue'] / $total * 100) : 0 }}%"></div></div>
                                <span class="ins-bar-val">{{ $total > 0 ? number_format($m['revenue'] / $total * 100, 0) : 0 }}%</span></div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><td>Total</td><td class="num">{{ inr($product) }}</td><td class="num">{{ inr($service) }}</td><td class="num">−{{ inr(array_sum(array_column($months, 'returns'))) }}</td><td class="num">{{ inr($total) }}</td><td class="num">{{ inr(array_sum(array_column($months, 'sales_incl_gst'))) }}</td><td class="num">{{ inr($prevTotal) }}</td><td></td></tr></tfoot>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var m = @json(array_values($months)), p = @json($prevMonths), C = Insights.colors;
    var col = function (k) { return m.map(function (x) { return x[k]; }); };
    Insights.chart('revChart', col('label'), [
        { label: 'Products', data: col('product_revenue'), color: C.brand, stack: 'rev' },
        { label: 'Services', data: col('service_revenue'), color: C.teal, stack: 'rev' },
        { label: 'Previous period', type: 'line', data: p.map(function (x) { return x.revenue; }), color: C.muted, dashed: true }
    ], { stacked: true, barMax: 30 });
})();
</script>
@endpush
