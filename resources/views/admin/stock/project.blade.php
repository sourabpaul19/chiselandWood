@extends('layouts.admin')
@section('title', 'Material · ' . $project->name)

@section('content')
@php
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3), '0'), '.');
    $exceed = $rows->where('exceeds', true);
    $u = auth()->user();
@endphp
<x-ins.page :title="'Material consumption · ' . $project->name" eyebrow="Inventory" :printable="true" export="cons-table"
            subtitle="Issued, returned and wasted per item against the estimate's quantities and the allowed wastage.">
    <x-slot:actions>
        <a href="{{ route('admin.projects.show', $project) }}" class="ins-btn"><i class="fa-solid fa-diagram-project"></i> Project</a>
        @if($u->hasPermission('inventory.create'))
            <a href="{{ route('admin.stock.create', ['type' => 'return', 'project' => $project->id]) }}" class="ins-btn">Return to store</a>
            <a href="{{ route('admin.stock.create', ['type' => 'issue', 'project' => $project->id]) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-dolly"></i> Issue material</a>
        @endif
    </x-slot:actions>

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Material consumed" :value="inr_short($rows->sum('value'))" icon="fa-cubes" tone="hero"><span>issues − returns + wastage, at cost</span></x-ins.kpi>
        <x-ins.kpi label="Items over wastage limit" :value="$exceed->count()" icon="fa-triangle-exclamation" :tone="$exceed->count() ? 'neg' : 'pos'" />
        <x-ins.kpi label="Held at site store" :value="inr_short($siteStock->sum(fn ($s) => (float) $s->quantity * (float) $s->item?->purchase_price))" icon="fa-helmet-safety" tone="info"><span>{{ $siteStock->count() }} items</span></x-ins.kpi>
    </div>

    @foreach($exceed as $r)
        <div class="ins-note mb-2" style="border-left:4px solid var(--ins-neg)"><i class="fa-solid fa-triangle-exclamation" style="color:var(--ins-neg)"></i>
            <b>WASTAGE EXCEEDS LIMIT - {{ $r->item?->name }}:</b> allowed {{ $r->allowed_pct }}%, actual {{ $r->actual_pct }}% ({{ $fmt($r->net) }} used against {{ $fmt($r->planned) }} planned).</div>
    @endforeach

    <x-ins.panel :flush="true" title="By item">
        <div class="ins-table-wrap">
            <table class="ins-table" id="cons-table">
                <thead><tr><th>Item</th><th class="text-end">Planned</th><th class="text-end">Issued</th><th class="text-end">Returned</th><th class="text-end">Wasted</th><th class="text-end">Net used</th>
                    <th class="text-end">Allowed</th><th class="text-end">Actual over plan</th><th class="text-end">Value</th></tr></thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td><a href="{{ route('admin.stock.ledger', $r->item) }}" class="fw-semibold">{{ $r->item?->name }}</a></td>
                        <td class="text-end">{{ $r->planned !== null ? $fmt($r->planned) : '—' }}</td>
                        <td class="text-end">{{ $fmt($r->issued) }}</td>
                        <td class="text-end">{{ $r->returned ? $fmt($r->returned) : '—' }}</td>
                        <td class="text-end {{ $r->wasted ? 'ins-neg' : '' }}">{{ $r->wasted ? $fmt($r->wasted) : '—' }}</td>
                        <td class="text-end fw-semibold">{{ $fmt($r->net) }}</td>
                        <td class="text-end">{{ $r->allowed_pct !== null ? $r->allowed_pct . '%' : '—' }}</td>
                        <td class="text-end {{ $r->exceeds ? 'ins-neg fw-semibold' : '' }}">{{ $r->actual_pct !== null ? ($r->actual_pct > 0 ? '+' : '') . $r->actual_pct . '%' : '—' }}@if($r->exceeds) <span class="os-pill is-neg">Over limit</span>@endif</td>
                        <td class="text-end">{{ inr($r->value) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="ins-empty">No material issued to this project yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="os-muted px-3 py-2 mb-0">Planned = quantity in the approved estimate (procurement plan). “Actual over plan” is negative while work is still in progress.</p>
    </x-ins.panel>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Site store" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($siteStock as $s)
                <tr><td>{{ $s->item?->name }}<div class="os-muted">{{ $s->warehouse->name }}</div></td><td class="text-end">{{ $fmt($s->quantity) }} {{ $s->item?->unit?->short_name }}</td></tr>
            @empty
                <tr><td><div class="ins-empty">No stock held at a site store for this project.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Recent movements" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($moves as $mv)
                <tr><td><a href="{{ route('admin.stock.movement', $mv) }}">{{ $mv->movement_no }}</a> · {{ \App\Models\MaterialMovement::TYPES[$mv->type] }}<div class="os-muted">{{ $mv->movement_date->format('d M Y') }} · {{ $mv->items->count() }} items</div></td>
                    <td class="text-end">{{ inr($mv->total_value) }}</td></tr>
            @empty
                <tr><td><div class="ins-empty">None.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
