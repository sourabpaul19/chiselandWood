@extends('layouts.admin')
@section('title', 'Cash-flow forecast')

@section('content')
<x-ins.page title="Cash-flow forecast" eyebrow="Controls" :printable="true" export="cf-table"
            subtitle="13 weeks from today's bank and cash balance: receivables by due date, bills in the pipeline, supplier and subcontractor payables, open purchase orders, TDS and running expenses.">
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Bank & cash today" :value="inr_short($opening)" icon="fa-building-columns" tone="hero"><span>{{ $money->map(fn ($m) => $m->account->name . ' ' . inr_short($m->balance))->implode(' · ') }}</span></x-ins.kpi>
        <x-ins.kpi label="Expected in (13 wks)" :value="inr_short($weeks->sum('inflow'))" icon="fa-arrow-down" tone="pos" />
        <x-ins.kpi label="Expected out (13 wks)" :value="inr_short($weeks->sum('outflow'))" icon="fa-arrow-up" tone="warn"><span>incl. {{ inr_short($run_rate) }}/week running expenses</span></x-ins.kpi>
        <x-ins.kpi label="Lowest point" :value="inr_short($lowest->closing)" icon="fa-arrow-trend-down" :tone="$lowest->closing < 0 ? 'neg' : ($lowest->closing < $opening * 0.25 ? 'warn' : 'pos')"><span>week from {{ $lowest->start->format('d M') }}</span></x-ins.kpi>
    </div>
    @if($lowest->closing < 0)<div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> Cash goes negative in the week of {{ $lowest->start->format('d M') }} - push collections or plan a credit line.</div>@endif

    <x-ins.panel title="Weekly position"><div class="ins-chart" style="height:260px"><canvas id="cf-chart"></canvas></div></x-ins.panel>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="cf-table" style="font-size:12.5px">
                <thead><tr><th>Week from</th>@foreach($weeks as $w)<th class="text-end text-nowrap">{{ $w->start->format('d M') }}</th>@endforeach</tr></thead>
                <tbody>
                <tr class="os-muted"><td>Opening</td>@foreach($weeks as $w)<td class="text-end">{{ inr_short($w->opening) }}</td>@endforeach</tr>
                <tr class="table-light"><td colspan="{{ $weeks->count() + 1 }}" class="fw-semibold ins-pos">Money in</td></tr>
                @foreach($in_labels as $l)<tr><td class="ps-3 text-nowrap">{{ $l }}</td>@foreach($weeks as $w)<td class="text-end">{{ isset($w->in[$l]) ? inr_short($w->in[$l]) : '' }}</td>@endforeach</tr>@endforeach
                <tr class="table-light"><td colspan="{{ $weeks->count() + 1 }}" class="fw-semibold ins-neg">Money out</td></tr>
                @foreach($out_labels as $l)<tr><td class="ps-3 text-nowrap">{{ $l }}</td>@foreach($weeks as $w)<td class="text-end">{{ isset($w->out[$l]) ? inr_short($w->out[$l]) : '' }}</td>@endforeach</tr>@endforeach
                </tbody>
                <tfoot><tr><th>Closing</th>@foreach($weeks as $w)<th class="text-end {{ $w->closing < 0 ? 'ins-neg' : '' }}">{{ inr_short($w->closing) }}</th>@endforeach</tr></tfoot>
            </table>
        </div>
    </x-ins.panel>
    <p class="ins-foot-note">Overdue receivables are assumed to arrive next week; milestones and RA bills one payment term after billing (milestones include 18% GST); open POs 30 days after delivery; running expenses are the last 90 days' average.</p>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var w = {!! json_encode($weeks->map(fn ($x) => ['label' => $x->start->format('d M'), 'in' => $x->inflow, 'out' => $x->outflow, 'close' => $x->closing])->values()) !!};
    Insights.chart('cf-chart', w.map(function (x) { return x.label; }), [
        { label: 'In', data: w.map(function (x) { return x.in; }), color: Insights.colors.teal },
        { label: 'Out', data: w.map(function (x) { return -x.out; }), color: Insights.colors.amber },
        { label: 'Closing balance', type: 'line', data: w.map(function (x) { return x.close; }), color: Insights.colors.brand, points: true }
    ]);
})();
</script>
@endpush
