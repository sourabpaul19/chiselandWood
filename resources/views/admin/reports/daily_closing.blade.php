@extends('layouts.admin')
@section('title', 'Daily stock closing')

@section('content')
@php
    $fmtQty = fn ($q) => rtrim(rtrim(number_format($q, 2), '0'), '.');
    $prevDay = $date->copy()->subDay()->toDateString();
    $nextDay = $date->copy()->addDay()->toDateString();
@endphp
<x-ins.page title="Daily stock closing" export="dc-table"
            :subtitle="'Opening stock, movements and closing stock for ' . $date->format('l, d F Y') . '.'">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 align-items-center no-print">
            <a class="ins-btn" href="{{ request()->fullUrlWithQuery(['date' => $prevDay]) }}" aria-label="Previous day"><i class="fa-solid fa-chevron-left"></i></a>
            <input type="date" name="date" value="{{ $date->toDateString() }}" class="ins-btn" style="font-weight:500" onchange="this.form.submit()" aria-label="Date">
            @if($date->lt(today()))
                <a class="ins-btn" href="{{ request()->fullUrlWithQuery(['date' => $nextDay]) }}" aria-label="Next day"><i class="fa-solid fa-chevron-right"></i></a>
            @endif
            @unless($date->isToday())<a class="ins-btn" href="{{ request()->fullUrlWithQuery(['date' => null]) }}">Today</a>@endunless
        </form>
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Closing stock value" :value="inr($closing->sum('value'))" icon="fa-boxes-stacked" tone="hero">
            <span>at average purchase cost</span>
        </x-ins.kpi>
        <x-ins.kpi label="Items moved" :value="$moved" icon="fa-right-left" tone="info">
            <span>of {{ $closing->count() }} items</span>
        </x-ins.kpi>
        <x-ins.kpi label="Units received" :value="$fmtQty($closing->sum('in'))" icon="fa-arrow-down" tone="pos" />
        <x-ins.kpi label="Units issued" :value="$fmtQty($closing->sum('out'))" icon="fa-arrow-up" tone="neg" />
    </div>

    <x-ins.panel title="Stock register" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="dc-table" data-export="daily-closing-{{ $date->toDateString() }}">
                <thead><tr><th>Item</th><th class="num">Opening</th><th class="num">Received</th><th class="num">Issued</th><th class="num">Closing</th><th class="num">Value</th></tr></thead>
                <tbody>
                    @foreach($closing as $r)
                        <tr style="{{ $r->in || $r->out ? 'background:#fffaf6' : '' }}">
                            <td class="name"><a href="{{ route('admin.reports.inventory.movement', $r->id) }}">{{ $r->name }}</a><small>{{ $r->sku }}</small></td>
                            <td class="num muted">{{ $fmtQty($r->opening) }}</td>
                            <td class="num {{ $r->in ? 'ins-pos strong' : 'muted' }}">{{ $r->in ? '+' . $fmtQty($r->in) : '–' }}</td>
                            <td class="num {{ $r->out ? 'ins-neg strong' : 'muted' }}">{{ $r->out ? '−' . $fmtQty($r->out) : '–' }}</td>
                            <td class="num strong">{{ $fmtQty($r->closing) }} <span class="muted">{{ $r->unit }}</span></td>
                            <td class="num">{{ inr($r->value) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><td>Total</td><td></td><td class="num">{{ $fmtQty($closing->sum('in')) }}</td><td class="num">{{ $fmtQty($closing->sum('out')) }}</td><td></td><td class="num">{{ inr($closing->sum('value')) }}</td></tr></tfoot>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
