@extends('layouts.admin')

@section('content')

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>{{ $user->name }}</h4>
        <div class="action_area">
            <a href="{{ route('admin.purchase-orders.create') }}" class="btn"><i class="fa-solid fa-cart-plus" style="font-size:11px"></i> New purchase order</a>
            <a href="{{ route('admin.inventory-vendors.edit', $user->id) }}" class="btn btn-theme">Edit supplier</a>
        </div>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.inventory-vendors.index') }}">Suppliers</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $vendor->inventory_vendor_id }}</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="postbox">
            <div class="postbox_header"><h3>Supplier details</h3></div>
            <div class="postbox_body">
                <table class="table table-bordered">
                    <tr><th>Supplier ID</th><td>{{ $vendor->inventory_vendor_id }}</td></tr>
                    <tr><th>Category</th><td>{{ $vendor->category->name ?? '-' }}</td></tr>
                    <tr><th>Contact person</th><td>{{ $vendor->contact_person ?: '-' }}</td></tr>
                    <tr><th>Email</th><td>{{ $vendor->email ?: $user->email }}</td></tr>
                    <tr><th>Phone</th><td>{{ $vendor->phone ?: '-' }}</td></tr>
                    <tr><th>Address</th><td>{{ $vendor->address ?: '-' }}{{ $vendor->pincode ? ' - ' . $vendor->pincode : '' }}{{ $vendor->inventory_vendor_state ? ' (' . $vendor->inventory_vendor_state . ')' : '' }}</td></tr>
                    <tr><th>GSTIN</th><td>{{ $vendor->gstin ?: '-' }}</td></tr>
                    <tr><th>CIN</th><td>{{ $vendor->cin ?: '-' }}</td></tr>
                    <tr><th>Payment terms</th><td>{{ $vendor->payment_terms ?: '-' }}</td></tr>
                    <tr><th>Rating</th><td>
                        @for($i = 1; $i <= 5; $i++)
                            <i class="fa-{{ $i <= (int) $vendor->rating ? 'solid' : 'regular' }} fa-star" style="color:#d08a1f;font-size:12px"></i>
                        @endfor
                    </td></tr>
                    <tr><th>Notes</th><td>{{ $vendor->notes ?: '-' }}</td></tr>
                    <tr><th>Document</th><td>
                        @if($vendor->document)
                            <a href="{{ secure_file_url($vendor->document) }}" target="_blank">View document</a>
                        @else - @endif
                    </td></tr>
                </table>
            </div>
        </div>

        <div class="postbox">
            <div class="postbox_header"><h3>Purchase orders</h3></div>
            <div class="postbox_body">
                <table class="data_table">
                    <thead><tr><th>PO number</th><th>Date</th><th>Status</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        @forelse($orders as $po)
                            <tr>
                                <td><a href="{{ route('admin.purchase-orders.show', $po->id) }}">{{ $po->po_number }}</a></td>
                                <td>{{ \Carbon\Carbon::parse($po->order_date)->format('d M Y') }}</td>
                                <td>
                                    @php $tone = ['received' => 'success', 'partially_received' => 'warning', 'approved' => 'info', 'cancelled' => 'danger'][$po->status] ?? 'secondary'; @endphp
                                    <span class="badge bg-{{ $tone }}">{{ ucwords(str_replace('_', ' ', $po->status)) }}</span>
                                </td>
                                <td class="text-end">{{ inr($po->total_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center">No purchase orders yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="postbox">
            <div class="postbox_header"><h3>Summary</h3></div>
            <div class="postbox_body px-0 pb-0">
                <div class="p-2"><strong>Status:</strong>
                    <span class="badge bg-{{ $user->status === 'active' ? 'success' : 'danger' }}">{{ ucfirst($user->status) }}</span>
                </div>
                <div class="p-2"><strong>Purchase orders:</strong> {{ $orders->count() }}</div>
                <div class="p-2"><strong>Goods received:</strong> {{ inr($received, 2) }}</div>
                <div class="p-2"><strong>Added:</strong> {{ $user->created_at->format('d M Y') }}</div>
                <div class="action_box">
                    <a href="#" class="text-danger" onclick="event.preventDefault(); confirmDelete({{ $user->id }});">Move to trash</a>
                    <form id="delete-form-{{ $user->id }}" action="{{ route('admin.inventory-vendors.destroy', $user->id) }}" method="POST" style="display:none;">
                        @csrf
                        @method('DELETE')
                    </form>
                    <a href="{{ route('admin.inventory-vendors.edit', $user->id) }}" class="btn btn-theme">Edit</a>
                </div>
            </div>
        </div>

        <div class="postbox">
            <div class="postbox_header"><h3>Items supplied</h3></div>
            <div class="postbox_body px-0 pb-0">
                @forelse($items as $item)
                    <div class="p-2 d-flex justify-content-between gap-2">
                        <span>{{ $item->name }}</span>
                        <span class="text-muted" style="white-space:nowrap">{{ rtrim(rtrim(number_format($item->stocks, 2), '0'), '.') }} {{ $item->unit->short_name ?? '' }}</span>
                    </div>
                @empty
                    <div class="p-2 text-muted">No items linked to this supplier.</div>
                @endforelse
                <div style="height:10px"></div>
            </div>
        </div>
    </div>
</div>
@endsection
