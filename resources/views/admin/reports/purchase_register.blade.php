@extends('layouts.admin')
@section('title', 'Purchase register')

@section('content')
@php $sum = fn ($k) => (float) $rows->sum($k); @endphp
<x-ins.page title="Purchase register" eyebrow="Reports · GST" :period="$period" export="pur-reg"
            subtitle="Every booked supplier bill by invoice date: taxable value, input GST you can claim, and TDS deducted. Drafts and rejected bills are left out.">
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Purchases (taxable + freight)" :value="inr_short($sum('taxable_amount') + $sum('freight'))" icon="fa-cart-flatbed" tone="hero"><span>{{ $rows->count() }} bills</span></x-ins.kpi>
        <x-ins.kpi label="Input GST" :value="inr_short($sum('cgst') + $sum('sgst') + $sum('igst'))" icon="fa-building-columns" tone="pos"><span>IGST {{ inr_short($sum('igst')) }}</span></x-ins.kpi>
        <x-ins.kpi label="TDS deducted" :value="inr_short($sum('tds_amount'))" icon="fa-percent" tone="info"><span>to deposit with the government</span></x-ins.kpi>
        <x-ins.kpi label="Still to pay" :value="inr_short($sum('net_payable') - $sum('paid_amount'))" icon="fa-hourglass-half" tone="warn"><span>{{ $rows->where('match_status', 'mismatch')->count() }} with match problems</span></x-ins.kpi>
    </div>
    <x-ins.panel :flush="true">
        <div class="ins-table-wrap"><table class="ins-table" id="pur-reg">
            <thead><tr><th>Their invoice date</th><th>Bill</th><th>Supplier</th><th>GSTIN</th><th>PO · project</th><th class="text-end">Taxable</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th class="text-end">TDS</th><th class="text-end">Total</th><th class="text-end">Unpaid</th></tr></thead>
            <tbody>
            @forelse($rows as $b)
                <tr>
                    <td class="text-nowrap">{{ \Carbon\Carbon::parse($b->vendor_invoice_date)->format('d M Y') }}</td>
                    <td><a href="{{ route('admin.vendor-bills.show', $b->id) }}" class="fw-semibold">{{ $b->bill_no }}</a><div class="os-muted">{{ $b->vendor_invoice_no }}</div></td>
                    <td>{{ $b->supplier }}@if($b->match_status === 'mismatch') <span class="os-pill is-neg">mismatch</span>@endif</td><td class="os-muted">{{ $b->gstin ?: '—' }}</td>
                    <td>{{ $b->po_number ?: '—' }}<div class="os-muted">{{ $b->project }}</div></td>
                    <td class="text-end">{{ inr($b->taxable_amount + $b->freight) }}</td><td class="text-end">{{ inr($b->cgst) }}</td><td class="text-end">{{ inr($b->sgst) }}</td><td class="text-end">{{ inr($b->igst) }}</td>
                    <td class="text-end">{{ inr($b->tds_amount) }}</td><td class="text-end fw-semibold">{{ inr($b->total) }}</td>
                    <td class="text-end {{ $b->net_payable - $b->paid_amount > 0.5 ? 'ins-warn' : 'os-muted' }}">{{ inr($b->net_payable - $b->paid_amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="12"><div class="ins-empty">No supplier bills in this period.</div></td></tr>
            @endforelse
            </tbody>
            @if($rows->isNotEmpty())
            <tfoot><tr class="fw-semibold"><td colspan="5">Total</td><td class="text-end">{{ inr($sum('taxable_amount') + $sum('freight')) }}</td><td class="text-end">{{ inr($sum('cgst')) }}</td><td class="text-end">{{ inr($sum('sgst')) }}</td><td class="text-end">{{ inr($sum('igst')) }}</td><td class="text-end">{{ inr($sum('tds_amount')) }}</td><td class="text-end">{{ inr($sum('total')) }}</td><td class="text-end">{{ inr($sum('net_payable') - $sum('paid_amount')) }}</td></tr></tfoot>
            @endif
        </table></div>
    </x-ins.panel>
</x-ins.page>
@endsection
