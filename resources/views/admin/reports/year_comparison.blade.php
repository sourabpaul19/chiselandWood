@extends('layouts.admin')
@section('title', 'Year comparison')

@section('content')
<x-ins.page title="Year comparison" export="yc-table"
            subtitle="{{ $fyLabel }} against {{ $prevLabel }}, month for month (excluding GST).{{ $isCurrentFy ? ' Totals compare the first ' . $elapsed . ' months of each year, so the comparison is fair while the year is still running.' : '' }}">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 align-items-center no-print">
            <select name="fy" class="ins-btn" onchange="this.form.submit()" aria-label="Financial year" style="padding-right:28px">
                @foreach($years as $y => $label)
                    <option value="{{ $y }}" {{ $fyStart->year == $y ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        @foreach($kpis as $k => $kpi)
            <x-ins.kpi :label="$kpi['label'] . ($isCurrentFy ? ' · YTD' : '')" :value="inr($kpi['now'])"
                       :icon="['revenue' => 'fa-indian-rupee-sign', 'gross_profit' => 'fa-chart-pie', 'expenses' => 'fa-receipt', 'net_profit' => 'fa-sack-dollar'][$k]"
                       :tone="$k === 'revenue' ? 'hero' : null" :delta="$kpi['change']" :delta-label="'vs ' . $prevLabel" :invert-delta="$k === 'expenses'">
                @if($kpi['change'] === null)<span>{{ $prevLabel }}: {{ inr($kpi['then']) }}</span>@endif
            </x-ins.kpi>
        @endforeach
    </div>

    <div class="ins-grid ins-g-2">
        <x-ins.panel title="Revenue by month" :sub="$fyLabel . ' vs ' . $prevLabel">
            <div class="ins-chart"><canvas id="ycRev" role="img" aria-label="Revenue by month, two years"></canvas></div>
            <div class="ins-legend"><span><i style="background:var(--ins-c1)"></i>{{ $fyLabel }}</span><span><i style="background:rgba(125,116,109,.35)"></i>{{ $prevLabel }}</span></div>
        </x-ins.panel>
        <x-ins.panel title="Cumulative net profit" sub="Running total through the year">
            <div class="ins-chart"><canvas id="ycCum" role="img" aria-label="Cumulative net profit"></canvas></div>
            <div class="ins-legend"><span><i style="background:var(--ins-c2)"></i>{{ $fyLabel }}</span><span><i style="background:var(--ins-muted)"></i>{{ $prevLabel }}</span></div>
        </x-ins.panel>
    </div>

    <x-ins.panel title="Side by side" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="yc-table" data-export="year-comparison">
                <thead><tr><th>Month</th><th class="num">{{ $fyLabel }} revenue</th><th class="num">{{ $prevLabel }} revenue</th><th class="num">Change</th><th class="num">{{ $fyLabel }} net profit</th><th class="num">{{ $prevLabel }} net profit</th></tr></thead>
                <tbody>
                    @foreach($current as $i => $m)
                        @php $c = pct_change($m['revenue'], $previous[$i]['revenue']); $future = $isCurrentFy && $i >= $elapsed; @endphp
                        <tr style="{{ $future ? 'opacity:.45' : '' }}">
                            <td class="strong">{{ \Illuminate\Support\Str::before($m['label'], ' ') }}</td>
                            <td class="num strong">{{ $future ? '–' : inr($m['revenue']) }}</td>
                            <td class="num muted">{{ inr($previous[$i]['revenue']) }}</td>
                            <td class="num">@if($future || $c === null)<span class="muted">–</span>@else<span class="{{ $c >= 0 ? 'ins-pos' : 'ins-neg' }}">{{ $c >= 0 ? '+' : '' }}{{ number_format($c, 0) }}%</span>@endif</td>
                            <td class="num {{ $m['net_profit'] >= 0 ? 'ins-pos' : 'ins-neg' }}">{{ $future ? '–' : inr($m['net_profit']) }}</td>
                            <td class="num muted">{{ inr($previous[$i]['net_profit']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var cur = @json($current), prev = @json($previous), n = {{ $elapsed }}, C = Insights.colors;
    var labels = cur.map(function (m) { return m.label.split(' ')[0]; });
    var mask = function (arr) { return arr.map(function (v, i) { return i < n ? v : null; }); };
    Insights.chart('ycRev', labels, [
        { label: @json($fyLabel), data: mask(cur.map(function (m) { return m.revenue; })), color: C.brand },
        { label: @json($prevLabel), data: prev.map(function (m) { return m.revenue; }), color: C.muted, soft: true }
    ], { barMax: 16 });
    var cum = function (arr) { var s = 0; return arr.map(function (m) { s += m.net_profit; return s; }); };
    Insights.chart('ycCum', labels, [
        { label: @json($fyLabel), type: 'line', data: mask(cum(cur)), color: C.teal, fill: true, points: true },
        { label: @json($prevLabel), type: 'line', data: cum(prev), color: C.muted, dashed: true }
    ], { type: 'line' });
})();
</script>
@endpush
