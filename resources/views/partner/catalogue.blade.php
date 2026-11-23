@extends('layouts.portal')
@section('title', 'Catalogue · ' . setting('company_name'))

@section('content')
@php $dealer = $p->type === 'dealer'; $disc = $dealer ? (float) $p->discount_pct : 0; @endphp
<x-ins.page title="Catalogue" :eyebrow="$dealer ? 'Prices shown at your ' . $disc . '% dealer discount, before GST' : 'MRP before GST'" :printable="false"
            :subtitle="$dealer ? 'Add products to your cart, then place the order from the cart.' : 'Download specs and build a BOQ - then ask us to price it for your client.'">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 m-0">
            <select name="category" class="form-select" onchange="this.form.submit()"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((string) request('category') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select>
            <input name="q" value="{{ request('q') }}" class="form-control" placeholder="Search or SKU">
        </form>
        <a href="{{ route('partner.list') }}" class="ins-btn ins-btn-primary"><i class="fa-solid {{ $dealer ? 'fa-cart-shopping' : 'fa-list-check' }}"></i> {{ $dealer ? 'Cart' : 'BOQ' }} · {{ $saved->count() }}</a>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-3">
        @forelse($items as $i)
            @php $stock = $i->sellableStock(); $price = round((float) $i->selling_price * (1 - $disc / 100), 2); @endphp
            <x-ins.panel>
                <div style="height:140px;border-radius:8px;background:var(--ins-line) center/cover no-repeat{{ $i->image_path ? ';background-image:url(' . asset('storage/' . $i->image_path) . ')' : '' }};display:flex;align-items:center;justify-content:center;margin-bottom:10px">
                    @unless($i->image_path)<i class="fa-solid fa-couch" style="font-size:38px;opacity:.35"></i>@endunless
                </div>
                <div class="os-muted small">{{ $i->category?->name }} · {{ $i->sku }}</div>
                <h6 class="mb-1">{{ $i->name }}</h6>
                <div class="small os-muted mb-2" style="min-height:36px">{{ \Illuminate\Support\Str::limit($i->description, 90) }}</div>
                <div class="d-flex justify-content-between align-items-end mb-2">
                    <div><b style="font-size:17px">{{ inr($price) }}</b> <span class="os-muted small">/ {{ $i->unit?->name ?? 'unit' }}</span>
                        @if($dealer && $disc > 0)<div class="os-muted small"><s>{{ inr($i->selling_price) }}</s> MRP · GST {{ (float) ($i->gst_rate ?: 18) }}%</div>@else<div class="os-muted small">+ GST {{ (float) ($i->gst_rate ?: 18) }}%</div>@endif</div>
                    @if($dealer)<span class="os-pill is-{{ $stock > 5 ? 'pos' : ($stock > 0 ? 'warn' : 'muted') }}">{{ $stock > 0 ? (float) $stock . ' in stock' : 'Made to order' }}</span>@endif
                </div>
                <div class="d-flex gap-2">
                    <form method="POST" action="{{ route('partner.save') }}" class="d-flex gap-1 flex-fill m-0">@csrf<input type="hidden" name="inventory_item_id" value="{{ $i->id }}">
                        <input type="number" step="1" min="0" name="quantity" value="{{ (float) ($saved[$i->id] ?? 1) }}" class="form-control form-control-sm" style="max-width:70px" aria-label="Quantity">
                        <button class="ins-btn ins-btn-sm flex-fill {{ isset($saved[$i->id]) ? '' : 'ins-btn-primary' }}">{{ isset($saved[$i->id]) ? 'Update' : ($dealer ? 'Add to cart' : 'Save to BOQ') }}</button></form>
                    <a href="{{ route('partner.spec', $i) }}" target="_blank" class="ins-btn ins-btn-sm" title="Specification sheet"><i class="fa-solid fa-file-arrow-down"></i> Spec</a>
                </div>
            </x-ins.panel>
        @empty
            <div class="ins-empty">No products match.</div>
        @endforelse
    </div>
</x-ins.page>
@endsection
