@extends('layouts.client')
@section('title', 'Running bills')

@section('content')
@php
    $waiting = $bills->where('status', 'submitted');
    $label = ['submitted' => 'Needs your review', 'certified' => 'Certified', 'disputed' => 'Under review', 'invoiced' => 'Invoiced', 'partially_paid' => 'Part paid', 'paid' => 'Paid'];
@endphp
<x-ins.page title="Running bills" eyebrow="Your home" :printable="false"
            subtitle="Each running bill measures the work done since the last one. Check the measurement and certify it - we raise the GST invoice after that.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Waiting for you" :value="$waiting->count()" icon="fa-hourglass-half" :tone="$waiting->count() ? 'warn' : 'pos'"><span>{{ $waiting->count() ? inr($waiting->sum('net_receivable')) : 'all caught up' }}</span></x-ins.kpi>
        <x-ins.kpi label="Work certified" :value="inr_short($bills->whereNotIn('status', ['submitted', 'disputed'])->sum('gross_amount'))" icon="fa-stamp" tone="hero"><span>before GST</span></x-ins.kpi>
        <x-ins.kpi label="Retention held" :value="inr_short($bills->whereNotIn('status', ['submitted', 'disputed'])->sum('retention_amount'))" icon="fa-vault" tone="info"><span>returned after the defects period</span></x-ins.kpi>
    </div>
    <div style="display:grid;gap:12px">
        @forelse($bills as $b)
            <a href="{{ route('client.ra-bills.show', $b) }}" class="os-card text-reset text-decoration-none" style="padding:16px;{{ $b->status === 'submitted' ? 'border-left:4px solid var(--ins-warn)' : '' }}">
                <div class="d-flex justify-content-between flex-wrap gap-2">
                    <div><b>{{ $b->ra_no }}</b> · {{ $b->project?->name }}<div class="os-muted">Work up to {{ $b->period_to->format('d M Y') }}{{ $b->invoice ? ' · invoice ' . $b->invoice->invoice_no : '' }}</div></div>
                    <div class="text-end"><b>{{ inr($b->net_receivable) }}</b><div><span class="os-pill is-{{ \App\Models\ClientRaBill::TONES[$b->status] }}">{{ $label[$b->status] ?? $b->status }}</span></div></div>
                </div>
            </a>
        @empty
            <div class="ins-empty">No running bills yet.</div>
        @endforelse
    </div>
</x-ins.page>
@endsection
