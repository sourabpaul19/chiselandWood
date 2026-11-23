@extends('layouts.admin')
@section('title', 'Low stock & reorder')

@section('content')
@php
    $fmtQty = fn ($q) => rtrim(rtrim(number_format($q, 2), '0'), '.');
    $out = $items->where('stocks', '<=', 0)->count();
@endphp
<x-ins.page title="Low stock & reorder list" export="ls-table"
            subtitle="Items at or below their minimum stock. Suggested quantities top each item back up to twice its minimum.">
    <x-slot:actions>
        <a href="{{ route('admin.purchase-orders.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-cart-plus"></i> Create purchase order</a>
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Items to reorder" :value="$items->count()" icon="fa-triangle-exclamation" :tone="$items->count() ? 'warn' : 'pos'">
            <span>of {{ $totalItems }} active items</span>
        </x-ins.kpi>
        <x-ins.kpi label="Out of stock" :value="$out" icon="fa-ban" :tone="$out ? 'neg' : 'pos'" />
        <x-ins.kpi label="Estimated reorder cost" :value="inr($items->sum('reorder_value'))" icon="fa-cart-shopping" tone="hero">
            <span>at last purchase price</span>
        </x-ins.kpi>
        <x-ins.kpi label="Suppliers to contact" :value="$items->pluck('vendor')->filter()->unique()->count()" icon="fa-truck" tone="info" />
    </div>

    <x-ins.panel title="Reorder list" flush>
        @if($items->isEmpty())
            <div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>Stock levels are healthy</strong>Every item is above its minimum.</div>
        @else
            <div class="ins-table-wrap">
                <table class="ins-table" id="ls-table" data-export="reorder-list">
                    <thead><tr><th>Item</th><th class="num">On hand</th><th class="num">Minimum</th><th style="min-width:150px">Cover</th><th class="num">Suggested order</th><th class="num">Est. cost</th><th>Usual supplier</th></tr></thead>
                    <tbody>
                        @foreach($items as $r)
                            <tr>
                                <td class="name"><a href="{{ route('admin.reports.inventory.movement', $r->id) }}">{{ $r->name }}</a><small>{{ $r->sku }}</small></td>
                                <td class="num strong {{ $r->stocks <= 0 ? 'ins-neg' : 'ins-warn' }}">{{ $fmtQty($r->stocks) }} <span class="muted">{{ $r->unit }}</span></td>
                                <td class="num muted">{{ $r->minimum_stock }}</td>
                                <td>
                                    <div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill {{ $r->cover < 50 ? 'is-neg' : 'is-warn' }}" style="width:{{ min(100, $r->cover) }}%"></div></div>
                                    <span class="ins-bar-val">{{ number_format($r->cover, 0) }}%</span></div>
                                </td>
                                <td class="num strong">{{ $r->reorder }} <span class="muted">{{ $r->unit }}</span></td>
                                <td class="num">{{ inr($r->reorder_value) }}</td>
                                <td>{{ $r->vendor ?: '–' }}@if($r->vendor_phone)<br><small class="muted">{{ $r->vendor_phone }}</small>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td>Total</td><td></td><td></td><td></td><td></td><td class="num">{{ inr($items->sum('reorder_value')) }}</td><td></td></tr></tfoot>
                </table>
            </div>
        @endif
    </x-ins.panel>
</x-ins.page>
@endsection
