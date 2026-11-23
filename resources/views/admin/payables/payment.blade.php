@extends('layouts.admin')
@section('title', $p->payment_no)

@section('content')
<x-ins.page :title="$p->payment_no . ' · ' . inr($p->amount)" eyebrow="Supplier payments" :printable="true"
            :subtitle="$p->payment_date->format('d M Y') . ' · ' . $p->mode . ($p->reference ? ' ' . $p->reference : '') . ' · ' . $p->vendor?->displayName()">
    <x-slot:actions><a href="{{ route('admin.vendor-payments.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Payments</a>
        <a href="{{ route('admin.payables.vendor', $p->inventory_vendor_id) }}" class="ins-btn">Supplier statement</a></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <x-ins.panel title="Bills settled" :flush="true">
        <table class="ins-table">
            <thead><tr><th>Bill</th><th>Supplier invoice</th><th class="text-end">Paid now</th><th class="text-end">Balance after</th><th>Status</th></tr></thead>
            <tbody>@foreach($p->allocations as $a)
                <tr><td><a href="{{ route('admin.vendor-bills.show', $a->vendor_bill_id) }}">{{ $a->bill?->bill_no }}</a></td><td>{{ $a->bill?->vendor_invoice_no }}</td>
                    <td class="text-end fw-semibold">{{ inr($a->amount) }}</td><td class="text-end">{{ inr($a->bill?->balance() ?? 0) }}</td><td>{{ \App\Models\VendorBill::STATUSES[$a->bill?->status] ?? '' }}</td></tr>
            @endforeach</tbody>
        </table>
    </x-ins.panel>
    <p class="os-muted">Recorded by {{ $p->creator?->name }} on {{ $p->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}.{{ $p->notes ? ' ' . $p->notes : '' }}</p>
</x-ins.page>
@endsection
