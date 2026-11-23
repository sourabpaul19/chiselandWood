@extends('layouts.admin')
@section('title', 'Profit by product')

@section('content')
@php
    $revenue = $data->sum('revenue');
    $profit = $data->sum('profit');
    $margin = $revenue > 0 ? $profit / $revenue * 100 : 0;
    $top = $data->first();
    $weakest = $data->sortBy('margin')->first();
    $maxProfit = max(1, $data->max('profit'));
@endphp
<x-ins.page title="Profit by product" :period="$period" export="pp-table"
            subtitle="What each product earned after its FIFO purchase cost - excluding GST, net of returns.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Product revenue" :value="inr($revenue)" icon="fa-indian-rupee-sign" tone="hero">
            <span>{{ $data->count() }} products sold</span>
        </x-ins.kpi>
        <x-ins.kpi label="Product profit" :value="inr($profit)" icon="fa-sack-dollar" :tone="$profit >= 0 ? 'pos' : 'neg'">
            <span>{{ number_format($margin, 1) }}% average margin</span>
        </x-ins.kpi>
        <x-ins.kpi label="Top earner" :value="$top->name ?? '-'" icon="fa-trophy" tone="pos">
            @if($top)<span>{{ inr($top->profit) }} profit</span>@endif
        </x-ins.kpi>
        <x-ins.kpi label="Thinnest margin" :value="$weakest->name ?? '-'" icon="fa-magnifying-glass-chart" tone="warn">
            @if($weakest)<span>{{ number_format($weakest->margin, 1) }}% margin</span>@endif
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="Revenue vs profit" sub="Top 10 by profit">
            @if($data->isEmpty())
                <div class="ins-empty"><strong>No product sales</strong>Nothing sold in this period.</div>
            @else
                <div class="ins-chart" style="height:{{ max(220, min(10, $data->count()) * 40) }}px"><canvas id="ppChart" role="img" aria-label="Revenue and profit by product"></canvas></div>
                <div class="ins-legend"><span><i style="background:rgba(157,79,30,.25)"></i>Revenue</span><span><i style="background:var(--ins-c2)"></i>Profit</span></div>
            @endif
        </x-ins.panel>
        <x-ins.panel title="Margin by product" sub="Profit as % of revenue">
            @foreach($data->sortByDesc('margin')->take(8) as $r)
                <div class="ins-progress-row">
                    <div class="lbl"><span>{{ \Illuminate\Support\Str::limit($r->name, 30) }}</span><span>{{ number_format($r->margin, 1) }}%</span></div>
                    <div class="ins-bar-track" style="height:8px"><div class="ins-bar-fill {{ $r->margin >= $margin ? 'is-pos' : 'is-warn' }}" style="width:{{ max(0, min(100, $r->margin)) }}%"></div></div>
                </div>
            @endforeach
        </x-ins.panel>
    </div>

    <x-ins.panel title="All products" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="pp-table" data-export="profit-by-product">
                <thead><tr><th class="rank">#</th><th>Product</th><th class="num">Qty sold</th><th class="num">Revenue</th><th class="num">FIFO cost</th><th class="num">Profit</th><th class="num">Margin</th><th style="min-width:140px">Contribution</th></tr></thead>
                <tbody>
                    @forelse($data as $i => $r)
                        <tr>
                            <td class="rank">{{ $i + 1 }}</td>
                            <td class="name"><a href="{{ route('admin.reports.inventory.movement', $r->id) }}">{{ $r->name }}</a><small>{{ $r->sku }}</small></td>
                            <td class="num">{{ rtrim(rtrim(number_format($r->qty, 2), '0'), '.') }} <span class="muted">{{ $r->unit }}</span></td>
                            <td class="num">{{ inr($r->revenue, 2) }}</td>
                            <td class="num muted">{{ inr($r->cost, 2) }}</td>
                            <td class="num strong {{ $r->profit >= 0 ? 'ins-pos' : 'ins-neg' }}">{{ inr($r->profit, 2) }}</td>
                            <td class="num"><span class="ins-pill {{ $r->margin >= 30 ? 'is-pos' : ($r->margin >= 15 ? 'is-warn' : 'is-neg') }}">{{ number_format($r->margin, 1) }}%</span></td>
                            <td><div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill is-pos" style="width:{{ $profit > 0 ? max(0, $r->profit / $profit * 100) : 0 }}%"></div></div><span class="ins-bar-val">{{ $profit > 0 ? number_format($r->profit / $profit * 100, 0) : 0 }}%</span></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="ins-empty"><strong>No product sales in this period</strong></div></td></tr>
                    @endforelse
                </tbody>
                @if($data->isNotEmpty())
                    <tfoot><tr><td></td><td>Total</td><td></td><td class="num">{{ inr($revenue, 2) }}</td><td class="num">{{ inr($data->sum('cost'), 2) }}</td><td class="num">{{ inr($profit, 2) }}</td><td class="num">{{ number_format($margin, 1) }}%</td><td></td></tr></tfoot>
                @endif
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var d = @json($data->take(10)->values());
    if (!d.length) return;
    Insights.chart('ppChart', d.map(function (r) { return r.name.length > 26 ? r.name.slice(0, 25) + '…' : r.name; }), [
        { label: 'Revenue', data: d.map(function (r) { return r.revenue; }), colors: Insights.alpha(Insights.colors.brand, .25) },
        { label: 'Profit', data: d.map(function (r) { return r.profit; }), color: Insights.colors.teal }
    ], { horizontal: true, barMax: 14 });
})();
</script>
@endpush
