@extends('layouts.admin')
@section('title', 'Expenses by category')

@section('content')
@php $top = $data->first(); @endphp
<x-ins.page title="Expenses by category" :period="$period" export="exp-table"
            subtitle="Where the money goes, and how each category moved against the previous period.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Total spent" :value="inr($total)" icon="fa-receipt" tone="hero" :delta="pct_change($total, $prevTotal)" invert-delta :spark="$months->values()->all()" />
        <x-ins.kpi label="Largest category" :value="$top->name ?? '-'" icon="fa-crown" tone="warn">
            @if($top)<span>{{ inr_short($top->total) }} · {{ $total > 0 ? number_format($top->total / $total * 100, 0) : 0 }}% of spend</span>@endif
        </x-ins.kpi>
        <x-ins.kpi label="Monthly average" :value="inr($months->count() ? $total / max(1, $months->filter()->count()) : 0)" icon="fa-calendar">
            <span>over {{ $months->filter()->count() }} months with spend</span>
        </x-ins.kpi>
        <x-ins.kpi label="Awaiting approval" :value="inr($pending->amt)" icon="fa-hourglass-half" :tone="$pending->n ? 'warn' : 'pos'">
            <span>{{ $pending->n }} {{ \Illuminate\Support\Str::plural('entry', $pending->n) }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main-r">
        <x-ins.panel title="Share of spend">
            @if($data->isEmpty())
                <div class="ins-empty"><strong>No expenses</strong>Nothing recorded in this period.</div>
            @else
                <div class="ins-chart"><canvas id="expDonut" role="img" aria-label="Share of spend by category"></canvas></div>
            @endif
        </x-ins.panel>
        <x-ins.panel title="Spend by month">
            <div class="ins-chart"><canvas id="expMonths" role="img" aria-label="Expenses by month"></canvas></div>
        </x-ins.panel>
    </div>

    <x-ins.panel title="Categories" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="exp-table" data-export="expenses-by-category">
                <thead><tr><th class="rank">#</th><th>Category</th><th class="num">Entries</th><th class="num">Amount</th><th style="min-width:200px">Share</th><th class="num">Previous</th><th class="num">Change</th><th class="num">Last entry</th></tr></thead>
                <tbody>
                    @forelse($data as $i => $row)
                        @php $prevAmt = (float) ($prevByCat[$row->name] ?? 0); $c = pct_change($row->total, $prevAmt); @endphp
                        <tr>
                            <td class="rank">{{ $i + 1 }}</td>
                            <td class="strong"><span style="display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:8px;background:var(--ins-c{{ $i % 8 + 1 }})"></span>{{ $row->name }}</td>
                            <td class="num muted">{{ $row->entries }}</td>
                            <td class="num strong">{{ inr($row->total) }}</td>
                            <td><div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill" style="width:{{ $total > 0 ? $row->total / $total * 100 : 0 }}%;background:var(--ins-c{{ $i % 8 + 1 }})"></div></div><span class="ins-bar-val">{{ $total > 0 ? number_format($row->total / $total * 100, 1) : 0 }}%</span></div></td>
                            <td class="num muted">{{ inr($prevAmt) }}</td>
                            <td class="num">@if($c === null)<span class="muted">new</span>@else<span class="{{ $c <= 0 ? 'ins-pos' : 'ins-neg' }}">{{ $c >= 0 ? '+' : '' }}{{ number_format($c, 0) }}%</span>@endif</td>
                            <td class="num muted">{{ \Carbon\Carbon::parse($row->last_date)->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="ins-empty"><strong>No expenses in this period</strong></div></td></tr>
                    @endforelse
                </tbody>
                @if($data->isNotEmpty())
                    <tfoot><tr><td></td><td>Total</td><td class="num">{{ $data->sum('entries') }}</td><td class="num">{{ inr($total) }}</td><td></td><td class="num">{{ inr($prevTotal) }}</td><td></td><td></td></tr></tfoot>
                @endif
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var d = @json($data), mo = @json($months);
    if (d.length) Insights.donut('expDonut', d.map(function (r) { return r.name; }), d.map(function (r) { return Number(r.total); }), { centreLabel: 'Spent' });
    Insights.chart('expMonths', Object.keys(mo), [{ label: 'Expenses', data: Object.values(mo), color: Insights.colors.amber }], { barMax: 26 });
})();
</script>
@endpush
