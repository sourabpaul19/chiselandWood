@extends('layouts.portal')
@section('title', 'Orders · ' . setting('company_name'))

@section('content')
@php $S = \App\Models\RetailOrder::STATUSES; $T = \App\Models\RetailOrder::TONES; $dealer = $p->type === 'dealer'; @endphp
<x-ins.page :title="$dealer ? 'Orders & dispatches' : 'Quotations & orders'" :eyebrow="$p->label()" :printable="false"
            subtitle="Where each order is, what it is going on, and the tax invoice once it ships.">
    <x-slot:actions>@if($dealer)<a href="{{ route('partner.catalogue') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> New order</a>@endif</x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    @forelse($orders as $o)
        @php
            $steps = ['quotation' => 'Placed', 'confirmed' => 'Confirmed', 'dispatched' => 'Dispatched', 'delivered' => 'Delivered'];
            $keys = array_keys($steps); $at = array_search($o->status === 'installed' ? 'delivered' : $o->status, $keys, true);
            $stepDates = array_filter(['dispatched' => $o->dispatched_on, 'delivered' => $o->delivered_on]);
        @endphp
        <x-ins.panel>
            <div class="d-flex justify-content-between flex-wrap gap-2">
                <div><b style="font-size:15px">{{ $o->order_no }}</b> <span class="os-muted">{{ $o->order_date->format('d M Y') }}</span>
                    <div class="os-muted small">{{ $o->items->map(fn ($l) => (float) $l->quantity . ' × ' . $l->item?->name)->join(', ') }}</div></div>
                <div class="text-end"><b style="font-size:16px">{{ inr($o->grand_total) }}</b>
                    @if($o->isInvoiced())<div class="small {{ $o->balance() > 0.5 && $o->due_date?->isPast() ? 'ins-neg fw-semibold' : 'os-muted' }}">{{ $o->balance() > 0.5 ? inr($o->balance()) . ' due' . ($o->due_date ? ' by ' . $o->due_date->format('d M') : '') : 'Paid' }}</div>@endif</div>
            </div>
            @if($o->status === 'cancelled')
                <span class="os-pill is-muted mt-2">Cancelled</span>
            @else
                <div class="d-flex gap-1 flex-wrap mt-2">
                    @foreach($steps as $k => $l)<span class="os-pill {{ $at !== false && array_search($k, $keys, true) <= $at ? 'is-pos' : '' }}">{{ $l }}{{ isset($stepDates[$k]) ? ' · ' . $stepDates[$k]->format('d M') : '' }}</span>@endforeach
                </div>
            @endif
            <div class="d-flex justify-content-between align-items-center mt-2 small">
                <span class="os-muted">@if($o->vehicle_no)Vehicle {{ $o->vehicle_no }}@endif @if($o->lr_no)· LR {{ $o->lr_no }}@endif @if(!$dealer && $o->commission_amount > 0) Your commission {{ inr($o->commission_amount) }}{{ $o->isInvoiced() ? '' : ' once invoiced' }}@endif</span>
                @if($o->invoice_no)<a href="{{ route('partner.invoice', $o->id) }}" target="_blank" class="ins-btn ins-btn-sm"><i class="fa-solid fa-file-invoice"></i> Invoice {{ $o->invoice_no }}</a>@endif
            </div>
        </x-ins.panel>
    @empty
        <x-ins.panel><div class="ins-empty">No orders yet.</div></x-ins.panel>
    @endforelse
</x-ins.page>
@endsection
