@extends('layouts.admin')
@section('title', 'Monthly profit')

@section('content')
<x-ins.page title="Monthly profit" :period="$period" export="mp-table"
            subtitle="Revenue, cost of goods, expenses and profit for each month - excluding GST.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Net revenue" :value="inr($fin['net_revenue'])" icon="fa-indian-rupee-sign" tone="hero" :spark="array_column($months, 'revenue')" />
        <x-ins.kpi label="Gross margin" :value="number_format($fin['gross_margin'], 1) . '%'" icon="fa-chart-pie" :tone="$fin['gross_margin'] >= 0 ? 'pos' : 'neg'">
            <span>{{ inr_short($fin['gross_profit']) }} gross profit</span>
        </x-ins.kpi>
        <x-ins.kpi label="Best month" :value="$best ? $best['label'] : '-'" icon="fa-trophy" tone="pos">
            @if($best)<span>{{ inr($best['net_profit']) }} net</span>@endif
        </x-ins.kpi>
        <x-ins.kpi label="Toughest month" :value="$worst ? $worst['label'] : '-'" icon="fa-cloud-rain" tone="warn">
            @if($worst)<span>{{ inr($worst['net_profit']) }} net</span>@endif
        </x-ins.kpi>
    </div>

    <x-ins.panel title="Month by month" sub="Bars: revenue and costs · lines: gross and net profit" class="mb-3">
        <div class="ins-chart is-lg"><canvas id="mpChart" role="img" aria-label="Monthly revenue, costs and profit"></canvas></div>
        <div class="ins-legend">
            <span><i style="background:var(--ins-c1)"></i>Revenue</span>
            <span><i style="background:rgba(194,59,51,.35)"></i>Cost of goods</span>
            <span><i style="background:rgba(208,138,31,.35)"></i>Expenses</span>
            <span><i style="background:var(--ins-c2)"></i>Gross profit</span>
            <span><i style="background:var(--ins-neg)"></i>Net profit</span>
        </div>
    </x-ins.panel>

    <div style="height:16px"></div>

    <x-ins.panel title="Monthly detail" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="mp-table" data-export="monthly-profit">
                <thead><tr><th>Month</th><th class="num">Revenue</th><th class="num">Cost of goods</th><th class="num">Gross profit</th><th class="num">Margin</th><th class="num">Expenses</th><th class="num">Net profit</th></tr></thead>
                <tbody>
                    @foreach($months as $m)
                        @php $gm = $m['revenue'] > 0 ? $m['gross_profit'] / $m['revenue'] * 100 : null; @endphp
                        <tr>
                            <td class="strong">{{ $m['label'] }}</td>
                            <td class="num">{{ inr($m['revenue']) }}</td>
                            <td class="num muted">{{ inr($m['cogs']) }}</td>
                            <td class="num">{{ inr($m['gross_profit']) }}</td>
                            <td class="num">{{ $gm === null ? '–' : number_format($gm, 1) . '%' }}</td>
                            <td class="num muted">{{ inr($m['expenses']) }}</td>
                            <td class="num strong {{ $m['net_profit'] >= 0 ? 'ins-pos' : 'ins-neg' }}">{{ inr($m['net_profit']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>Total</td>
                        <td class="num">{{ inr(array_sum(array_column($months, 'revenue'))) }}</td>
                        <td class="num">{{ inr(array_sum(array_column($months, 'cogs'))) }}</td>
                        <td class="num">{{ inr(array_sum(array_column($months, 'gross_profit'))) }}</td>
                        <td class="num">{{ number_format($fin['gross_margin'], 1) }}%</td>
                        <td class="num">{{ inr(array_sum(array_column($months, 'expenses'))) }}</td>
                        <td class="num {{ $fin['net_profit'] >= 0 ? 'ins-pos' : 'ins-neg' }}">{{ inr(array_sum(array_column($months, 'net_profit'))) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var m = @json(array_values($months)), C = Insights.colors, A = Insights.alpha;
    var col = function (k) { return m.map(function (x) { return x[k]; }); };
    Insights.chart('mpChart', col('label'), [
        { label: 'Revenue', data: col('revenue'), color: C.brand, order: 3 },
        { label: 'Cost of goods', data: col('cogs'), colors: A(C.neg, .35), order: 3 },
        { label: 'Expenses', data: col('expenses'), colors: A(C.amber, .35), order: 3 },
        { label: 'Gross profit', type: 'line', data: col('gross_profit'), color: C.teal, points: true },
        { label: 'Net profit', type: 'line', data: col('net_profit'), color: C.neg, dashed: true, points: true }
    ], { barMax: 22 });
})();
</script>
@endpush
