@extends('layouts.admin')

@section('content')

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>Purchase Orders</h4>
        <div class="action_area">
            <a href="{{ route('admin.purchase-orders.create') }}" class="btn btn-theme ms-auto"><i class="fa-solid fa-plus" style="font-size:11px"></i> Create PO</a>
        </div>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Purchase Orders</li>
        </ol>
    </nav>
</div>

@if(session('success'))
    <div class="alert alert-success">
        {{ session('success') }}
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif



<table class="data_table">
    <thead>
        <tr>
            <th>PO Number</th>
            <th>Supplier</th>
            <th>Order Date</th>
            <th>Status</th>
            <th>Total</th>
            <th>Action</th>
        </tr>
    <thead>
    <tbody>
        @foreach($orders as $order)
        <tr>
            <td>{{ $order->po_number }}</td>
            <td>{{ $order->vendor->user->name ?? '-' }}</td>
            <td>{{ \Carbon\Carbon::parse($order->order_date)->format('d-m-Y') }}</td>
            <td>
                {{ ucwords(str_replace('_', ' ', $order->status)) }}
                @php $req = $requests[$order->id] ?? null; @endphp
                @if($order->status === 'draft' && $req)
                    <br><span class="os-pill is-{{ $req->status }}">
                        {{ $req->status === 'pending' ? 'Awaiting ' . ($req->currentStep()['label'] ?? 'approval') : ucfirst($req->status) }}
                    </span>
                @endif
            </td>
            <td>{{ number_format($order->total_amount, 2) }}</td>
            <td>
                <a href="{{ route('admin.purchase-orders.show', $order->id) }}" class="btn btn-sm btn-info">View</a>
                @if($order->status == 'draft' && (!$req || in_array($req->status, ['rejected', 'cancelled'])))
                    <form method="POST" action="{{ route('admin.purchase-orders.submit', $order->id) }}" class="d-inline">@csrf
                        <button class="btn bg-success border-success text-light">Send for approval</button>
                    </form>
                @endif
            </td>
        </tr>
        @endforeach
    </tbody>
</table>



@endsection