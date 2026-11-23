@extends('layouts.admin')

@section('content')

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>Purchase Order #{{ $po->po_number }}</h4>
        <div class="action_area d-flex gap-2">
            @if(in_array($po->status, ['approved', 'partially_received', 'received']) && auth()->user()->hasPermission('purchase.create'))
                <a href="{{ route('admin.purchase-receipts.create') }}" class="btn">Receive goods (GRN)</a>
            @endif
            @if(in_array($po->status, ['partially_received', 'received']) && auth()->user()->hasPermission('payables.create'))
                <a href="{{ route('admin.vendor-bills.create', ['po' => $po->id]) }}" class="btn btn-theme">Enter supplier bill</a>
            @endif
        </div>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Dashboard</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.purchase-orders.index') }}">Purchase Orders</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $po->po_number }}</li>
        </ol>
    </nav>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

@include('partials.approval-box', [
    'approval' => $approval,
    'canDecide' => $canDecide,
    'submitRoute' => $po->status === 'draft' ? route('admin.purchase-orders.submit', $po->id) : null,
    'submitLabel' => $approval ? 'Send for approval again' : 'Send for approval',
])

<div class="postbox mb-3">
    <div class="postbox_body">
        <div class="row">
            <div class="col-md-4">
                <strong>PO Number:</strong><br>
                {{ $po->po_number }}
            </div>
            <div class="col-md-4">
                <strong>Supplier:</strong><br>
                {{ $po->vendor->user->name ?? '-' }}
            </div>
            <div class="col-md-4">
                <strong>Status:</strong><br>
                {{ ucwords(str_replace('_', ' ', $po->status)) }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Order Date:</strong><br>
                {{ \Carbon\Carbon::parse($po->order_date)->format('d-m-Y') }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Expected Delivery:</strong><br>
                {{ $po->expected_delivery_date ? \Carbon\Carbon::parse($po->expected_delivery_date)->format('d-m-Y') : '-' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>GST Type:</strong><br>
                {{ $po->gst_type == 'cgst_sgst' ? 'CGST + SGST' : 'IGST' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Deliver to:</strong><br>
                {{ $po->warehouse?->name ?? '-' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Payment terms / warranty:</strong><br>
                {{ $po->payment_terms ?: '-' }}{{ $po->warranty ? ' · ' . $po->warranty : '' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Source:</strong><br>
                @if($po->indent)<a href="{{ route('admin.indents.show', $po->indent) }}">{{ $po->indent->indent_no }}</a>@endif
                @if($po->rfq) · <a href="{{ route('admin.rfqs.show', $po->rfq) }}">{{ $po->rfq->rfq_no }}</a>@endif
                @if(!$po->indent && !$po->rfq) Direct PO @endif
            </div>
            <div class="col-md-4 mt-3">
                <strong>Project:</strong><br>
                {{ $po->project?->name ?? 'Not linked (stock / overhead)' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>WBS line:</strong><br>
                {{ $po->wbs?->label() ?? '-' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Cost code:</strong><br>
                {{ $po->costCode?->label() ?? '-' }}
            </div>
            @if($po->notes)
                <div class="col-md-12 mt-3">
                    <strong>Notes:</strong><br>
                    {{ $po->notes }}
                </div>
            @endif
        </div>
    </div>
</div>

<table class="data_table">
    <thead>
        <tr>
            <th>#</th>
            <th>Item</th>
            <th>HSN</th>
            <th>Ordered</th>
            <th>Received</th>
            <th>Rate (incl. GST)</th>
            <th>GST %</th>
            <th>Taxable</th>
            <th class="text-end">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach($po->items as $line)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $line->item->name ?? '-' }}</td>
                <td>{{ $line->hsn ?? '-' }}</td>
                <td>{{ rtrim(rtrim(number_format($line->quantity, 2), '0'), '.') }}</td>
                <td>{{ rtrim(rtrim(number_format($line->received_quantity, 2), '0'), '.') }}</td>
                <td>{{ number_format($line->unit_price, 2) }}</td>
                <td>{{ rtrim(rtrim(number_format($line->gst_rate, 2), '0'), '.') }}%</td>
                <td>{{ number_format($line->taxable_amount, 2) }}</td>
                <td class="text-end">{{ number_format($line->total, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <th colspan="8" class="text-end">Taxable Amount</th>
            <th class="text-end">{{ number_format($po->taxable_amount, 2) }}</th>
        </tr>
        @if($po->gst_type == 'cgst_sgst')
            <tr>
                <th colspan="8" class="text-end">CGST</th>
                <th class="text-end">{{ number_format($po->cgst, 2) }}</th>
            </tr>
            <tr>
                <th colspan="8" class="text-end">SGST</th>
                <th class="text-end">{{ number_format($po->sgst, 2) }}</th>
            </tr>
        @else
            <tr>
                <th colspan="8" class="text-end">IGST</th>
                <th class="text-end">{{ number_format($po->igst, 2) }}</th>
            </tr>
        @endif
        <tr>
            <th colspan="8" class="text-end">Grand Total</th>
            <th class="text-end">{{ number_format($po->total_amount, 2) }}</th>
        </tr>
    </tfoot>
</table>

@endsection
