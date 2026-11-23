@extends('layouts.admin')
@section('title', 'Profit & loss')

@section('content')
@php
    $pct = fn ($v) => $fin['net_revenue'] > 0 ? number_format($v / $fin['net_revenue'] * 100, 1) . '%' : '';
    $chg = fn ($k) => pct_change($fin[$k], $before[$k]);
    $fmtChg = function ($k, $invert = false) use ($chg) {
        $c = $chg($k);
        if ($c === null) return '<span class="muted">–</span>';
        $good = $invert ? $c < 0 : $c > 0;
        return '<span class="' . ($good ? 'ins-pos' : 'ins-neg') . '">' . ($c >= 0 ? '+' : '') . number_format($c, 1) . '%</span>';
    };
@endphp
<x-ins.page title="Profit & loss statement" :period="$period" export="pl-table"
            subtitle="Income statement for {{ $period->label() }}, excluding GST. Comparison column shows {{ $prev->label() }}.">
    <x-slot:actions>
        <a href="{{ route('admin.reports.profit.loss.export', request()->query()) }}" class="ins-btn"><i class="fa-solid fa-file-excel"></i> Excel</a>
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Net revenue" :value="inr($fin['net_revenue'])" icon="fa-indian-rupee-sign" :delta="$chg('net_revenue')" />
        <x-ins.kpi label="Gross profit" :value="inr($fin['gross_profit'])" icon="fa-chart-pie" :tone="$fin['gross_profit'] >= 0 ? 'pos' : 'neg'">
            <span>{{ number_format($fin['gross_margin'], 1) }}% gross margin</span>
        </x-ins.kpi>
        <x-ins.kpi label="Operating expenses" :value="inr($fin['expenses'])" icon="fa-receipt" tone="warn" :delta="$chg('expenses')" invert-delta />
        <x-ins.kpi label="Net profit" :value="inr($fin['net_profit'])" icon="fa-sack-dollar" :tone="$fin['net_profit'] >= 0 ? 'pos' : 'neg'">
            <span>{{ number_format($fin['net_margin'], 1) }}% net margin</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="Statement" flush>
            <div class="ins-table-wrap">
                <table class="ins-statement is-compare" id="pl-table" data-export="profit-and-loss">
                    <tr class="is-head"><td>Line item</td><td class="pct">% rev.</td><td>This period</td><td>Previous</td><td>Change</td></tr>
                    <tr><td>Product sales</td><td class="pct"></td><td>{{ inr($fin['product_revenue'], 2) }}</td><td>{{ inr($before['product_revenue']) }}</td><td>{!! $fmtChg('product_revenue') !!}</td></tr>
                    <tr><td>Service income</td><td class="pct"></td><td>{{ inr($fin['service_revenue'], 2) }}</td><td>{{ inr($before['service_revenue']) }}</td><td>{!! $fmtChg('service_revenue') !!}</td></tr>
                    <tr class="is-indent is-less"><td>Less: sales returns</td><td class="pct"></td><td>−{{ inr($fin['returns'], 2) }}</td><td>{{ $before['returns'] > 0 ? '−' : '' }}{{ inr($before['returns']) }}</td><td></td></tr>
                    <tr class="is-sub"><td>Net revenue</td><td class="pct">100%</td><td>{{ inr($fin['net_revenue'], 2) }}</td><td>{{ inr($before['net_revenue']) }}</td><td>{!! $fmtChg('net_revenue') !!}</td></tr>
                    <tr class="is-indent is-less"><td>Less: cost of goods sold</td><td class="pct">{{ $pct($fin['cogs']) }}</td><td>−{{ inr($fin['cogs'], 2) }}</td><td>{{ $before['cogs'] > 0 ? '−' : '' }}{{ inr($before['cogs']) }}</td><td></td></tr>
                    <tr class="is-sub"><td>Gross profit</td><td class="pct">{{ $pct($fin['gross_profit']) }}</td><td>{{ inr($fin['gross_profit'], 2) }}</td><td>{{ inr($before['gross_profit']) }}</td><td>{!! $fmtChg('gross_profit') !!}</td></tr>
                    @foreach($expenseLines as $line)
                        <tr class="is-indent is-less"><td>{{ $line->name }}</td><td class="pct">{{ $pct($line->total) }}</td><td>−{{ inr($line->total, 2) }}</td><td></td><td></td></tr>
                    @endforeach
                    <tr class="is-sub"><td>Total operating expenses</td><td class="pct">{{ $pct($fin['expenses']) }}</td><td>−{{ inr($fin['expenses'], 2) }}</td><td>{{ $before['expenses'] > 0 ? '−' : '' }}{{ inr($before['expenses']) }}</td><td>{!! $fmtChg('expenses', true) !!}</td></tr>
                    <tr class="is-total {{ $fin['net_profit'] < 0 ? 'is-neg-total' : '' }}"><td>Net profit</td><td class="pct">{{ $pct($fin['net_profit']) }}</td><td>{{ inr($fin['net_profit'], 2) }}</td><td>{{ inr($before['net_profit']) }}</td><td>{!! $fmtChg('net_profit') !!}</td></tr>
                </table>
            </div>
        </x-ins.panel>

        <x-ins.panel title="Expense breakdown" sub="Operating expenses by category">
            @if($expenseLines->isEmpty())
                <div class="ins-empty"><strong>No expenses</strong>Nothing recorded in this period.</div>
            @else
                <div class="ins-chart is-sm"><canvas id="expDonut" role="img" aria-label="Expenses by category"></canvas></div>
                <div class="ins-legend">
                    @foreach($expenseLines as $i => $line)
                        <span><i style="background:var(--ins-c{{ $i % 8 + 1 }})"></i>{{ $line->name }}</span>
                    @endforeach
                </div>
            @endif
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var lines = @json($expenseLines);
    if (lines.length) Insights.donut('expDonut', lines.map(function (l) { return l.name; }), lines.map(function (l) { return Number(l.total); }), { centreLabel: 'Expenses' });
})();
</script>
@endpush
