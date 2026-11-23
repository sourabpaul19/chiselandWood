@extends('layouts.admin')
@section('title', 'Stock aging')

@section('content')
@php
    $fmtQty = fn ($q) => rtrim(rtrim(number_format($q, 2), '0'), '.');
    $colors = ['0-30' => '#1a7f5a', '31-60' => '#6b8e4e', '61-90' => '#d08a1f', '91-180' => '#c96a2b', '180+' => '#c23b33'];
    $old = ($totals['91-180'] ?? 0) + ($totals['180+'] ?? 0);
@endphp
<x-ins.page title="Stock aging" export="sa-table"
            subtitle="How long the stock on hand has been sitting, valued at FIFO cost. Based on the remaining quantity in each purchase batch.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Stock value" :value="inr($totalValue)" icon="fa-boxes-stacked" tone="hero" />
        <x-ins.kpi label="Average age" :value="number_format($avgDays, 0) . ' days'" icon="fa-clock-rotate-left" :tone="$avgDays > 90 ? 'warn' : 'info'">
            <span>weighted by value</span>
        </x-ins.kpi>
        <x-ins.kpi label="Fresh (≤ 30 days)" :value="inr($totals['0-30'] ?? 0)" icon="fa-seedling" tone="pos">
            <span>{{ $totalValue > 0 ? number_format(($totals['0-30'] ?? 0) / $totalValue * 100, 0) : 0 }}% of value</span>
        </x-ins.kpi>
        <x-ins.kpi label="Older than 90 days" :value="inr($old)" icon="fa-hourglass-end" :tone="$old > 0 ? 'neg' : 'pos'">
            <span>{{ $totalValue > 0 ? number_format($old / $totalValue * 100, 0) : 0 }}% of value</span>
        </x-ins.kpi>
    </div>

    <x-ins.panel title="Age profile" class="mb-3">
        <div class="ins-buckets" style="height:18px" role="img" aria-label="Stock value by age">
            @foreach($totals as $b => $v)
                @if($totalValue > 0 && $v > 0)<span style="width:{{ $v / $totalValue * 100 }}%;background:{{ $colors[$b] }}" title="{{ $b }} days: {{ inr($v) }}"></span>@endif
            @endforeach
        </div>
        <div class="ins-bucket-legend" style="grid-template-columns:repeat(5,minmax(0,1fr))">
            @foreach($totals as $b => $v)
                <div style="border-color:{{ $colors[$b] }}"><small>{{ $b }} days</small><strong>{{ inr_short($v) }}</strong></div>
            @endforeach
        </div>
    </x-ins.panel>

    <div style="height:16px"></div>

    <x-ins.panel title="By item" sub="Oldest average age first" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="sa-table" data-export="stock-aging">
                <thead><tr><th>Item</th><th class="num">On hand</th>@foreach($buckets as $b)<th class="num">{{ $b }}d</th>@endforeach<th class="num">Value</th><th class="num">Avg. age</th><th class="num">Oldest</th></tr></thead>
                <tbody>
                    @forelse($report as $r)
                        <tr>
                            <td class="name"><a href="{{ route('admin.reports.inventory.movement', $r['id']) }}">{{ $r['item'] }}</a></td>
                            <td class="num">{{ $fmtQty($r['qty']) }} <span class="muted">{{ $r['unit'] }}</span></td>
                            @foreach($buckets as $b)
                                <td class="num {{ $r[$b] > 0 ? '' : 'muted' }}" style="{{ $r[$b] > 0 && in_array($b, ['91-180', '180+']) ? 'color:var(--ins-neg);font-weight:650' : '' }}">{{ $r[$b] > 0 ? inr($r[$b]) : '–' }}</td>
                            @endforeach
                            <td class="num strong">{{ inr($r['value']) }}</td>
                            <td class="num"><span class="ins-pill {{ $r['avg_days'] > 90 ? 'is-neg' : ($r['avg_days'] > 60 ? 'is-warn' : 'is-pos') }}">{{ number_format($r['avg_days'], 0) }}d</span></td>
                            <td class="num muted">{{ $r['oldest'] }}d</td>
                        </tr>
                    @empty
                        <tr><td colspan="10"><div class="ins-empty"><strong>No stock on hand</strong></div></td></tr>
                    @endforelse
                </tbody>
                @if($report->isNotEmpty())
                    <tfoot><tr><td>Total</td><td></td>@foreach($buckets as $b)<td class="num">{{ inr($totals[$b]) }}</td>@endforeach<td class="num">{{ inr($totalValue) }}</td><td class="num">{{ number_format($avgDays, 0) }}d</td><td></td></tr></tfoot>
                @endif
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
