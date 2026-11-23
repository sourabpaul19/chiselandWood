@extends('layouts.admin')
@section('title', 'Profit by client')

@section('content')
@php
    $revenue = $data->sum('revenue');
    $profit = $data->sum('profit');
    $top = $data->first();
    $top3share = $profit > 0 ? $data->take(3)->sum('profit') / $profit * 100 : 0;
@endphp
<x-ins.page title="Profit by client" :period="$period" export="pc-table"
            subtitle="Revenue from products and services per client, less the cost of goods supplied - excluding GST.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Client revenue" :value="inr($revenue)" icon="fa-indian-rupee-sign" tone="hero">
            <span>{{ $data->count() }} {{ \Illuminate\Support\Str::plural('client', $data->count()) }} billed</span>
        </x-ins.kpi>
        <x-ins.kpi label="Client profit" :value="inr($profit)" icon="fa-sack-dollar" :tone="$profit >= 0 ? 'pos' : 'neg'">
            <span>{{ $revenue > 0 ? number_format($profit / $revenue * 100, 1) : 0 }}% margin</span>
        </x-ins.kpi>
        <x-ins.kpi label="Most profitable" :value="$top->name ?? '-'" icon="fa-crown" tone="pos">
            @if($top)<span>{{ inr($top->profit) }}</span>@endif
        </x-ins.kpi>
        <x-ins.kpi label="Top-3 concentration" :value="number_format($top3share, 0) . '%'" icon="fa-bullseye" :tone="$top3share > 70 ? 'warn' : 'info'">
            <span>{{ $top3share > 70 ? 'Heavy reliance on few clients' : 'of profit from top 3' }}</span>
        </x-ins.kpi>
    </div>

    <x-ins.panel title="Revenue and profit by client" sub="Stacked revenue: products + services · line: profit">
        @if($data->isEmpty())
            <div class="ins-empty"><strong>No client sales</strong>Nothing invoiced in this period.</div>
        @else
            <div class="ins-chart"><canvas id="pcChart" role="img" aria-label="Revenue and profit by client"></canvas></div>
            <div class="ins-legend"><span><i style="background:var(--ins-c1)"></i>Product revenue</span><span><i style="background:var(--ins-c2)"></i>Service revenue</span><span><i style="background:var(--ins-c3)"></i>Profit</span></div>
        @endif
    </x-ins.panel>

    <div style="height:16px"></div>

    <x-ins.panel title="All clients" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="pc-table" data-export="profit-by-client">
                <thead><tr><th class="rank">#</th><th>Client</th><th class="num">Invoices</th><th class="num">Products</th><th class="num">Services</th><th class="num">Revenue</th><th class="num">Cost</th><th class="num">Profit</th><th class="num">Margin</th></tr></thead>
                <tbody>
                    @forelse($data as $i => $c)
                        <tr>
                            <td class="rank">{{ $i + 1 }}</td>
                            <td class="name">
                                @if($c->user_id)<a href="{{ route('admin.clients.show', $c->user_id) }}">{{ $c->name }}</a>@else{{ $c->name }}@endif
                                <small>{{ $c->code }}{{ $c->state ? ' · ' . $c->state : '' }}</small>
                            </td>
                            <td class="num muted">{{ $c->invoices }}</td>
                            <td class="num">{{ inr($c->product_rev) }}</td>
                            <td class="num">{{ inr($c->service_rev) }}</td>
                            <td class="num strong">{{ inr($c->revenue) }}</td>
                            <td class="num muted">{{ inr($c->cost) }}</td>
                            <td class="num strong {{ $c->profit >= 0 ? 'ins-pos' : 'ins-neg' }}">{{ inr($c->profit) }}</td>
                            <td class="num"><span class="ins-pill {{ $c->margin >= 40 ? 'is-pos' : ($c->margin >= 20 ? 'is-warn' : 'is-neg') }}">{{ number_format($c->margin, 1) }}%</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><div class="ins-empty"><strong>No client sales in this period</strong></div></td></tr>
                    @endforelse
                </tbody>
                @if($data->isNotEmpty())
                    <tfoot><tr><td></td><td>Total</td><td class="num">{{ $data->sum('invoices') }}</td><td class="num">{{ inr($data->sum('product_rev')) }}</td><td class="num">{{ inr($data->sum('service_rev')) }}</td><td class="num">{{ inr($revenue) }}</td><td class="num">{{ inr($data->sum('cost')) }}</td><td class="num">{{ inr($profit) }}</td><td class="num">{{ $revenue > 0 ? number_format($profit / $revenue * 100, 1) : 0 }}%</td></tr></tfoot>
                @endif
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var d = @json($data), C = Insights.colors;
    if (!d.length) return;
    Insights.chart('pcChart', d.map(function (c) { return c.name; }), [
        { label: 'Product revenue', data: d.map(function (c) { return c.product_rev; }), color: C.brand, stack: 'r' },
        { label: 'Service revenue', data: d.map(function (c) { return c.service_rev; }), color: C.teal, stack: 'r' },
        { label: 'Profit', type: 'line', data: d.map(function (c) { return c.profit; }), color: C.amber, points: true }
    ], { stacked: true, barMax: 40 });
})();
</script>
@endpush
