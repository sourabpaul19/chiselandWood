@extends('layouts.admin')
@section('title', $bill->exists ? 'Edit ' . $bill->bill_no : 'Enter supplier bill')

@section('content')
@php
    $v = fn ($k) => old($k, $bill->{$k});
    $rows = old('items', $lines ?: [[]]);
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 3), '0'), '.');
@endphp
<x-ins.page :title="$bill->exists ? 'Edit ' . $bill->bill_no : 'Enter supplier bill'" eyebrow="Payables" :printable="false"
            :subtitle="$po ? 'Against ' . $po->po_number . ' · ' . ($po->vendor?->displayName() ?? '') . ' - quantities default to what was received and not yet billed' : 'Pick the PO first so the bill can be matched against what was ordered and received.'">
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if(!$bill->exists && !$po)
        <x-ins.panel title="Which purchase order is this bill for?">
            <form method="GET" class="d-flex gap-2 flex-wrap">
                <select name="po" class="form-select" style="max-width:420px"><option value="">— Pick a PO —</option>@foreach($pos as $p)<option value="{{ $p->id }}">{{ $p->po_number }} · {{ $p->vendor?->displayName() }} · {{ inr($p->total_amount) }}</option>@endforeach</select>
                <button class="ins-btn ins-btn-primary">Load PO lines</button>
            </form>
            <p class="os-muted mt-2 mb-0">Bills without a PO (services, one-off purchases) can be entered below - they skip the three-way match.</p>
        </x-ins.panel>
    @endif

    <form method="POST" action="{{ $bill->exists ? route('admin.vendor-bills.update', $bill) : route('admin.vendor-bills.store') }}" enctype="multipart/form-data" class="mt-3">
        @csrf @if($bill->exists) @method('PUT') @endif
        <input type="hidden" name="purchase_order_id" value="{{ $v('purchase_order_id') }}">
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:16px;min-width:0">
                <x-ins.panel title="Bill lines" :flush="true">
                    <div class="ins-table-wrap">
                        <table class="os-rows" id="lines">
                            <thead><tr class="os-muted"><th>Description</th>@if($po)<th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Billed before</th>@endif
                                <th style="width:110px">Bill qty</th><th style="width:120px">Rate ₹</th><th style="width:86px">GST</th><th class="text-end" style="width:120px">Amount</th></tr></thead>
                            <tbody>
                            @foreach($rows as $i => $r)
                                <tr>
                                    <td><input name="items[{{ $i }}][description]" class="form-control form-control-sm" value="{{ $r['description'] ?? '' }}" @readonly(!empty($r['purchase_order_item_id']))>
                                        <input type="hidden" name="items[{{ $i }}][purchase_order_item_id]" value="{{ $r['purchase_order_item_id'] ?? '' }}">
                                        <input type="hidden" name="items[{{ $i }}][inventory_item_id]" value="{{ $r['inventory_item_id'] ?? '' }}"></td>
                                    @if($po)
                                        <td class="text-end os-muted">{{ isset($r['ordered']) ? $fmt($r['ordered']) : '' }}</td>
                                        <td class="text-end os-muted">{{ isset($r['received']) ? $fmt($r['received']) : '' }}</td>
                                        <td class="text-end os-muted">{{ isset($r['billed']) ? $fmt($r['billed']) : '' }}</td>
                                    @endif
                                    <td><input type="number" step="0.001" min="0" name="items[{{ $i }}][quantity]" class="form-control form-control-sm calc" value="{{ isset($r['quantity']) ? $fmt($r['quantity']) : '' }}"></td>
                                    <td><input type="number" step="0.01" min="0" name="items[{{ $i }}][rate]" class="form-control form-control-sm calc" value="{{ isset($r['rate']) ? (float) $r['rate'] : '' }}"></td>
                                    <td><select name="items[{{ $i }}][gst_rate]" class="form-select form-select-sm calc">@foreach([18, 12, 28, 5, 0] as $g)<option value="{{ $g }}" @selected((float) ($r['gst_rate'] ?? 18) == $g)>{{ $g }}%</option>@endforeach</select></td>
                                    <td class="text-end amt">—</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(!$po)<div class="p-3"><button type="button" class="ins-btn" id="add-line"><i class="fa-solid fa-plus"></i> Add line</button></div>@endif
                    <div class="px-3 pb-3 os-muted">Enter the quantities and rates <b>as printed on the vendor's invoice</b> - the match then shows any difference from the PO and GRN.</div>
                </x-ins.panel>
                <x-ins.panel title="If the match finds differences">
                    <textarea name="mismatch_reason" rows="2" class="form-control" placeholder="Why it should still be paid - e.g. balance 10 units delivered direct to site, GRN pending">{{ $v('mismatch_reason') }}</textarea>
                </x-ins.panel>
            </div>
            <div style="display:grid;gap:16px">
                <x-ins.panel title="Invoice">
                    <div class="d-grid gap-3">
                        <div><label class="form-label">Supplier *</label>
                            <select name="inventory_vendor_id" class="form-select" required @if($po) style="pointer-events:none;background:var(--ins-canvas)" @endif>@foreach($vendors as $vd)<option value="{{ $vd->id }}" @selected((int) $v('inventory_vendor_id') === $vd->id)>{{ $vd->displayName() }}</option>@endforeach</select></div>
                        <div class="row g-2">
                            <div class="col-7"><label class="form-label">Supplier invoice no. *</label><input name="vendor_invoice_no" class="form-control" required maxlength="60" value="{{ $v('vendor_invoice_no') }}"></div>
                            <div class="col-5"><label class="form-label">Date *</label><input type="date" name="vendor_invoice_date" class="form-control" required max="{{ today()->toDateString() }}" value="{{ old('vendor_invoice_date', $bill->vendor_invoice_date?->format('Y-m-d')) }}"></div>
                        </div>
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label">Due date</label><input type="date" name="due_date" class="form-control" value="{{ old('due_date', $bill->due_date?->format('Y-m-d')) }}"><div class="form-text">Blank = vendor's credit days</div></div>
                            <div class="col-6"><label class="form-label">Freight ₹</label><input type="number" step="0.01" min="0" name="freight" id="f-freight" class="form-control" value="{{ (float) $v('freight') ?: '' }}"></div>
                        </div>
                        <div><label class="form-label">TDS %</label><input type="number" step="0.01" min="0" max="20" name="tds_rate" id="f-tds" class="form-control" value="{{ $bill->exists ? (float) $bill->tds_rate : '' }}" placeholder="Blank = from supplier master"></div>
                        <div><label class="form-label">Scan / PDF of invoice</label><input type="file" name="document" class="form-control" accept=".pdf,.jpg,.jpeg,.png"></div>
                        <dl class="os-kv mb-0"><dt>Taxable</dt><dd id="t-tax">—</dd><dt>GST</dt><dd id="t-gst">—</dd><dt>Total</dt><dd id="t-total" class="fw-semibold">—</dd></dl>
                    </div>
                </x-ins.panel>
                <div class="d-flex gap-2 justify-content-end flex-wrap">
                    <a href="{{ route('admin.vendor-bills.index') }}" class="ins-btn">Cancel</a>
                    <button class="ins-btn">Save & check match</button>
                    <button name="submit" value="1" class="ins-btn ins-btn-primary"><i class="fa-solid fa-paper-plane"></i> Save & send for approval</button>
                </div>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var body = document.querySelector('#lines tbody');
    function calc() {
        var tax = 0, gst = 0;
        body.querySelectorAll('tr').forEach(function (tr) {
            var q = parseFloat(tr.querySelector('[name$="[quantity]"]').value) || 0, r = parseFloat(tr.querySelector('[name$="[rate]"]').value) || 0, g = parseFloat(tr.querySelector('[name$="[gst_rate]"]').value) || 0;
            tr.querySelector('.amt').textContent = Insights.inr(q * r); tax += q * r; gst += q * r * g / 100;
        });
        var fr = parseFloat(document.getElementById('f-freight').value) || 0;
        document.getElementById('t-tax').textContent = Insights.inr(tax);
        document.getElementById('t-gst').textContent = Insights.inr(gst);
        document.getElementById('t-total').textContent = Insights.inr(tax + gst + fr);
    }
    document.addEventListener('input', calc); document.addEventListener('change', calc); calc();
    var add = document.getElementById('add-line');
    if (add) add.addEventListener('click', function () {
        var tr = body.lastElementChild.cloneNode(true), i = body.children.length;
        tr.querySelectorAll('input,select').forEach(function (el) { el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']'); if (el.tagName === 'INPUT') { el.value = ''; el.readOnly = false; } });
        body.appendChild(tr); calc();
    });
})();
</script>
@endpush
