@extends('layouts.admin')
@section('title', 'Retail orders')

@section('content')
@php $S = \App\Models\RetailOrder::STATUSES; $T = \App\Models\RetailOrder::TONES; $C = \App\Models\RetailOrder::CHANNELS; @endphp
<x-ins.page title="Retail orders" eyebrow="Experience centre" export="ro-table"
            subtitle="Counter sales, dealer orders and architect quotations - from quotation to installation.">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 m-0">
            <select name="channel" class="form-select" onchange="this.form.submit()"><option value="">All channels</option>@foreach($C as $k => $l)<option value="{{ $k }}" @selected(request('channel') === $k)>{{ $l }}</option>@endforeach</select>
            <input type="hidden" name="status" value="{{ request('status') }}">
        </form>
        @if(auth()->user()->hasPermission('retail.create'))<a href="{{ route('admin.retail.pos') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-cash-register"></i> New sale</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="d-flex flex-wrap gap-1 mb-3">
        <a href="{{ route('admin.retail.orders', ['channel' => request('channel')]) }}" class="os-pill {{ request('status') ? '' : 'is-brand' }}">All</a>
        @foreach($S as $k => $l)<a href="{{ route('admin.retail.orders', ['status' => $k, 'channel' => request('channel')]) }}" class="os-pill {{ request('status') === $k ? 'is-brand' : '' }}">{{ $l }} · {{ $counts[$k] ?? 0 }}</a>@endforeach
    </div>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap"><table class="ins-table" id="ro-table">
            <thead><tr><th>Order</th><th>Customer</th><th>Channel</th><th>Date</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Invoice</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($orders as $o)
                <tr>
                    <td><a href="{{ route('admin.retail.orders.show', $o) }}" class="fw-semibold">{{ $o->order_no }}</a><div class="os-muted">{{ $o->salesperson?->name }}</div></td>
                    <td>{{ $o->customer_name }}<div class="os-muted">{{ $o->partner?->label() }}</div></td>
                    <td>{{ $C[$o->channel] }}{!! $o->on_credit ? ' <span class="os-pill is-info">credit</span>' : '' !!}</td>
                    <td class="text-nowrap">{{ $o->order_date->format('d M Y') }}</td>
                    <td class="text-end fw-semibold">{{ inr($o->grand_total) }}</td>
                    <td class="text-end {{ $o->isInvoiced() && $o->balance() > 0.5 ? ($o->due_date && $o->due_date->isPast() ? 'ins-neg fw-semibold' : 'ins-warn') : 'os-muted' }}">{{ $o->status === 'cancelled' ? '—' : inr($o->balance()) }}</td>
                    <td>{{ $o->invoice_no ?: '—' }}</td>
                    <td><span class="os-pill is-{{ $T[$o->status] }}">{{ $S[$o->status] }}</span></td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="ins-empty">No orders here.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-ins.panel>
    {{ $orders->links() }}
</x-ins.page>
@endsection
