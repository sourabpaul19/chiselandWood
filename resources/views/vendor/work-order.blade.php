@extends('layouts.vendor')
@section('title', $wo->wo_no)

@section('content')
@php
    $tone = ['submitted' => 'warn', 'site_verified' => 'warn', 'certified' => 'warn', 'pm_approved' => 'info', 'accounts_verified' => 'info', 'partially_paid' => 'info', 'paid' => 'pos', 'rejected' => 'neg'];
    $inFlight = $wo->raBills->whereIn('status', ['submitted', 'site_verified', 'certified', 'pm_approved'])->first();
@endphp
<x-ins.page :title="$wo->wo_no . ' · ' . $wo->title" :eyebrow="$wo->project?->name" :printable="true"
            :subtitle="'Value ' . inr($wo->value) . ' + ' . (float) $wo->gst_rate . '% GST · advance ' . (float) $wo->advance_pct . '% · retention ' . (float) $wo->retention_pct . '% · TDS ' . (float) $wo->tds_rate . '%' . ($wo->payment_terms ? ' · ' . $wo->payment_terms : '')">
    <x-slot:actions><a href="{{ route('vendor.work-orders') }}" class="ins-btn">All work orders</a></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-warning">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <x-ins.panel title="Your bills" :flush="true">
        <table class="ins-table"><thead><tr><th>Bill</th><th>Period to</th><th class="text-end">Claimed</th><th class="text-end">Certified</th><th class="text-end">Net payable</th><th class="text-end">Paid</th><th>Status</th></tr></thead><tbody>
        @forelse($wo->raBills as $b)
            <tr><td class="fw-semibold">{{ $b->ra_no }}</td><td>{{ $b->period_to?->format('d M Y') }}</td>
                <td class="text-end">{{ inr($b->items->sum(fn ($i) => $i->claimed_qty * $i->rate)) }}</td>
                <td class="text-end">{{ inr($b->gross_amount) }}</td><td class="text-end fw-semibold">{{ inr($b->net_payable) }}</td>
                <td class="text-end">{{ inr($b->paid_amount) }}@foreach($b->payments as $p)<div class="os-muted" style="font-size:11px">{{ $p->payment_date->format('d M') }} · {{ $p->mode }} {{ $p->reference }}</div>@endforeach</td>
                <td><span class="os-pill is-{{ $tone[$b->status] ?? 'muted' }}">{{ \App\Models\RaBill::STATUSES[$b->status] }}</span>@if($b->rejection_reason)<div class="ins-neg" style="font-size:12px">{{ $b->rejection_reason }}</div>@endif</td></tr>
        @empty
            <tr><td colspan="7"><div class="ins-empty">No bills yet.</div></td></tr>
        @endforelse
        </tbody></table>
    </x-ins.panel>

    @if($wo->status === 'approved')
        @if($inFlight)
            <div class="alert alert-info">{{ $inFlight->ra_no }} is being processed ({{ strtolower(\App\Models\RaBill::STATUSES[$inFlight->status]) }}). You can claim the next bill once it is approved or rejected.</div>
        @else
            <x-ins.panel title="Claim the next RA bill" sub="Enter what you executed since your last bill. The site team verifies and certifies the quantities.">
                <form method="POST" action="{{ route('vendor.work-orders.claim', $wo) }}">@csrf
                    <div class="row g-3 mb-3">
                        <div class="col-md-3"><label class="form-label">Period from</label><input type="date" name="period_from" class="form-control" value="{{ $wo->raBills->max('period_to') ? $wo->raBills->max('period_to')->copy()->addDay()->toDateString() : $wo->start_date?->toDateString() }}"></div>
                        <div class="col-md-3"><label class="form-label">Period to *</label><input type="date" name="period_to" class="form-control" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}"></div>
                    </div>
                    @include('admin.subcontract._qty-table', ['wo' => $wo, 'certified' => $certified])
                    <div class="text-end mt-3"><button class="ins-btn ins-btn-primary"><i class="fa-solid fa-paper-plane"></i> Submit bill</button></div>
                </form>
            </x-ins.panel>
        @endif
    @else
        <x-ins.panel title="Rates" :flush="true">@include('admin.subcontract._qty-table', ['wo' => $wo, 'certified' => $certified])</x-ins.panel>
    @endif
</x-ins.page>
@endsection
