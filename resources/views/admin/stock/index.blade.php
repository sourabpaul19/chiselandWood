@extends('layouts.admin')
@section('title', 'Stock by location')

@section('content')
@php
    $u = auth()->user();
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3), '0'), '.');
    $typeIcon = ['warehouse' => 'fa-warehouse', 'experience_centre' => 'fa-store', 'site' => 'fa-helmet-safety', 'factory' => 'fa-industry', 'transit' => 'fa-truck'];
@endphp
<x-ins.page title="Stock by location" eyebrow="Inventory" :printable="true" export="stock-table"
            subtitle="What is where - central warehouse, experience centre, site stores and transit - with reorder flags.">
    <x-slot:actions>
        <a href="{{ route('admin.stock.movements') }}" class="ins-btn"><i class="fa-solid fa-right-left"></i> Movements</a>
        @if($u->hasPermission('inventory.create'))
            <div class="dropdown">
                <button class="ins-btn ins-btn-primary" data-bs-toggle="dropdown"><i class="fa-solid fa-plus"></i> New movement</button>
                <div class="dropdown-menu dropdown-menu-end">
                    @foreach(\App\Models\MaterialMovement::TYPES as $k => $label)<a class="dropdown-item" href="{{ route('admin.stock.create', ['type' => $k]) }}">{{ $label }}</a>@endforeach
                </div>
            </div>
        @endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Stock value" :value="inr_short($stats['value'])" icon="fa-boxes-stacked" tone="hero"><span>at last purchase price</span></x-ins.kpi>
        <x-ins.kpi label="At or below reorder" :value="$stats['low']" icon="fa-arrow-down-short-wide" :tone="$stats['low'] ? 'warn' : 'pos'" :href="route('admin.stock.index', ['filter' => 'low'])" />
        <x-ins.kpi label="Sitting at sites" :value="inr_short($stats['at_sites'])" icon="fa-helmet-safety" tone="info"><span>site stores</span></x-ins.kpi>
        <x-ins.kpi label="Movements, 30 days" :value="$stats['moves_30']" icon="fa-right-left" />
    </div>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Item or SKU">
                <select name="filter" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All items</option><option value="low" @selected(request('filter') === 'low')>Reorder needed</option></select>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="stock-table">
                <thead><tr><th>Item</th>
                    @foreach($warehouses as $w)<th class="text-end" title="{{ $w->name }}"><i class="fa-solid {{ $typeIcon[$w->type] ?? 'fa-box' }} me-1"></i>{{ $w->code }}</th>@endforeach
                    <th class="text-end">Total</th><th class="text-end">Reorder at</th><th class="text-end">Value</th></tr></thead>
                <tbody>
                @forelse($items as $i)
                    @php $re = (float) ($i->reorder_point ?? $i->minimum_stock ?? 0); $low = (float) $i->stocks <= $re; @endphp
                    <tr>
                        <td><a href="{{ route('admin.stock.ledger', $i) }}" class="fw-semibold">{{ $i->name }}</a><div class="os-muted">{{ $i->sku }}</div></td>
                        @foreach($warehouses as $w)
                            @php $q = (float) ($qty[$i->id][$w->id] ?? 0); @endphp
                            <td class="text-end {{ $q == 0 ? 'os-muted' : '' }}">{{ $q == 0 ? '·' : $fmt($q) }}</td>
                        @endforeach
                        <td class="text-end fw-semibold {{ $low ? 'ins-neg' : '' }}">{{ $fmt($i->stocks) }} <span class="os-muted">{{ $i->unit?->short_name }}</span></td>
                        <td class="text-end">{{ $re ? $fmt($re) : '—' }}@if($low)<div><span class="os-pill is-neg">Reorder</span></div>@endif</td>
                        <td class="text-end">{{ inr((float) $i->stocks * (float) $i->purchase_price) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $warehouses->count() + 4 }}"><div class="ins-empty">No items.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <p class="ins-foot-note"><i class="fa-solid fa-circle-info"></i> Locations: @foreach($warehouses as $w){{ $w->code }} = {{ $w->name }}{{ !$loop->last ? ' · ' : '' }}@endforeach. Add locations under Setup → Companies, Branches &amp; Sites.</p>
</x-ins.page>
@endsection
