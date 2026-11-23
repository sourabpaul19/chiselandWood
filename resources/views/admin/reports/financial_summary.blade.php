@extends('layouts.admin')
@section('title', 'Financial summary')

@section('content')
@php $d = fn ($k) => pct_change($fin[$k], $before[$k]); @endphp
<x-ins.page title="Financial summary" :period="$period" export="fs-table"
            subtitle="How much the business earned and kept. Revenue and profit exclude GST; compared with {{ $prev->label() }}.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Net revenue" :value="inr($fin['net_revenue'])" icon="fa-indian-rupee-sign" tone="hero"
                   :delta="$d('net_revenue')" :spark="array_column($months, 'revenue')" />
        <x-ins.kpi label="Gross profit" :value="inr($fin['gross_profit'])" icon="fa-chart-pie" :tone="$fin['gross_profit'] >= 0 ? 'pos' : 'neg'" :delta="$d('gross_profit')">
            <span>{{ number_format($fin['gross_margin'], 1) }}% margin</span>
        </x-ins.kpi>
        <x-ins.kpi label="Net profit" :value="inr($fin['net_profit'])" icon="fa-sack-dollar" :tone="$fin['net_profit'] >= 0 ? 'pos' : 'neg'" :delta="$d('net_profit')">
            <span>{{ number_format($fin['net_margin'], 1) }}% margin</span>
        </x-ins.kpi>
        <x-ins.kpi label="Cash collected" :value="inr($collected)" icon="fa-wallet" tone="info">
            <span>{{ inr_short($receivables) }} still receivable</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="Where the revenue went" sub="From net revenue down to net profit">
            <div class="ins-chart"><canvas id="bridge" role="img" aria-label="Revenue to profit bridge"></canvas></div>
        </x-ins.panel>
        <x-ins.panel title="Revenue mix" sub="Excluding GST">
            <div class="ins-chart is-sm"><canvas id="mix" role="img" aria-label="Revenue mix"></canvas></div>
            <div class="ins-legend">
                <span><i style="background:var(--ins-c1)"></i>Products · {{ inr_short($fin['product_revenue']) }}</span>
                <span><i style="background:var(--ins-c2)"></i>Services · {{ inr_short($fin['service_revenue']) }}</span>
            </div>
        </x-ins.panel>
    </div>

    <x-ins.panel title="Summary statement" :sub="$period->label()" flush>
        <table class="ins-statement" id="fs-table" data-export="financial-summary">
            <tr><td>Product sales <span class="note">{{ $fin['product_invoices'] }} invoices</span></td><td class="pct"></td><td data-value="{{ round($fin['product_revenue'], 2) }}">{{ inr($fin['product_revenue'], 2) }}</td></tr>
            <tr><td>Service income <span class="note">{{ $fin['service_invoices'] }} invoices</span></td><td class="pct"></td><td data-value="{{ round($fin['service_revenue'], 2) }}">{{ inr($fin['service_revenue'], 2) }}</td></tr>
            <tr class="is-indent is-less"><td>Less: sales returns</td><td class="pct"></td><td data-value="{{ -round($fin['returns'], 2) }}">−{{ inr($fin['returns'], 2) }}</td></tr>
            <tr class="is-sub"><td>Net revenue</td><td class="pct">100%</td><td data-value="{{ round($fin['net_revenue'], 2) }}">{{ inr($fin['net_revenue'], 2) }}</td></tr>
            <tr class="is-indent is-less"><td>Less: cost of goods sold (FIFO)</td><td class="pct">{{ $fin['net_revenue'] > 0 ? number_format($fin['cogs'] / $fin['net_revenue'] * 100, 1) . '%' : '' }}</td><td data-value="{{ -round($fin['cogs'], 2) }}">−{{ inr($fin['cogs'], 2) }}</td></tr>
            <tr class="is-sub"><td>Gross profit</td><td class="pct">{{ number_format($fin['gross_margin'], 1) }}%</td><td data-value="{{ round($fin['gross_profit'], 2) }}">{{ inr($fin['gross_profit'], 2) }}</td></tr>
            <tr class="is-indent is-less"><td>Less: operating expenses</td><td class="pct">{{ $fin['net_revenue'] > 0 ? number_format($fin['expenses'] / $fin['net_revenue'] * 100, 1) . '%' : '' }}</td><td data-value="{{ -round($fin['expenses'], 2) }}">−{{ inr($fin['expenses'], 2) }}</td></tr>
            <tr class="is-total {{ $fin['net_profit'] < 0 ? 'is-neg-total' : '' }}"><td>Net profit</td><td class="pct">{{ number_format($fin['net_margin'], 1) }}%</td><td data-value="{{ round($fin['net_profit'], 2) }}">{{ inr($fin['net_profit'], 2) }}</td></tr>
        </table>
        <p class="ins-foot-note" style="padding:0 18px 12px">
            Billed incl. GST: {{ inr($fin['sales_incl_gst'], 2) }} · GST collected (not income): {{ inr($fin['gst_collected'], 2) }}
        </p>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var f = @json($fin), C = Insights.colors;
    Insights.chart('bridge', ['Net revenue', 'Cost of goods', 'Gross profit', 'Expenses', 'Net profit'], [{
        label: 'Amount',
        data: [f.net_revenue, -f.cogs, f.gross_profit, -f.expenses, f.net_profit],
        colors: [C.brand, C.neg, C.teal, C.neg, f.net_profit >= 0 ? C.pos : C.neg]
    }], { barMax: 70 });
    Insights.donut('mix', ['Products', 'Services'], [Math.max(f.product_revenue, 0), Math.max(f.service_revenue, 0)], { centreLabel: 'Revenue' });
})();
</script>
@endpush
