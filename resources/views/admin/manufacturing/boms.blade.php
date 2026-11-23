@extends('layouts.admin')
@section('title', 'Bills of materials')

@section('content')
<x-ins.page title="Bills of materials" eyebrow="Factory" :printable="true" subtitle="What goes into each product, the labour, and what it costs to make - material + labour + overhead = manufacturing cost; then selling price and margin.">
    <x-slot:actions>
        <a href="{{ route('admin.production.index') }}" class="ins-btn"><i class="fa-solid fa-industry"></i> Production</a>
        @if(auth()->user()->hasPermission('manufacturing.create'))<a href="{{ route('admin.boms.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> BOM</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div style="display:grid;gap:12px">
        @forelse($boms as $b)
            @php $c = $costing[$b->id]; @endphp
            <x-ins.panel :title="$b->bom_no . ' · ' . $b->name" :sub="($b->product?->name ?? '') . ' · v' . $b->version . ' · ' . $c['hours'] . ' labour hours' . ($b->is_active ? '' : ' · inactive')">
                <x-slot:head>@if(auth()->user()->hasPermission('manufacturing.edit'))<a href="{{ route('admin.boms.edit', $b) }}" class="ins-btn">Edit</a>@endif</x-slot:head>
                <div class="ins-grid ins-g-main" style="align-items:start;margin:0">
                    <table class="table table-sm mb-0" style="font-size:12.5px">
                        <thead><tr><th>Material</th><th class="text-end">Qty (incl. scrap)</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>@foreach($c['lines'] as $l)<tr><td>{{ $l['item'] }}</td><td class="text-end">{{ $l['qty'] }}</td><td class="text-end">{{ inr($l['rate']) }}</td><td class="text-end">{{ inr($l['amount']) }}</td></tr>@endforeach
                        @foreach($b->operations as $o)<tr class="os-muted"><td>{{ $o->sequence }}. {{ $o->name }}{{ $o->workstation ? ' · ' . $o->workstation : '' }}</td><td class="text-end">{{ (float) $o->hours }} h</td><td class="text-end">{{ inr($o->rate_per_hour) }}/h</td><td class="text-end">{{ inr($o->hours * $o->rate_per_hour) }}</td></tr>@endforeach</tbody>
                    </table>
                    <table class="table table-sm mb-0">
                        <tr><td>Material</td><td class="text-end">{{ inr($c['material']) }}</td></tr>
                        <tr><td>Labour</td><td class="text-end">{{ inr($c['labour']) }}</td></tr>
                        <tr><td>Overhead {{ (float) $b->overhead_pct }}%</td><td class="text-end">{{ inr($c['overhead']) }}</td></tr>
                        <tr class="fw-bold"><td>Manufacturing cost</td><td class="text-end">{{ inr($c['cost']) }}</td></tr>
                        <tr><td>Selling price{{ $b->selling_price ? '' : ' (at ' . (float) $b->target_margin_pct . '% margin)' }}</td><td class="text-end">{{ inr($c['price']) }}</td></tr>
                        <tr class="{{ $c['margin_pct'] < $b->target_margin_pct ? 'ins-neg' : 'ins-pos' }} fw-semibold"><td>Margin</td><td class="text-end">{{ inr($c['margin']) }} · {{ $c['margin_pct'] }}%</td></tr>
                    </table>
                </div>
            </x-ins.panel>
        @empty
            <div class="ins-empty">No BOMs yet.</div>
        @endforelse
    </div>
</x-ins.page>
@endsection
