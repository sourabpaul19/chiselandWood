@extends('layouts.admin')
@section('title', 'GST liability')

@section('content')
@php
    $net = $output - $input;
    $t = fn ($r) => (float) $r->cgst + (float) $r->sgst + (float) $r->igst;
@endphp
<x-ins.page title="GST liability" :period="$period" export="tax-table"
            subtitle="GST collected on sales (output tax) less GST paid on goods received (input tax credit) - an estimate of what's payable for {{ $period->label() }}.">

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Output tax (on sales)" :value="inr($output, 2)" icon="fa-arrow-trend-up" tone="info">
            <span>{{ $rows['products']->n + $rows['services']->n }} invoices · less {{ $rows['returns']->n }} credit notes</span>
        </x-ins.kpi>
        <x-ins.kpi label="Input tax credit (on purchases)" :value="inr($input, 2)" icon="fa-arrow-trend-down" tone="pos">
            <span>{{ $rows['purchases']->n }} goods receipts</span>
        </x-ins.kpi>
        <x-ins.kpi :label="$net >= 0 ? 'Estimated GST payable' : 'Excess input credit'" :value="inr(abs($net), 2)" icon="fa-landmark" tone="hero">
            <span>{{ $net >= 0 ? 'Due to the government' : 'Carried forward to next period' }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="By tax head" flush>
            <div class="ins-table-wrap">
                <table class="ins-table" id="tax-table" data-export="gst-liability">
                    <thead><tr><th>Head</th><th class="num">Output tax</th><th class="num">Input credit</th><th class="num">Net payable</th></tr></thead>
                    <tbody>
                        @foreach($heads as $h => $v)
                            <tr>
                                <td class="strong">{{ strtoupper($h) }}</td>
                                <td class="num">{{ inr($v['output'], 2) }}</td>
                                <td class="num ins-pos">{{ $v['input'] ? '−' . inr($v['input'], 2) : '–' }}</td>
                                <td class="num strong {{ $v['net'] < 0 ? 'ins-pos' : '' }}">{{ inr($v['net'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td>Total</td><td class="num">{{ inr($output, 2) }}</td><td class="num">−{{ inr($input, 2) }}</td><td class="num">{{ inr($net, 2) }}</td></tr></tfoot>
                </table>
            </div>
        </x-ins.panel>

        <x-ins.panel title="Output vs input">
            <div class="ins-chart is-sm"><canvas id="taxChart" role="img" aria-label="Output tax versus input tax by head"></canvas></div>
            <div class="ins-legend"><span><i style="background:var(--ins-c4)"></i>Output</span><span><i style="background:var(--ins-pos)"></i>Input credit</span></div>
        </x-ins.panel>
    </div>

    <x-ins.panel title="Where it comes from" flush>
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Source</th><th class="num">Documents</th><th class="num">Taxable value</th><th class="num">CGST</th><th class="num">SGST</th><th class="num">IGST</th><th class="num">Total tax</th></tr></thead>
                <tbody>
                    @foreach(['products' => ['Product invoices', 1], 'services' => ['Service invoices', 1], 'returns' => ['Credit notes (returns)', -1], 'purchases' => ['Goods received (input)', -1]] as $k => [$label, $sign])
                        @php $r = $rows[$k]; @endphp
                        <tr>
                            <td class="strong">{{ $label }}</td>
                            <td class="num muted">{{ $r->n }}</td>
                            <td class="num">{{ inr($r->taxable, 2) }}</td>
                            <td class="num">{{ inr($r->cgst, 2) }}</td>
                            <td class="num">{{ inr($r->sgst, 2) }}</td>
                            <td class="num">{{ inr($r->igst, 2) }}</td>
                            <td class="num strong {{ $sign < 0 ? 'ins-pos' : '' }}">{{ $sign < 0 && $t($r) ? '−' : '' }}{{ inr($t($r), 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <p class="ins-foot-note">Input credit is apportioned from purchase-order GST by quantity received. File returns from your GST portal; see also <a href="{{ route('admin.reports.gstr1', request()->only('period', 'from', 'to')) }}">GSTR-1</a>.</p>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var h = @json($heads), C = Insights.colors;
    Insights.chart('taxChart', ['CGST', 'SGST', 'IGST'], [
        { label: 'Output', data: ['cgst', 'sgst', 'igst'].map(function (k) { return h[k].output; }), color: C.blue },
        { label: 'Input credit', data: ['cgst', 'sgst', 'igst'].map(function (k) { return h[k].input; }), color: C.pos }
    ], { barMax: 30 });
})();
</script>
@endpush
