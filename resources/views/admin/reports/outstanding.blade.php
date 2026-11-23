@extends('layouts.admin')
@section('title', 'Outstanding receivables')

@section('content')
@php
    $due = $open->sum('due');
    $overdue = $open->where('days', '>', 30);
@endphp
<x-ins.page title="Outstanding receivables" export="os-table"
            subtitle="Every finalised invoice with money still owed, as of today - oldest first.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Total outstanding" :value="inr($due)" icon="fa-hand-holding-dollar" tone="hero">
            <span>{{ $open->count() }} open {{ \Illuminate\Support\Str::plural('invoice', $open->count()) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Over 30 days" :value="inr($overdue->sum('due'))" icon="fa-clock" :tone="$overdue->count() ? 'warn' : 'pos'">
            <span>{{ $overdue->count() }} {{ \Illuminate\Support\Str::plural('invoice', $overdue->count()) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Clients owing" :value="$byClient->count()" icon="fa-users" tone="info">
            @if($byClient->first())<span>Largest: {{ $byClient->first()['client'] }}</span>@endif
        </x-ins.kpi>
        <x-ins.kpi label="Collected to date" :value="number_format($collectedPct, 1) . '%'" icon="fa-circle-check" :tone="$collectedPct >= 80 ? 'pos' : 'warn'">
            <span>of {{ inr_short($billed) }} billed</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main-r">
        <x-ins.panel title="By client">
            @if($byClient->isEmpty())
                <div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>Nothing outstanding</strong>Every invoice is paid.</div>
            @else
                <div class="ins-chart" style="height:{{ max(180, $byClient->count() * 44) }}px"><canvas id="clientChart" role="img" aria-label="Outstanding by client"></canvas></div>
            @endif
        </x-ins.panel>

        <x-ins.panel title="Open invoices" flush>
            <div class="ins-table-wrap">
                <table class="ins-table" id="os-table" data-export="outstanding-receivables">
                    <thead><tr><th>Invoice</th><th>Client</th><th>Date</th><th class="num">Age</th><th class="num">Invoice total</th><th class="num">Received</th><th class="num">Due</th><th style="min-width:120px">Paid</th></tr></thead>
                    <tbody>
                        @forelse($open as $r)
                            @php $paidPct = $r->total > 0 ? ($r->paid + $r->credited) / $r->total * 100 : 0; @endphp
                            <tr>
                                <td class="name">
                                    <a href="{{ $r->type === 'service' ? route('admin.service-invoices.show', $r->id) : route('admin.invoices.show', $r->id) }}">{{ $r->invoice_no }}</a>
                                    <small>{{ $r->type === 'service' ? 'Service' : 'Product' }}</small>
                                </td>
                                <td>{{ $r->client }}</td>
                                <td class="muted">{{ \Carbon\Carbon::parse($r->invoice_date)->format('d M Y') }}</td>
                                <td class="num"><span class="ins-pill {{ $r->days > 60 ? 'is-neg' : ($r->days > 30 ? 'is-warn' : 'is-pos') }}">{{ $r->days }}d</span></td>
                                <td class="num">{{ inr($r->total, 2) }}</td>
                                <td class="num muted">{{ inr($r->paid + $r->credited, 2) }}</td>
                                <td class="num strong">{{ inr($r->due, 2) }}</td>
                                <td><div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill is-pos" style="width:{{ $paidPct }}%"></div></div><span class="ins-bar-val">{{ number_format($paidPct, 0) }}%</span></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>All paid up</strong></div></td></tr>
                        @endforelse
                    </tbody>
                    @if($open->isNotEmpty())
                        <tfoot><tr><td colspan="4">Total</td><td class="num">{{ inr($open->sum('total'), 2) }}</td><td class="num">{{ inr($open->sum('paid') + $open->sum('credited'), 2) }}</td><td class="num">{{ inr($due, 2) }}</td><td></td></tr></tfoot>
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
    var c = @json($byClient);
    if (c.length) Insights.chart('clientChart', c.map(function (r) { return r.client; }), [
        { label: 'Due', data: c.map(function (r) { return r.due; }), colors: c.map(function (r) { return r.oldest > 60 ? Insights.colors.neg : (r.oldest > 30 ? Insights.colors.amber : Insights.colors.brand); }) }
    ], { horizontal: true, barMax: 24 });
})();
</script>
@endpush
