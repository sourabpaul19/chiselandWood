<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $i->sku }} specification</title>
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; color: #2b2622; background: #f4f1ee; margin: 0; font-size: 14px; }
        .sheet { max-width: 760px; margin: 24px auto; background: #fff; padding: 32px; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        h1 { margin: 4px 0 6px; font-size: 22px; } .muted { color: #776d65; }
        .img { height: 260px; background: #efe9e3 center/contain no-repeat; border-radius: 8px; margin: 16px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; } td { padding: 8px 6px; border-bottom: 1px solid #e6dfd8; } td:first-child { color: #776d65; width: 34%; }
        .bar { max-width: 760px; margin: 16px auto 0; text-align: right; } .bar button { padding: 8px 16px; border: 1px solid #8a5a3b; background: #8a5a3b; color: #fff; border-radius: 6px; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; } .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar"><button onclick="window.print()">Print / save as PDF</button></div>
<div class="sheet">
    <div class="muted">{{ setting('company_name') }} · Specification sheet</div>
    <h1>{{ $i->name }}</h1>
    <div class="muted">{{ $i->category?->name }} · SKU {{ $i->sku }}</div>
    @if($i->image_path)<div class="img" style="background-image:url('{{ asset('storage/' . $i->image_path) }}')"></div>@endif
    <p style="white-space:pre-line">{{ $i->description }}</p>
    <table>
        <tr><td>SKU</td><td>{{ $i->sku }}</td></tr>
        <tr><td>HSN</td><td>{{ $i->hsn_code ?: '—' }}</td></tr>
        <tr><td>Unit</td><td>{{ $i->unit?->name ?? '—' }}</td></tr>
        <tr><td>MRP (before GST)</td><td>{{ inr($i->selling_price) }}</td></tr>
        <tr><td>GST</td><td>{{ (float) ($i->gst_rate ?: 18) }}%</td></tr>
        <tr><td>Warranty</td><td>{{ $i->warranty_months ? $i->warranty_months . ' months' : 'As per product' }}</td></tr>
        <tr><td>Lead time</td><td>{{ $i->lead_time_days ? $i->lead_time_days . ' days if not in stock' : 'On request' }}</td></tr>
    </table>
    <p class="muted" style="margin-top:24px">Finishes and dimensions can be customised on order. Prices and specifications may change without notice.</p>
</div>
</body>
</html>
