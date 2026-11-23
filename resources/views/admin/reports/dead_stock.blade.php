@extends('layouts.admin')
@section('title', 'Dead stock')

@section('content')
@php
    $fmtQty = fn ($q) => rtrim(rtrim(number_format($q, 2), '0'), '.');
    $tied = $dead->sum('value');
@endphp
<x-ins.page title="Dead stock" export="ds-table"
            subtitle="Items in stock that haven't sold in the last {{ $days }} days - money tied up on the shelf.">
    <x-slot:actions>
        <div class="ins-chips no-print">
            @foreach([30, 60, 90, 180] as $d)
                <a href="{{ request()->fullUrlWithQuery(['days' => $d]) }}" class="ins-chip {{ $days === $d ? 'is-active' : '' }}">{{ $d }} days</a>
            @endforeach
        </div>
    </x-slot:actions>

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Idle items" :value="$dead->count()" icon="fa-box-archive" :tone="$dead->count() ? 'warn' : 'pos'">
            <span>no sale in {{ $days }}+ days</span>
        </x-ins.kpi>
        <x-ins.kpi label="Cash tied up" :value="inr($tied)" icon="fa-lock" tone="hero">
            <span>at FIFO cost</span>
        </x-ins.kpi>
        <x-ins.kpi label="Share of stock value" :value="$stockValue > 0 ? number_format($tied / $stockValue * 100, 1) . '%' : '–'" icon="fa-chart-pie"
                   :tone="$stockValue > 0 && $tied / $stockValue > 0.25 ? 'neg' : 'info'" />
    </div>

    <x-ins.panel title="Idle items" sub="Consider a promotion, bundling into projects, or returning to the vendor" flush>
        @if($dead->isEmpty())
            <div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>No dead stock</strong>Everything in stock has sold within {{ $days }} days.</div>
        @else
            <div class="ins-table-wrap">
                <table class="ins-table" id="ds-table" data-export="dead-stock-{{ $days }}d">
                    <thead><tr><th>Item</th><th class="num">On hand</th><th class="num">Value at cost</th><th>Last sold</th><th class="num">Days idle</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($dead as $r)
                            <tr>
                                <td class="name"><a href="{{ route('admin.reports.inventory.movement', $r->id) }}">{{ $r->name }}</a><small>{{ $r->sku }}</small></td>
                                <td class="num">{{ $fmtQty($r->stocks) }} <span class="muted">{{ $r->unit }}</span></td>
                                <td class="num strong">{{ inr($r->value) }}</td>
                                <td class="muted">{{ $r->last_sale ? \Carbon\Carbon::parse($r->last_sale)->format('d M Y') : 'Never sold' }}</td>
                                <td class="num strong">{{ $r->idle_days ?? '–' }}</td>
                                <td><span class="ins-pill {{ ($r->idle_days ?? 0) > 180 ? 'is-neg' : 'is-warn' }}">{{ ($r->idle_days ?? 0) > 180 ? 'Obsolete risk' : 'Slow mover' }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td>Total</td><td></td><td class="num">{{ inr($tied) }}</td><td></td><td></td><td></td></tr></tfoot>
                </table>
            </div>
        @endif
    </x-ins.panel>
</x-ins.page>
@endsection
