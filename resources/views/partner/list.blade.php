@extends('layouts.portal')
@section('title', ($p->type === 'dealer' ? 'Cart' : 'BOQ') . ' · ' . setting('company_name'))

@section('content')
@php
    $dealer = $p->type === 'dealer';
    $tax = $rows->sum('taxable'); $gst = $rows->sum('gst'); $total = $tax + $gst;
@endphp
<x-ins.page :title="$dealer ? 'Your cart' : 'Your BOQ'" :eyebrow="$p->label()" :printable="!$dealer"
            :subtitle="$dealer ? 'Check quantities and place the order. We confirm it against your credit and dispatch from stock.' : 'A saved list of products and quantities. Print it, or ask us for a priced quotation for your client.'">
    <x-slot:actions><a href="{{ route('partner.catalogue') }}" class="ins-btn"><i class="fa-solid fa-plus"></i> Add products</a></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($rows->isEmpty())
        <x-ins.panel><div class="ins-empty">Nothing here yet. <a href="{{ route('partner.catalogue') }}">Browse the catalogue</a>.</div></x-ins.panel>
    @else
        <x-ins.panel :flush="true">
            <form method="POST" action="{{ route('partner.list.update') }}" id="listForm">@csrf
                <table class="ins-table">
                    <thead><tr><th>Product</th><th class="text-end">{{ $dealer ? 'Your price' : 'MRP' }}</th><th style="width:110px">Qty</th><th class="text-end">Amount</th><th class="text-end">GST</th></tr></thead>
                    <tbody>
                    @foreach($rows as $r)
                        <tr><td><b>{{ $r['l']->item->name }}</b><div class="os-muted">{{ $r['l']->item->sku }}</div></td>
                            <td class="text-end">{{ inr($r['rate']) }}</td>
                            <td><input type="number" step="1" min="0" name="qty[{{ $r['l']->inventory_item_id }}]" value="{{ (float) $r['l']->quantity }}" class="form-control form-control-sm" aria-label="Quantity"></td>
                            <td class="text-end">{{ inr($r['taxable']) }}</td><td class="text-end os-muted">{{ inr($r['gst']) }}</td></tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr><td colspan="3" class="text-end">Before GST</td><td class="text-end fw-semibold">{{ inr($tax) }}</td><td class="text-end">{{ inr($gst) }}</td></tr>
                        <tr><td colspan="3" class="text-end"><b>Total incl. GST</b></td><td colspan="2" class="text-end" style="font-size:17px"><b>{{ inr($total) }}</b></td></tr>
                    </tfoot>
                </table>
                <div class="p-3 d-flex justify-content-between align-items-center"><span class="os-muted small">Set a quantity to 0 to remove it.</span><button class="ins-btn">Update quantities</button></div>
            </form>
        </x-ins.panel>

        @if($dealer)
            <x-ins.panel title="Place the order">
                @if($total > $available)<div class="ins-note is-warn mb-2"><i class="fa-solid fa-triangle-exclamation"></i><div>This order ({{ inr($total) }}) is above your available credit of <b>{{ inr($available) }}</b>. You can still place it - we will be in touch about a payment before dispatch.</div></div>@endif
                <form method="POST" action="{{ route('partner.orders.place') }}" class="d-grid gap-2" onsubmit="this.querySelector('button').disabled=true">@csrf
                    <textarea name="delivery_address" class="form-control" rows="2" placeholder="Deliver to (leave blank for {{ $p->address ?: 'your registered address' }})"></textarea>
                    <input name="notes" class="form-control" placeholder="Notes for us (optional)">
                    <button class="ins-btn ins-btn-primary">Place order · {{ inr($total) }}</button>
                </form>
            </x-ins.panel>
        @else
            <x-ins.panel title="Ask us to price it">
                <form method="POST" action="{{ route('partner.requests.store') }}" class="d-grid gap-2">@csrf<input type="hidden" name="type" value="quotation">
                    <div class="d-flex gap-2"><input name="project_name" class="form-control" placeholder="Project (e.g. Salt Lake villa)"><input name="client_name" class="form-control" placeholder="Client name"></div>
                    <textarea name="details" class="form-control" rows="2" placeholder="Finishes, timelines, anything else (optional)"></textarea>
                    <button class="ins-btn ins-btn-primary">Request quotation for this BOQ</button>
                </form>
            </x-ins.panel>
        @endif
    @endif
</x-ins.page>
@endsection
