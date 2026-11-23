@extends('layouts.admin')
@section('title', 'Rate-wise revenue')

@section('content')
@php
    $taxable = $data->sum('taxable');
    $tax = $data->sum('tax');
@endphp
<x-ins.page title="GST rate-wise revenue" :period="$period" export="gstw-table"
            subtitle="Taxable value and tax collected in each GST slab - product and service invoices, net of credit notes.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Taxable value" :value="inr($taxable)" icon="fa-indian-rupee-sign" tone="hero" />
        <x-ins.kpi label="Total GST" :value="inr($tax)" icon="fa-percent" tone="info">
            <span>Effective rate {{ $taxable > 0 ? number_format($tax / $taxable * 100, 2) : 0 }}%</span>
        </x-ins.kpi>
        <x-ins.kpi label="CGST + SGST" :value="inr($data->sum('cgst') + $data->sum('sgst'))" icon="fa-map-location-dot">
            <span>Intra-state supplies</span>
        </x-ins.kpi>
        <x-ins.kpi label="IGST" :value="inr($data->sum('igst'))" icon="fa-truck-fast">
            <span>Inter-state supplies</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main-r">
        <x-ins.panel title="Taxable value by slab">
            @if($data->isEmpty())
                <div class="ins-empty"><strong>No taxable sales</strong>Nothing invoiced in this period.</div>
            @else
                <div class="ins-chart"><canvas id="slabDonut" role="img" aria-label="Taxable value by GST slab"></canvas></div>
            @endif
        </x-ins.panel>

        <x-ins.panel title="Slab detail" flush>
            <div class="ins-table-wrap">
                <table class="ins-table" id="gstw-table" data-export="gst-rate-wise">
                    <thead><tr><th>GST rate</th><th class="num">Lines</th><th class="num">Taxable value</th><th class="num">CGST</th><th class="num">SGST</th><th class="num">IGST</th><th class="num">Total tax</th><th style="min-width:140px">Share</th></tr></thead>
                    <tbody>
                        @forelse($data as $row)
                            <tr>
                                <td><span class="ins-pill is-brand">{{ rtrim(rtrim(number_format($row->rate, 2), '0'), '.') }}%</span></td>
                                <td class="num muted">{{ $row->line_count }}</td>
                                <td class="num strong">{{ inr($row->taxable, 2) }}</td>
                                <td class="num">{{ inr($row->cgst, 2) }}</td>
                                <td class="num">{{ inr($row->sgst, 2) }}</td>
                                <td class="num">{{ inr($row->igst, 2) }}</td>
                                <td class="num strong">{{ inr($row->tax, 2) }}</td>
                                <td><div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill" style="width:{{ $taxable > 0 ? max(0, $row->taxable / $taxable * 100) : 0 }}%"></div></div><span class="ins-bar-val">{{ $taxable > 0 ? number_format($row->taxable / $taxable * 100, 0) : 0 }}%</span></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><div class="ins-empty"><strong>No invoices in this period</strong></div></td></tr>
                        @endforelse
                    </tbody>
                    @if($data->isNotEmpty())
                        <tfoot><tr><td>Total</td><td class="num">{{ $data->sum('line_count') }}</td><td class="num">{{ inr($taxable, 2) }}</td><td class="num">{{ inr($data->sum('cgst'), 2) }}</td><td class="num">{{ inr($data->sum('sgst'), 2) }}</td><td class="num">{{ inr($data->sum('igst'), 2) }}</td><td class="num">{{ inr($tax, 2) }}</td><td></td></tr></tfoot>
                    @endif
                </table>
            </div>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var d = @json($data);
    if (d.length) Insights.donut('slabDonut', d.map(function (r) { return r.rate + '% slab'; }), d.map(function (r) { return Math.max(0, r.taxable); }), { centreLabel: 'Taxable' });
})();
</script>
@endpush
