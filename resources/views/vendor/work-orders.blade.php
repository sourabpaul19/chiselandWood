@extends('layouts.vendor')
@section('title', 'Work orders & bills')

@section('content')
<x-ins.page title="Work orders & bills" eyebrow="Your contracts" :printable="false" subtitle="Work orders issued to you, what has been certified and paid, and where each bill is.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Contract value" :value="inr_short($orders->sum('value'))" icon="fa-file-contract" tone="hero"><span>{{ $orders->count() }} work orders</span></x-ins.kpi>
        <x-ins.kpi label="Paid to you" :value="inr_short($orders->flatMap->raBills->sum('paid_amount'))" icon="fa-indian-rupee-sign" tone="pos" />
        <x-ins.kpi label="Bills in process" :value="$orders->flatMap->raBills->whereIn('status', ['submitted', 'site_verified', 'certified', 'pm_approved', 'accounts_verified', 'partially_paid'])->count()" icon="fa-hourglass-half" tone="warn" />
    </div>
    <div style="display:grid;gap:12px">
        @forelse($orders as $w)
            @php $cert = $w->certifiedValue(); $pct = (float) $w->value ? min(100, round($cert / $w->value * 100)) : 0; $last = $w->raBills->last(); @endphp
            <a href="{{ route('vendor.work-orders.show', $w) }}" class="os-card text-reset text-decoration-none" style="padding:16px">
                <div class="d-flex justify-content-between flex-wrap gap-2">
                    <div><b>{{ $w->wo_no }}</b> · {{ $w->title }}<div class="os-muted">{{ $w->project?->name }} · {{ $w->start_date?->format('d M') }} - {{ $w->end_date?->format('d M Y') }}</div></div>
                    <div class="text-end"><b>{{ inr($w->value) }}</b><div class="os-muted">{{ $w->status === 'completed' ? 'Completed' : 'In progress' }}</div></div>
                </div>
                <div class="progress mt-2" style="height:6px"><div class="progress-bar" style="width:{{ $pct }}%"></div></div>
                <div class="os-muted mt-1">{{ $pct }}% certified · {{ $w->raBills->count() }} bills{{ $last ? ' · last: ' . $last->ra_no . ' ' . strtolower(\App\Models\RaBill::STATUSES[$last->status]) : '' }}</div>
            </a>
        @empty
            <div class="ins-empty">No work orders have been issued to you yet.</div>
        @endforelse
    </div>
</x-ins.page>
@endsection
