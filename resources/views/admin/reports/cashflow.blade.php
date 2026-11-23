@extends('layouts.admin')
@section('title', 'Cash flow')

@section('content')
@php $net = $inflow - $outflow; @endphp
<x-ins.page title="Cash flow" :period="$period" export="cf-table"
            subtitle="Money received from clients against money spent on expenses, with the running cash position.">

    <div class="ins-note"><i class="fa-solid fa-circle-info"></i>
        <div>Cash out covers recorded expenses only. Payments to material vendors aren't recorded in the system yet, so they don't appear here.</div>
    </div>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Cash in" :value="inr($inflow)" icon="fa-arrow-down" tone="pos" :spark="array_column($months, 'in')" />
        <x-ins.kpi label="Cash out" :value="inr($outflow)" icon="fa-arrow-up" tone="neg" :spark="array_column($months, 'out')" />
        <x-ins.kpi label="Net cash flow" :value="inr($net)" icon="fa-scale-balanced" :tone="$net >= 0 ? 'pos' : 'neg'">
            <span>{{ $net >= 0 ? 'More came in than went out' : 'More went out than came in' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Closing position" :value="inr($running)" icon="fa-vault" tone="hero">
            <span>Opening {{ inr($opening) }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="In vs out by month" sub="Bars: cash in and out · line: running position">
            <div class="ins-chart is-lg"><canvas id="cfChart" role="img" aria-label="Cash in and out by month"></canvas></div>
            <div class="ins-legend">
                <span><i style="background:var(--ins-pos)"></i>Cash in</span>
                <span><i style="background:var(--ins-neg)"></i>Cash out</span>
                <span><i style="background:var(--ins-c4)"></i>Running position</span>
            </div>
        </x-ins.panel>
        <x-ins.panel title="How clients paid" flush>
            @if($byMethod->isEmpty())
                <div class="ins-empty"><strong>No receipts</strong>No payments in this period.</div>
            @else
                <ul class="ins-list">
                    @foreach($byMethod as $m)
                        <li>
                            <span class="avatar"><i class="fa-solid {{ ['UPI' => 'fa-mobile-screen', 'Cash' => 'fa-money-bill', 'Cheque' => 'fa-money-check'][$m->payment_method] ?? 'fa-building-columns' }}"></i></span>
                            <div class="main">
                                <strong>{{ $m->payment_method }}</strong>
                                <div class="ins-bar-track" style="margin-top:6px"><div class="ins-bar-fill is-pos" style="width:{{ $inflow > 0 ? $m->total / $inflow * 100 : 0 }}%"></div></div>
                            </div>
                            <div class="end"><strong>{{ inr($m->total) }}</strong><small>{{ $m->n }} {{ \Illuminate\Support\Str::plural('receipt', $m->n) }}</small></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ins.panel>
    </div>

    <x-ins.panel title="Monthly cash statement" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="cf-table" data-export="cash-flow">
                <thead><tr><th>Month</th><th class="num">Cash in</th><th class="num">Cash out</th><th class="num">Net</th><th class="num">Closing position</th></tr></thead>
                <tbody>
                    <tr><td class="muted">Opening position</td><td></td><td></td><td></td><td class="num muted">{{ inr($opening) }}</td></tr>
                    @foreach($months as $m)
                        <tr>
                            <td class="strong">{{ $m['label'] }}</td>
                            <td class="num ins-pos">{{ $m['in'] ? inr($m['in']) : '–' }}</td>
                            <td class="num ins-neg">{{ $m['out'] ? '−' . inr($m['out']) : '–' }}</td>
                            <td class="num strong {{ $m['net'] >= 0 ? 'ins-pos' : 'ins-neg' }}">{{ inr($m['net']) }}</td>
                            <td class="num {{ $m['closing'] < 0 ? 'ins-neg' : '' }}">{{ inr($m['closing']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><td>Total</td><td class="num">{{ inr($inflow) }}</td><td class="num">−{{ inr($outflow) }}</td><td class="num {{ $net >= 0 ? 'ins-pos' : 'ins-neg' }}">{{ inr($net) }}</td><td class="num">{{ inr($running) }}</td></tr></tfoot>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var m = @json($months), C = Insights.colors;
    var col = function (k) { return m.map(function (x) { return x[k]; }); };
    Insights.chart('cfChart', col('label'), [
        { label: 'Cash in', data: col('in'), color: C.pos },
        { label: 'Cash out', data: col('out').map(function (v) { return -v; }), color: C.neg },
        { label: 'Running position', type: 'line', data: col('closing'), color: C.blue, points: true }
    ], { barMax: 22 });
})();
</script>
@endpush
