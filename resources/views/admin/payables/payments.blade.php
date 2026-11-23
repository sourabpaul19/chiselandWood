@extends('layouts.admin')
@section('title', 'Supplier payments')

@section('content')
<x-ins.page title="Supplier payments" eyebrow="Payables" :printable="false" export="pay-table" subtitle="Money paid to suppliers and the bills each payment settled.">
    <x-slot:actions>
        <a href="{{ route('admin.vendor-bills.index') }}" class="ins-btn"><i class="fa-solid fa-file-invoice-dollar"></i> Bills</a>
        @if(auth()->user()->hasPermission('payables.create'))<a href="{{ route('admin.vendor-payments.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Record payment</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <div class="ins-grid ins-g-3"><x-ins.kpi label="Paid in 30 days" :value="inr_short($total30)" icon="fa-money-bill-transfer" tone="hero" /></div>
    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="pay-table">
                <thead><tr><th>Payment</th><th>Date</th><th>Supplier</th><th>Mode</th><th>Bills settled</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                @forelse($payments as $p)
                    <tr>
                        <td><a href="{{ route('admin.vendor-payments.show', $p) }}" class="fw-semibold">{{ $p->payment_no }}</a></td>
                        <td>{{ $p->payment_date->format('d M Y') }}</td>
                        <td><a href="{{ route('admin.payables.vendor', $p->inventory_vendor_id) }}">{{ $p->vendor?->displayName() }}</a></td>
                        <td>{{ $p->mode }}<div class="os-muted">{{ $p->reference }}</div></td>
                        <td>{{ $p->allocations->map(fn ($a) => $a->bill?->bill_no)->implode(', ') }}</td>
                        <td class="text-end fw-semibold">{{ inr($p->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="ins-empty">No payments recorded.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $payments->links() }}</div>
</x-ins.page>
@endsection
