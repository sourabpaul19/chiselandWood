@extends('layouts.admin')
@section('title', $bill->bill_no)

@section('content')
@php
    $u = auth()->user();
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3), '0'), '.');
    $mTone = ['matched' => 'approved', 'mismatch' => 'rejected', 'not_applicable' => 'none'];
@endphp
<x-ins.page :title="$bill->bill_no . ' · ' . $bill->vendor?->displayName()" eyebrow="Supplier bills" :printable="true"
            :subtitle="'Supplier invoice ' . $bill->vendor_invoice_no . ' dated ' . $bill->vendor_invoice_date->format('d M Y') . ($bill->purchaseOrder ? ' · ' . $bill->purchaseOrder->po_number : '') . ($bill->project ? ' · ' . $bill->project->name : '')">
    <x-slot:actions>
        <a href="{{ route('admin.vendor-bills.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Bills</a>
        <a href="{{ route('admin.payables.vendor', $bill->inventory_vendor_id) }}" class="ins-btn">Supplier statement</a>
        @if(in_array($bill->status, ['draft', 'rejected']) && $u->hasPermission('payables.edit'))<a href="{{ route('admin.vendor-bills.edit', $bill) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
        @if($bill->isPayable() && $u->hasPermission('payables.create'))<a href="{{ route('admin.vendor-payments.create', ['vendor' => $bill->inventory_vendor_id, 'bill' => $bill->id]) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-money-bill-transfer"></i> Pay</a>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Bill total" :value="inr_short($bill->total)" icon="fa-file-invoice-dollar" tone="hero"><span>taxable {{ inr($bill->taxable_amount) }}</span></x-ins.kpi>
        <x-ins.kpi label="Net payable" :value="inr_short($bill->net_payable)" icon="fa-hand-holding-dollar" tone="info"><span>{{ (float) $bill->tds_amount ? 'after ' . inr($bill->tds_amount) . ' TDS (' . (float) $bill->tds_rate . '%)' : 'no TDS' }}</span></x-ins.kpi>
        <x-ins.kpi label="Balance" :value="inr_short($bill->balance())" icon="fa-scale-balanced" :tone="$bill->isOverdue() ? 'neg' : null"><span>paid {{ inr($bill->paid_amount) }}</span></x-ins.kpi>
        <x-ins.kpi label="Due" :value="$bill->due_date?->format('d M Y') ?? '—'" icon="fa-calendar" :tone="$bill->isOverdue() ? 'neg' : null"><span>{{ \App\Models\VendorBill::STATUSES[$bill->status] }}</span></x-ins.kpi>
    </div>

    {{-- Three-way match --}}
    <div class="os-approval is-{{ $mTone[$bill->match_status] }} mb-3">
        <div class="os-approval-head"><div>
            <div class="os-approval-kicker"><i class="fa-solid fa-code-compare"></i> Three-way match - PO vs GRN vs invoice</div>
            <div class="os-approval-state">{{ ['matched' => 'Everything matches', 'mismatch' => 'Differences found', 'not_applicable' => 'No PO linked - not matched'][$bill->match_status] }}</div>
            @if($bill->mismatch_reason)<div class="os-step-comment">Accepted because: “{{ $bill->mismatch_reason }}”</div>@endif
        </div></div>
        @if($bill->match_report)
            <div class="ins-table-wrap mt-2">
                <table class="ins-table">
                    <thead><tr><th>Line</th><th class="text-end">PO qty</th><th class="text-end">Received</th><th class="text-end">Billed before</th><th class="text-end">This bill</th><th class="text-end">PO rate</th><th class="text-end">Billed rate</th><th>Result</th></tr></thead>
                    <tbody>
                    @foreach($bill->match_report as $l)
                        <tr>
                            <td>{{ $l['description'] }}</td>
                            <td class="text-end">{{ isset($l['ordered']) ? $fmt($l['ordered']) : '—' }}</td>
                            <td class="text-end">{{ isset($l['received']) ? $fmt($l['received']) : '—' }}</td>
                            <td class="text-end">{{ isset($l['billed_before']) ? $fmt($l['billed_before']) : '—' }}</td>
                            <td class="text-end fw-semibold">{{ $fmt($l['billed']) }}</td>
                            <td class="text-end">{{ isset($l['po_rate']) ? inr($l['po_rate']) : '—' }}</td>
                            <td class="text-end">{{ inr($l['rate']) }}</td>
                            <td>@forelse($l['issues'] as $iss)<div class="ins-neg"><i class="fa-solid fa-triangle-exclamation"></i> {{ $iss }}</div>@empty<span class="os-pill is-pos">OK</span>@endforelse</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @include('partials.approval-box', [
        'approval' => $approval, 'canDecide' => $canDecide,
        'submitRoute' => in_array($bill->status, ['draft', 'rejected']) && $u->hasPermission('payables.edit') ? route('admin.vendor-bills.submit', $bill) : null,
        'submitLabel' => 'Send for approval',
    ])

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Lines" :flush="true">
            <table class="ins-table">
                <thead><tr><th>Description</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">GST</th><th class="text-end">Amount</th></tr></thead>
                <tbody>@foreach($bill->items as $it)<tr><td>{{ $it->description }}</td><td class="text-end">{{ $fmt($it->quantity) }}</td><td class="text-end">{{ inr($it->rate) }}</td><td class="text-end">{{ (float) $it->gst_rate }}%</td><td class="text-end">{{ inr($it->amount) }}</td></tr>@endforeach</tbody>
                <tfoot>
                    <tr><td colspan="4" class="text-end os-muted">Taxable</td><td class="text-end">{{ inr($bill->taxable_amount) }}</td></tr>
                    <tr><td colspan="4" class="text-end os-muted">{{ (float) $bill->igst ? 'IGST' : 'CGST + SGST' }}</td><td class="text-end">{{ inr((float) $bill->cgst + (float) $bill->sgst + (float) $bill->igst) }}</td></tr>
                    @if((float) $bill->freight)<tr><td colspan="4" class="text-end os-muted">Freight</td><td class="text-end">{{ inr($bill->freight) }}</td></tr>@endif
                    <tr class="fw-semibold"><td colspan="4" class="text-end">Total</td><td class="text-end">{{ inr($bill->total) }}</td></tr>
                    @if((float) $bill->tds_amount)<tr><td colspan="4" class="text-end os-muted">Less TDS {{ (float) $bill->tds_rate }}%</td><td class="text-end">− {{ inr($bill->tds_amount) }}</td></tr>@endif
                </tfoot>
            </table>
        </x-ins.panel>
        <div style="display:grid;gap:16px">
            <x-ins.panel title="Payments">
                @forelse($bill->allocations as $a)
                    <a href="{{ route('admin.vendor-payments.show', $a->vendor_payment_id) }}" class="d-flex justify-content-between py-2 text-decoration-none" style="border-bottom:1px solid var(--ins-line);color:var(--ins-ink)">
                        <span>{{ $a->payment->payment_no }} · {{ $a->payment->payment_date->format('d M Y') }}<div class="os-muted">{{ $a->payment->mode }} {{ $a->payment->reference }}</div></span><b>{{ inr($a->amount) }}</b></a>
                @empty
                    <p class="os-muted mb-0">{{ $bill->isPayable() ? 'Approved - not paid yet.' : 'Bills are paid after approval.' }}</p>
                @endforelse
            </x-ins.panel>
            <x-ins.panel title="Details">
                <dl class="os-kv">
                    <dt>Entered by</dt><dd>{{ $bill->creator?->name }} · {{ $bill->created_at->format('d M Y') }}</dd>
                    @if($bill->purchaseOrder)<dt>PO</dt><dd><a href="{{ route('admin.purchase-orders.show', $bill->purchase_order_id) }}">{{ $bill->purchaseOrder->po_number }}</a> · {{ $bill->purchaseOrder->receipts->count() }} GRN(s)</dd>@endif
                    @if($bill->notes)<dt>Notes</dt><dd>{{ $bill->notes }}</dd>@endif
                    <dt>Document</dt><dd>{{ $bill->document_path ? 'Attached' : 'Not attached' }}</dd>
                </dl>
                @if((float) $bill->paid_amount == 0 && !in_array($bill->status, ['cancelled', 'paid']) && $u->hasPermission('payables.approve'))
                    <form method="POST" action="{{ route('admin.vendor-bills.cancel', $bill) }}" class="mt-3" onsubmit="return confirm('Cancel {{ $bill->bill_no }}?')">@csrf<button class="ins-btn os-btn-danger">Cancel bill</button></form>
                @endif
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
