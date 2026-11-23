<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tax invoice {{ $o->invoice_no }}</title>
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; color: #2b2622; margin: 0; background: #f4f1ee; font-size: 13px; }
        .sheet { max-width: 820px; margin: 24px auto; background: #fff; padding: 32px 36px; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        h1 { font-size: 20px; margin: 0 0 2px; letter-spacing: .02em; } h2 { font-size: 14px; margin: 0; }
        .muted { color: #776d65; } .row { display: flex; justify-content: space-between; gap: 24px; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; } th, td { padding: 7px 6px; border-bottom: 1px solid #e6dfd8; text-align: left; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #776d65; } .r { text-align: right; }
        .tot td { border: 0; padding: 3px 6px; } .grand td { font-size: 16px; font-weight: 700; border-top: 2px solid #2b2622; padding-top: 8px; }
        .bar { max-width: 820px; margin: 16px auto 0; text-align: right; } .bar button { padding: 8px 16px; border: 1px solid #8a5a3b; background: #8a5a3b; color: #fff; border-radius: 6px; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; max-width: none; } .bar { display: none; } }
    </style>
</head>
<body>
@php
    $intra = (float) $o->igst == 0;
    $seller = ['name' => setting('company_name'), 'address' => setting('company_address'), 'gstin' => setting('gstin'), 'state' => setting('company_state', 'WB')];
@endphp
<div class="bar"><button onclick="window.print()">Print / save as PDF</button></div>
<div class="sheet">
    <div class="row">
        <div><h1>{{ $seller['name'] }}</h1><div class="muted" style="white-space:pre-line">{{ $seller['address'] }}</div>@if($seller['gstin'])<div>GSTIN {{ $seller['gstin'] }}</div>@endif</div>
        <div style="text-align:right"><h2>TAX INVOICE</h2><div><b>{{ $o->invoice_no }}</b></div><div class="muted">{{ $o->invoice_date?->format('d M Y') }}</div><div class="muted">Order {{ $o->order_no }}</div></div>
    </div>
    <div class="row">
        <div><div class="muted">Billed to</div><b>{{ $o->customer_name }}</b>@if($o->customer_gstin)<div>GSTIN {{ $o->customer_gstin }}</div>@endif<div>{{ $o->customer_phone }}</div></div>
        <div><div class="muted">Ship to</div><div style="white-space:pre-line">{{ $o->delivery_address ?: $o->customer_name }}</div><div class="muted">Place of supply: {{ $o->customer_state }}</div></div>
        <div style="text-align:right">@if($o->vehicle_no)<div class="muted">Vehicle {{ $o->vehicle_no }}</div>@endif @if($o->lr_no)<div class="muted">LR {{ $o->lr_no }}</div>@endif @if($o->due_date)<div>Due {{ $o->due_date->format('d M Y') }}</div>@endif</div>
    </div>
    <table>
        <thead><tr><th>#</th><th>Item</th><th>HSN</th><th class="r">Qty</th><th class="r">MRP</th><th class="r">Disc</th><th class="r">Rate</th><th class="r">Taxable</th><th class="r">GST</th></tr></thead>
        <tbody>
        @foreach($o->items as $l)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $l->item?->name }}<div class="muted">{{ $l->item?->sku }}</div></td><td>{{ $l->item?->hsn_code }}</td><td class="r">{{ (float) $l->quantity }}</td>
                <td class="r">{{ number_format($l->mrp, 2) }}</td><td class="r">{{ (float) $l->discount_pct }}%</td><td class="r">{{ number_format($l->rate, 2) }}</td><td class="r">{{ number_format($l->taxable, 2) }}</td><td class="r">{{ (float) $l->gst_rate }}%</td></tr>
        @endforeach
        </tbody>
    </table>
    <table style="width:320px;margin-left:auto;margin-top:10px" class="tot">
        <tr><td>Taxable value</td><td class="r">{{ inr($o->taxable_amount) }}</td></tr>
        @if($intra)<tr><td>CGST</td><td class="r">{{ inr($o->cgst) }}</td></tr><tr><td>SGST</td><td class="r">{{ inr($o->sgst) }}</td></tr>
        @else<tr><td>IGST</td><td class="r">{{ inr($o->igst) }}</td></tr>@endif
        <tr class="grand"><td>Total</td><td class="r">{{ inr($o->grand_total) }}</td></tr>
        @if($o->paid_amount > 0)<tr><td class="muted">Received</td><td class="r muted">{{ inr($o->paid_amount) }}</td></tr>@endif
        @if($o->returned_amount > 0)<tr><td class="muted">Returns</td><td class="r muted">−{{ inr($o->returned_amount) }}</td></tr>@endif
        <tr><td><b>Balance</b></td><td class="r"><b>{{ inr($o->balance()) }}</b></td></tr>
    </table>
    <p class="muted" style="margin-top:28px">You saved {{ inr($o->discount_amount) }} on MRP. Goods once sold are covered by the warranty on the product; returns within 7 days with this invoice.</p>
    <p class="muted">This is a computer-generated invoice.</p>
</div>
</body>
</html>
