@extends('layouts.admin')
@section('title', 'Receivables aging')

@section('content')
@php
    $total = array_sum($totals);
    $colors = ['0-30' => '#1a7f5a', '31-60' => '#d08a1f', '61-90' => '#c96a2b', '90+' => '#c23b33'];
    $labels = ['0-30' => 'Current (0–30 days)', '31-60' => '31–60 days', '61-90' => '61–90 days', '90+' => 'Over 90 days'];
@endphp
<x-ins.page title="Receivables aging" export="age-table"
            subtitle="Unpaid balances grouped by how long they've been outstanding. The older the debt, the harder it is to collect.">

    <div class="ins-grid ins-g-5">
        <x-ins.kpi label="Total outstanding" :value="inr($total)" icon="fa-hourglass-half" tone="hero">
            <span>Avg. age {{ number_format($weightedDays, 0) }} days (by value)</span>
        </x-ins.kpi>
        @foreach($totals as $b => $amt)
            <x-ins.kpi :label="$labels[$b]" :value="inr($amt)" icon="fa-circle"
                       :tone="['0-30' => 'pos', '31-60' => 'warn', '61-90' => 'warn', '90+' => 'neg'][$b]">
                <span>{{ $total > 0 ? number_format($amt / $total * 100, 0) : 0 }}% of total</span>
            </x-ins.kpi>
        @endforeach
    </div>

    <x-ins.panel title="Aging profile" class="mb-3">
        <div class="ins-buckets" style="height:18px" role="img" aria-label="Outstanding by age">
            @foreach($totals as $b => $amt)
                @if($total > 0 && $amt > 0)<span style="width:{{ $amt / $total * 100 }}%;background:{{ $colors[$b] }}" title="{{ $labels[$b] }}: {{ inr($amt) }}"></span>@endif
            @endforeach
        </div>
        <div class="ins-bucket-legend">
            @foreach($totals as $b => $amt)
                <div style="border-color:{{ $colors[$b] }}"><small>{{ $labels[$b] }}</small><strong>{{ inr($amt) }}</strong></div>
            @endforeach
        </div>
    </x-ins.panel>

    <div style="height:16px"></div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="By client" sub="Stacked by age" flush>
            <div class="ins-table-wrap">
                <table class="ins-table" id="age-table" data-export="receivables-aging">
                    <thead><tr><th>Client</th>@foreach($buckets as $b)<th class="num">{{ $b }} days</th>@endforeach<th class="num">Total</th><th style="min-width:150px">Profile</th></tr></thead>
                    <tbody>
                        @forelse($byClient as $c)
                            <tr>
                                <td class="strong">{{ $c['client'] }}</td>
                                @foreach($buckets as $b)
                                    <td class="num {{ $c[$b] > 0 ? '' : 'muted' }}" style="{{ $c[$b] > 0 && in_array($b, ['61-90', '90+']) ? 'color:var(--ins-neg);font-weight:650' : '' }}">{{ $c[$b] > 0 ? inr($c[$b]) : '–' }}</td>
                                @endforeach
                                <td class="num strong">{{ inr($c['total']) }}</td>
                                <td>
                                    <div class="ins-buckets" style="height:8px">
                                        @foreach($buckets as $b)
                                            @if($c[$b] > 0)<span style="width:{{ $c[$b] / $c['total'] * 100 }}%;background:{{ $colors[$b] }}"></span>@endif
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>Nothing outstanding</strong></div></td></tr>
                        @endforelse
                    </tbody>
                    @if($byClient->isNotEmpty())
                        <tfoot><tr><td>Total</td>@foreach($buckets as $b)<td class="num">{{ inr($totals[$b]) }}</td>@endforeach<td class="num">{{ inr($total) }}</td><td></td></tr></tfoot>
                    @endif
                </table>
            </div>
        </x-ins.panel>

        <x-ins.panel title="Oldest invoices" sub="Chase these first" flush>
            <ul class="ins-list">
                @forelse($open->take(6) as $r)
                    <li>
                        <span class="avatar" style="background:{{ $colors[$r->bucket] }}1f;color:{{ $colors[$r->bucket] }}">{{ $r->days }}d</span>
                        <div class="main">
                            <a href="{{ $r->type === 'service' ? route('admin.service-invoices.show', $r->id) : route('admin.invoices.show', $r->id) }}"><strong>{{ $r->client }}</strong></a>
                            <small>{{ $r->invoice_no }} · {{ \Carbon\Carbon::parse($r->invoice_date)->format('d M Y') }}</small>
                        </div>
                        <div class="end"><strong>{{ inr($r->due) }}</strong></div>
                    </li>
                @empty
                    <li><div class="main"><small>No open invoices.</small></div></li>
                @endforelse
            </ul>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
