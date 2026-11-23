@extends('layouts.admin')
@section('title', $o->order_no)

@section('content')
@php
    $u = auth()->user();
    $S = \App\Models\RetailOrder::STATUSES; $T = \App\Models\RetailOrder::TONES;
    $steps = ['quotation' => 'Quotation', 'confirmed' => 'Confirmed', 'dispatched' => 'Dispatched', 'delivered' => 'Delivered'] + ($o->installation_required ? ['installed' => 'Installed'] : []);
    $keys = array_keys($steps);
    $at = array_search($o->status, $keys, true);
    $stepDates = array_filter(['dispatched' => $o->dispatched_on, 'delivered' => $o->delivered_on, 'installed' => $o->installed_on]);
    $canReturn = $o->isInvoiced() && $o->items->contains(fn ($l) => $l->quantity > $l->returned_qty);
@endphp
<x-ins.page :title="$o->order_no . ' · ' . $o->customer_name" eyebrow="Retail order" :printable="false"
            :subtitle="\App\Models\RetailOrder::CHANNELS[$o->channel] . ($o->partner ? ' · ' . $o->partner->label() : '') . ' · ' . $o->order_date->format('d M Y')">
    <x-slot:actions>
        <span class="os-pill is-{{ $T[$o->status] }}" style="font-size:13px">{{ $S[$o->status] }}</span>
        @if($o->invoice_no)<a href="{{ route('admin.retail.orders.invoice', $o) }}" target="_blank" class="ins-btn"><i class="fa-solid fa-print"></i> Invoice {{ $o->invoice_no }}</a>@endif
        @if(in_array($o->status, ['quotation', 'confirmed'], true) && $u->hasPermission('retail.edit'))<a href="{{ route('admin.retail.pos', $o) }}" class="ins-btn">Edit</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($o->status !== 'cancelled')
        <div class="d-flex gap-1 mb-3 flex-wrap">
            @foreach($steps as $k => $l)
                <span class="os-pill {{ $at !== false && array_search($k, $keys, true) <= $at ? 'is-pos' : '' }}">{{ $loop->iteration }}. {{ $l }}{{ isset($stepDates[$k]) ? ' · ' . $stepDates[$k]->format('d M') : '' }}</span>
            @endforeach
        </div>
    @endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Order value" :value="inr($o->grand_total)" icon="fa-receipt" tone="hero"><span>taxable {{ inr($o->taxable_amount) }} · GST {{ inr($o->cgst + $o->sgst + $o->igst) }}</span></x-ins.kpi>
        <x-ins.kpi label="Received" :value="inr($o->paid_amount)" icon="fa-indian-rupee-sign" tone="pos"><span>{{ $o->payments->count() }} payments</span></x-ins.kpi>
        <x-ins.kpi label="Balance" :value="inr($o->balance())" icon="fa-hourglass-half" :tone="$o->balance() > 0.5 ? 'warn' : 'pos'"><span>{{ $o->due_date ? 'due ' . $o->due_date->format('d M Y') : ($o->on_credit ? 'on credit' : 'pay on order') }}</span></x-ins.kpi>
        <x-ins.kpi label="Discount given" :value="inr($o->discount_amount)" icon="fa-tags" tone="info"><span>{{ $o->mrp_total > 0 ? round($o->discount_amount / $o->mrp_total * 100, 1) . '% of MRP' : '' }}{{ $o->margin() !== null ? ' · margin ' . $o->margin() . '%' : '' }}</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div>
            <x-ins.panel title="Items" :flush="true">
                <table class="ins-table">
                    <thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">MRP</th><th class="text-end">Disc</th><th class="text-end">Rate</th><th class="text-end">Taxable</th><th class="text-end">GST</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                    @foreach($o->items as $l)
                        <tr><td><b>{{ $l->item?->name }}</b><div class="os-muted">{{ $l->item?->sku }}{{ $l->returned_qty > 0 ? ' · ' . (float) $l->returned_qty . ' returned' : '' }}</div></td>
                            <td class="text-end">{{ (float) $l->quantity }}</td><td class="text-end">{{ inr($l->mrp) }}</td><td class="text-end">{{ (float) $l->discount_pct }}%</td>
                            <td class="text-end">{{ inr($l->rate) }}</td><td class="text-end">{{ inr($l->taxable) }}</td><td class="text-end os-muted">{{ (float) $l->gst_rate }}%</td><td class="text-end fw-semibold">{{ inr($l->total) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </x-ins.panel>
            @if($o->payments->isNotEmpty() || $o->returns->isNotEmpty())
                <x-ins.panel title="Payments & returns" :flush="true">
                    <table class="ins-table"><tbody>
                        @foreach($o->payments as $p)<tr><td>{{ $p->payment_date->format('d M Y') }}</td><td>{{ $p->mode }} {{ $p->reference }}</td><td class="text-end fw-semibold ins-pos">{{ inr($p->amount) }}</td></tr>@endforeach
                        @foreach($o->returns as $r)<tr><td>{{ $r->return_date->format('d M Y') }}</td><td>Return {{ $r->return_no }} · {{ $r->settlement === 'refund' ? 'refunded ' . $r->refund_mode : 'credited' }}<div class="os-muted">{{ $r->reason }}</div></td><td class="text-end fw-semibold ins-neg">−{{ inr($r->total) }}</td></tr>@endforeach
                    </tbody></table>
                </x-ins.panel>
            @endif
        </div>

        <div class="d-grid gap-3">
            <x-ins.panel title="Customer">
                <div><b>{{ $o->customer_name }}</b> {{ $o->customer_phone }}</div>
                @if($o->customer_gstin)<div class="os-muted">GSTIN {{ $o->customer_gstin }}</div>@endif
                <div class="os-muted">{{ $o->delivery_address }}</div>
                <div class="os-muted mt-1">Ships from {{ $o->warehouse?->name }} · {{ $o->salesperson?->name }}</div>
                @if($o->walkIn)<div class="mt-1"><a href="{{ route('admin.retail.walk-ins', ['stage' => $o->walkIn->stage]) }}">Walk-in {{ $o->walkIn->visit_no }}</a></div>@endif
                @if($o->commission_amount > 0)<div class="mt-1">Commission to {{ $o->partner?->label() }}: <b>{{ inr($o->commission_amount) }}</b></div>@endif
                @if($o->vehicle_no || $o->lr_no)<div class="mt-1">Vehicle {{ $o->vehicle_no }} {{ $o->lr_no ? '· LR ' . $o->lr_no : '' }}</div>@endif
                @if($o->notes)<div class="os-muted mt-1" style="white-space:pre-line">{{ $o->notes }}</div>@endif
            </x-ins.panel>

            @if($u->hasPermission('retail.edit'))
                @if($o->status === 'quotation')
                    <x-ins.panel title="Confirm">
                        <form method="POST" action="{{ route('admin.retail.orders.confirm', $o) }}" class="d-flex gap-2">@csrf<button class="ins-btn ins-btn-primary flex-fill">Confirm order</button></form>
                        @if($o->partner?->type === 'dealer')<div class="os-muted small mt-1">Dealer credit available {{ inr($o->partner->creditAvailable()) }}.</div>@endif
                    </x-ins.panel>
                @elseif($o->status === 'confirmed')
                    <x-ins.panel title="Dispatch" sub="Stock leaves the store and the tax invoice is raised">
                        <form method="POST" action="{{ route('admin.retail.orders.dispatch', $o) }}" class="d-grid gap-2">@csrf
                            <input type="date" name="dispatched_on" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                            <div class="d-flex gap-2"><input name="vehicle_no" class="form-control" placeholder="Vehicle no."><input name="lr_no" class="form-control" placeholder="LR / docket"></div>
                            <button class="ins-btn ins-btn-primary">Dispatch &amp; invoice</button></form>
                    </x-ins.panel>
                @elseif($o->status === 'dispatched' || ($o->status === 'delivered' && $o->installation_required))
                    <x-ins.panel title="{{ $o->status === 'dispatched' ? 'Delivery' : 'Installation' }}">
                        <form method="POST" action="{{ route('admin.retail.orders.progress', $o) }}" class="d-flex gap-2">@csrf
                            <input type="hidden" name="step" value="{{ $o->status === 'dispatched' ? 'deliver' : 'install' }}">
                            <input type="date" name="date" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                            <button class="ins-btn ins-btn-primary text-nowrap">Mark {{ $o->status === 'dispatched' ? 'delivered' : 'installed' }}</button></form>
                    </x-ins.panel>
                @endif

                @if($o->status !== 'cancelled' && $o->balance() > 0.5)
                    <x-ins.panel title="Receive payment">
                        <form method="POST" action="{{ route('admin.retail.orders.pay', $o) }}" class="d-grid gap-2">@csrf
                            <div class="d-flex gap-2"><input type="date" name="payment_date" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                                <input type="number" step="0.01" min="1" max="{{ $o->balance() }}" name="amount" class="form-control" value="{{ $o->balance() }}"></div>
                            <div class="d-flex gap-2"><select name="mode" class="form-select">@foreach(['Cash', 'UPI', 'Card', 'NEFT', 'RTGS', 'Cheque'] as $m)<option>{{ $m }}</option>@endforeach</select>
                                <input name="reference" class="form-control" placeholder="UPI / card / UTR ref"></div>
                            <select name="bank_account_id" class="form-select"><option value="">Cash in hand / default bank</option>@foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
                            <button class="ins-btn ins-btn-primary">Record payment</button></form>
                    </x-ins.panel>
                @endif

                @if(in_array($o->status, ['quotation', 'confirmed'], true))
                    <form method="POST" action="{{ route('admin.retail.orders.progress', $o) }}" onsubmit="return confirm('Cancel {{ $o->order_no }}?')">@csrf<input type="hidden" name="step" value="cancel"><button class="ins-btn w-100">Cancel order</button></form>
                @endif
            @endif

            @if($canReturn && $u->hasPermission('retail.approve'))
                <x-ins.panel title="Sales return" sub="Stock comes back at cost; a credit note reverses the sale">
                    <form method="POST" action="{{ route('admin.retail.orders.return', $o) }}" class="d-grid gap-2">@csrf
                        @foreach($o->items as $l)@if($l->quantity > $l->returned_qty)
                            <div class="d-flex gap-2 align-items-center"><span class="flex-fill small">{{ $l->item?->name }}</span>
                                <input type="number" step="0.01" min="0" max="{{ $l->quantity - $l->returned_qty }}" name="qty[{{ $l->id }}]" class="form-control form-control-sm" style="max-width:90px" placeholder="0"></div>
                        @endif @endforeach
                        <div class="d-flex gap-2"><select name="settlement" class="form-select"><option value="refund">Refund</option><option value="credit">Credit to account</option></select>
                            <select name="refund_mode" class="form-select"><option>Cash</option><option>UPI</option><option>NEFT</option></select></div>
                        <select name="bank_account_id" class="form-select"><option value="">Cash in hand / default bank</option>@foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
                        <input name="reason" class="form-control" placeholder="Reason *" required>
                        <button class="ins-btn">Record return</button></form>
                </x-ins.panel>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection
