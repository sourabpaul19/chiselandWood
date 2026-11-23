@extends('layouts.admin')
@section('title', 'Supplier performance')

@section('content')
@php
    $deliv = $rows->sum('delivered');
    $onTime = $deliv ? round($rows->sum(fn ($r) => $r->on_time_pct !== null ? $r->delivered * $r->on_time_pct / 100 : 0) / $deliv * 100) : null;
@endphp
<x-ins.page title="Supplier performance" eyebrow="Reports · Supply chain" :period="$period" export="sup-perf"
            subtitle="What we buy from each supplier, whether they deliver on the promised date, and what we still owe them.">
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Ordered" :value="inr_short($rows->sum('ordered'))" icon="fa-cart-flatbed" tone="hero"><span>{{ $rows->sum('pos') }} purchase orders</span></x-ins.kpi>
        <x-ins.kpi label="On time" :value="$onTime !== null ? $onTime . '%' : '—'" icon="fa-truck-fast" :tone="($onTime ?? 100) >= 85 ? 'pos' : 'warn'"><span>{{ $deliv }} deliveries against the promised date</span></x-ins.kpi>
        <x-ins.kpi label="Owed to suppliers" :value="inr_short($rows->sum('outstanding'))" icon="fa-hourglass-half" tone="info"><span>{{ inr_short($rows->sum('overdue')) }} overdue</span></x-ins.kpi>
        <x-ins.kpi label="Open orders" :value="$rows->sum('open_pos')" icon="fa-boxes-packing" tone="warn"><span>{{ $rows->sum('mismatches') }} bills with match problems</span></x-ins.kpi>
    </div>
    <x-ins.panel :flush="true">
        <div class="ins-table-wrap"><table class="ins-table" id="sup-perf">
            <thead><tr><th>Supplier</th><th class="text-end">POs</th><th class="text-end">Ordered</th><th class="text-end">On time</th><th class="text-end">Avg delay</th><th class="text-end">Open POs</th><th class="text-end">Billed</th><th class="text-end">Owed</th><th class="text-end">Overdue</th></tr></thead>
            <tbody>
            @forelse($rows as $s)
                <tr>
                    <td><a href="{{ route('admin.inventory-vendors.show', $s->user_id) }}" class="fw-semibold">{{ $s->name }}</a>
                        <div class="os-muted">{{ $s->code }}{{ $s->grade ? ' · grade ' . $s->grade : '' }}</div></td>
                    <td class="text-end">{{ $s->pos }}</td><td class="text-end">{{ inr($s->ordered) }}</td>
                    <td class="text-end">@if($s->on_time_pct === null)<span class="os-muted">—</span>@else<span class="os-pill is-{{ $s->on_time_pct >= 85 ? 'pos' : ($s->on_time_pct >= 60 ? 'warn' : 'neg') }}">{{ $s->on_time_pct }}%</span><div class="os-muted small">{{ $s->delivered }} deliveries</div>@endif</td>
                    <td class="text-end">{{ $s->avg_delay ? $s->avg_delay . ' days' : '—' }}</td><td class="text-end">{{ $s->open_pos ?: '—' }}</td>
                    <td class="text-end">{{ inr($s->billed) }}</td><td class="text-end fw-semibold">{{ inr($s->outstanding) }}</td>
                    <td class="text-end {{ $s->overdue > 0.5 ? 'ins-neg fw-semibold' : 'os-muted' }}">{{ inr($s->overdue) }}</td>
                </tr>
            @empty
                <tr><td colspan="9"><div class="ins-empty">No suppliers yet.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-ins.panel>
    <p class="os-muted small">On time = the first goods receipt on or before the PO's expected delivery date. Owed = booked bills less payments, after TDS.</p>
</x-ins.page>
@endsection
