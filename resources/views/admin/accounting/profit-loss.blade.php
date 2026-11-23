@extends('layouts.admin')
@section('title', 'Profit & loss')

@section('content')
@php
    $entities = request('view') === 'entities';
    $amt = fn ($p, $acc) => optional($p['income']->concat($p['expense'])->first(fn ($r) => $r->account->id === $acc->id))->amount;
    $groups = $accounts->groupBy(fn ($a) => $a->type . '|' . $a->group);
    $first = collect($cols)->first();
    $toggle = '<div><label class="form-label mb-0 os-muted" style="font-size:12px">View</label><select name="view" class="form-select form-select-sm"><option value="">Selected entity</option><option value="entities"' . ($entities ? ' selected' : '') . '>Entity-wise + consolidated</option></select></div>';
@endphp
<x-ins.page title="Profit & loss" eyebrow="Accounts" :printable="true" export="pl-table" :subtitle="$from->format('d M Y') . ' to ' . $to->format('d M Y') . ($entities ? ' · each entity and consolidated' : ($companyScope === null ? ' · consolidated' : ''))">
    @include('admin.accounting._nav', ['active' => 'financials.profit-loss', 'extra' => $toggle])

    @unless($entities)
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Income" :value="inr_short($first['total_income'])" icon="fa-arrow-trend-up" tone="hero" />
        <x-ins.kpi label="Direct costs" :value="inr_short($first['direct_cost'])" icon="fa-helmet-safety" tone="warn"><span>material, subcontract, site</span></x-ins.kpi>
        <x-ins.kpi label="Gross profit" :value="inr_short($first['gross_profit'])" icon="fa-chart-column" :tone="$first['gross_profit'] >= 0 ? 'pos' : 'neg'"><span>{{ $first['direct_income'] ? round($first['gross_profit'] / $first['direct_income'] * 100, 1) : 0 }}% of revenue</span></x-ins.kpi>
        <x-ins.kpi label="Net profit" :value="inr_short($first['net_profit'])" icon="fa-sack-dollar" :tone="$first['net_profit'] >= 0 ? 'pos' : 'neg'"><span>after overheads</span></x-ins.kpi>
    </div>
    <x-ins.panel title="Month by month"><div class="ins-chart" style="height:220px"><canvas id="pl-chart"></canvas></div></x-ins.panel>
    @endunless

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="pl-table">
                <thead><tr><th>Account</th>@foreach($cols as $k => $p)<th class="text-end">{{ $k }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach(['income' => 'Income', 'expense' => 'Expenses'] as $type => $title)
                    <tr class="table-light"><td colspan="{{ count($cols) + 1 }}" class="fw-semibold">{{ $title }}</td></tr>
                    @foreach($groups->filter(fn ($g, $k) => str_starts_with($k, $type . '|')) as $k => $accs)
                        <tr><td class="os-muted ps-3" colspan="{{ count($cols) + 1 }}">{{ \Illuminate\Support\Str::after($k, '|') }}</td></tr>
                        @foreach($accs as $acc)
                            <tr><td class="ps-4"><a href="{{ route('admin.ledger.index', ['account' => $acc->id] + request()->only(['from', 'to', 'company'])) }}">{{ $acc->name }}</a></td>
                                @foreach($cols as $p)<td class="text-end">{{ ($v = $amt($p, $acc)) ? inr($v, 2) : '—' }}</td>@endforeach</tr>
                        @endforeach
                    @endforeach
                    <tr class="fw-semibold"><td>Total {{ strtolower($title) }}</td>@foreach($cols as $p)<td class="text-end">{{ inr($type === 'income' ? $p['total_income'] : $p['total_expense'], 2) }}</td>@endforeach</tr>
                    @if($type === 'income')<tr><td class="os-muted">Gross profit (revenue − direct costs)</td>@foreach($cols as $p)<td class="text-end os-muted">{{ inr($p['gross_profit'], 2) }}</td>@endforeach</tr>@endif
                @endforeach
                </tbody>
                <tfoot><tr><th>Net profit</th>@foreach($cols as $p)<th class="text-end {{ $p['net_profit'] < 0 ? 'ins-neg' : 'ins-pos' }}">{{ inr($p['net_profit'], 2) }}</th>@endforeach</tr></tfoot>
            </table>
        </div>
    </x-ins.panel>
    @if($entities && count($cols) === 2)<p class="ins-foot-note">Only one entity is set up today ({{ array_key_first($cols) }}). Add the other companies under Organisation and their columns appear here; inter-company transactions are not eliminated yet.</p>@endif
</x-ins.page>
@endsection

@if(!$entities)
@push('scripts')
<script>
(function () {
    var m = @json($months);
    Insights.chart('pl-chart', m.map(function (x) { return x.label; }), [
        { label: 'Income', data: m.map(function (x) { return x.income; }), color: Insights.colors.brand },
        { label: 'Expenses', data: m.map(function (x) { return x.expense; }), color: Insights.colors.amber },
        { label: 'Profit', type: 'line', data: m.map(function (x) { return x.profit; }), color: Insights.colors.teal, points: true }
    ]);
})();
</script>
@endpush
@endif
