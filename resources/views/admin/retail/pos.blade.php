@extends('layouts.admin')
@section('title', $order ? 'Edit ' . $order->order_no : 'New sale')

@section('content')
@php
    $u = auth()->user();
    $stock = \App\Models\WarehouseStock::whereIn('warehouse_id', $warehouses->pluck('id'))->get()->groupBy('warehouse_id')
        ->map(fn ($g) => $g->pluck('quantity', 'inventory_item_id')->map(fn ($q) => (float) $q));
    $catalogue = $items->map(fn ($i) => ['id' => $i->id, 'sku' => $i->sku, 'barcode' => $i->barcode, 'name' => $i->name, 'cat' => $i->category?->name, 'mrp' => (float) $i->selling_price, 'gst' => (float) ($i->gst_rate ?: 18)])->values();
    $partnerData = $partners->mapWithKeys(fn ($p) => [$p->id => ['type' => $p->type, 'disc' => (float) $p->discount_pct, 'name' => $p->firm ?: $p->name, 'phone' => $p->phone, 'gstin' => $p->gstin, 'state' => $p->state, 'address' => $p->address, 'credit' => $p->type === 'dealer' ? $p->creditAvailable() : null]]);
    $lines = old('lines', $order ? $order->items->map(fn ($l) => ['inventory_item_id' => $l->inventory_item_id, 'quantity' => (float) $l->quantity, 'discount_pct' => (float) $l->discount_pct])->all() : []);
    $ecId = $warehouses->firstWhere('type', 'experience_centre')?->id;
    $companyState = state_code(setting('company_state', 'WB')) ?: 'WB';
@endphp
<x-ins.page :title="$order ? 'Edit ' . $order->order_no : 'New sale'" eyebrow="Experience centre · POS" :printable="false"
            subtitle="Scan a barcode or type a SKU, set quantities and discount. Save as a quotation, or confirm the order straight away.">
    <x-slot:actions><a href="{{ route('admin.retail.orders') }}" class="ins-btn">Orders</a></x-slot:actions>
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $order ? route('admin.retail.orders.update', $order) : route('admin.retail.orders.store') }}" id="posForm">@csrf
        <input type="hidden" name="walk_in_id" value="{{ old('walk_in_id', $order?->walk_in_id ?? $walk?->id) }}">
        <div class="ins-grid ins-g-main" style="align-items:start">
            <x-ins.panel title="Products">
                <div class="d-flex gap-2 mb-2">
                    <input id="scan" class="form-control" placeholder="Scan barcode / type SKU and press Enter" autocomplete="off" list="skuList" autofocus>
                    <datalist id="skuList">@foreach($catalogue as $c)<option value="{{ $c['sku'] }}">{{ $c['name'] }}</option>@endforeach</datalist>
                    <button type="button" class="ins-btn" id="addBtn"><i class="fa-solid fa-plus"></i> Add</button>
                </div>
                <div id="scanMsg" class="small ins-neg mb-2"></div>
                <div class="ins-table-wrap"><table class="ins-table" id="lineTable">
                    <thead><tr><th>Product</th><th class="text-end">MRP</th><th style="width:90px">Qty</th><th style="width:90px">Disc %</th><th class="text-end">Taxable</th><th class="text-end">GST</th><th class="text-end">Stock</th><th></th></tr></thead>
                    <tbody></tbody>
                </table></div>
                <div class="text-end mt-2" style="font-size:14px">
                    <div class="os-muted">MRP <span id="tMrp">0</span> · discount <span id="tDisc">0</span></div>
                    <div>Taxable <b id="tTax">0</b> · GST <b id="tGst">0</b></div>
                    <div style="font-size:20px">Total <b id="tTotal">₹0</b></div>
                    <div id="creditMsg" class="small"></div>
                </div>
            </x-ins.panel>

            <x-ins.panel title="Customer">
                <div class="d-grid gap-2">
                    <div class="d-flex gap-2">
                        <select name="channel" id="channel" class="form-select">@foreach(\App\Models\RetailOrder::CHANNELS as $k => $l)<option value="{{ $k }}" @selected(old('channel', $order?->channel ?? 'counter') === $k)>{{ $l }}</option>@endforeach</select>
                        <input type="date" name="order_date" class="form-control" value="{{ old('order_date', ($order?->order_date ?? today())->toDateString()) }}" max="{{ today()->toDateString() }}">
                    </div>
                    <select name="partner_id" id="partner" class="form-select"><option value="">No dealer / architect</option>
                        @foreach($partners as $p)<option value="{{ $p->id }}" @selected((string) old('partner_id', $order?->partner_id ?? $walk?->partner_id) === (string) $p->id)>{{ \App\Models\Partner::TYPES[$p->type] }} · {{ $p->label() }}</option>@endforeach</select>
                    <input name="customer_name" id="cName" class="form-control" placeholder="Customer name *" required value="{{ old('customer_name', $order?->customer_name ?? $walk?->name) }}">
                    <div class="d-flex gap-2"><input name="customer_phone" id="cPhone" class="form-control" placeholder="Phone" value="{{ old('customer_phone', $order?->customer_phone ?? $walk?->phone) }}">
                        <input name="customer_state" id="cState" class="form-control" style="max-width:90px" placeholder="State" required value="{{ old('customer_state', $order?->customer_state ?? $companyState) }}" title="State code - decides CGST+SGST or IGST"></div>
                    <input name="customer_gstin" id="cGstin" class="form-control" placeholder="GSTIN (business customers)" value="{{ old('customer_gstin', $order?->customer_gstin) }}">
                    <textarea name="delivery_address" id="cAddr" class="form-control" rows="2" placeholder="Delivery address">{{ old('delivery_address', $order?->delivery_address) }}</textarea>
                    <div class="d-flex gap-2">
                        <select name="warehouse_id" id="wh" class="form-select" title="Ship from">@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((int) old('warehouse_id', $order?->warehouse_id ?? $ecId) === $w->id)>{{ $w->name }}</option>@endforeach</select>
                        <select name="salesperson_id" class="form-select">@foreach($sales as $s)<option value="{{ $s->id }}" @selected((int) old('salesperson_id', $order?->salesperson_id ?? $walk?->salesperson_id ?? $u->id) === $s->id)>{{ $s->name }}</option>@endforeach</select>
                    </div>
                    <label class="form-check"><input type="checkbox" name="installation_required" value="1" class="form-check-input" @checked(old('installation_required', $order?->installation_required))> Needs installation</label>
                    <label class="form-check"><input type="checkbox" name="on_credit" id="onCredit" value="1" class="form-check-input" @checked(old('on_credit', $order?->on_credit))> On credit (dealer terms)</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Notes">{{ old('notes', $order?->notes ?? ($walk ? 'Walk-in ' . $walk->visit_no . ': ' . $walk->requirement : '')) }}</textarea>
                    <div class="d-flex gap-2">
                        <button class="ins-btn flex-fill">Save quotation</button>
                        <button class="ins-btn ins-btn-primary flex-fill" name="confirm" value="1">Confirm order</button>
                    </div>
                    <div class="os-muted small">Confirming checks the dealer's credit limit. Stock leaves and the tax invoice is raised at dispatch.</div>
                </div>
            </x-ins.panel>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    const items = {!! json_encode($catalogue) !!};
    const partners = {!! json_encode($partnerData) !!};
    const stock = {!! json_encode($stock) !!};
    let lines = {!! json_encode(array_values($lines)) !!};
    const companyState = {!! json_encode($companyState) !!};
    const byId = Object.fromEntries(items.map(i => [i.id, i]));
    const tbody = document.querySelector('#lineTable tbody');
    const fmt = n => Insights.inr(n);
    const partnerSel = document.getElementById('partner');

    function defaultDisc() { const p = partners[partnerSel.value]; return p && p.type === 'dealer' ? p.disc : 0; }
    function render() {
        tbody.innerHTML = '';
        let mrp = 0, disc = 0, tax = 0, gst = 0;
        const wh = document.getElementById('wh').value;
        lines.forEach((l, i) => {
            const it = byId[l.inventory_item_id]; if (!it) return;
            const q = parseFloat(l.quantity) || 0, d = l.discount_pct === '' || l.discount_pct == null ? defaultDisc() : parseFloat(l.discount_pct);
            const rate = Math.round(it.mrp * (1 - d / 100) * 100) / 100, t = rate * q, g = t * it.gst / 100;
            mrp += it.mrp * q; disc += (it.mrp - rate) * q; tax += t; gst += g;
            const st = (stock[wh] || {})[it.id] || 0;
            tbody.insertAdjacentHTML('beforeend', `<tr>
                <td><b>${it.name}</b><div class="os-muted">${it.sku}${it.cat ? ' · ' + it.cat : ''}</div><input type="hidden" name="lines[${i}][inventory_item_id]" value="${it.id}"></td>
                <td class="text-end">${fmt(it.mrp)}</td>
                <td><input type="number" step="0.01" min="0" class="form-control form-control-sm" name="lines[${i}][quantity]" value="${q}" data-i="${i}" data-f="quantity"></td>
                <td><input type="number" step="0.5" min="0" max="60" class="form-control form-control-sm" name="lines[${i}][discount_pct]" value="${l.discount_pct ?? ''}" placeholder="${defaultDisc()}" data-i="${i}" data-f="discount_pct"></td>
                <td class="text-end">${fmt(t)}</td><td class="text-end os-muted">${it.gst}%</td>
                <td class="text-end ${st < q ? 'ins-neg fw-semibold' : 'os-muted'}">${st}</td>
                <td><button type="button" class="btn btn-sm btn-link text-danger" data-del="${i}" aria-label="Remove">✕</button></td></tr>`);
        });
        document.getElementById('tMrp').textContent = fmt(mrp);
        document.getElementById('tDisc').textContent = fmt(disc);
        document.getElementById('tTax').textContent = fmt(tax);
        document.getElementById('tGst').textContent = fmt(gst) + ((document.getElementById('cState').value || companyState).toUpperCase().slice(0, 2) === companyState ? ' (CGST+SGST)' : ' (IGST)');
        document.getElementById('tTotal').textContent = fmt(tax + gst);
        const p = partners[partnerSel.value], cm = document.getElementById('creditMsg');
        cm.innerHTML = p && p.credit !== null ? `Dealer credit available ${fmt(p.credit)}` + (tax + gst > p.credit ? ' - <span class="ins-neg fw-semibold">this order is over the limit</span>' : '') : '';
    }
    function add(code) {
        code = (code || '').trim(); if (!code) return;
        const it = items.find(i => i.sku === code || i.barcode === code) || items.find(i => i.name.toLowerCase().includes(code.toLowerCase()));
        const msg = document.getElementById('scanMsg');
        if (!it) { msg.textContent = 'No catalogue product for "' + code + '".'; return; }
        msg.textContent = '';
        const ex = lines.find(l => +l.inventory_item_id === it.id);
        ex ? ex.quantity = (parseFloat(ex.quantity) || 0) + 1 : lines.push({inventory_item_id: it.id, quantity: 1, discount_pct: ''});
        render();
    }
    const scan = document.getElementById('scan');
    scan.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); add(scan.value); scan.value = ''; } });
    document.getElementById('addBtn').addEventListener('click', () => { add(scan.value); scan.value = ''; scan.focus(); });
    tbody.addEventListener('change', e => { const t = e.target; if (t.dataset.i !== undefined) { lines[t.dataset.i][t.dataset.f] = t.value; render(); } });
    tbody.addEventListener('click', e => { if (e.target.dataset.del !== undefined) { lines.splice(+e.target.dataset.del, 1); render(); } });
    ['wh', 'cState'].forEach(id => document.getElementById(id).addEventListener('change', render));
    partnerSel.addEventListener('change', () => {
        const p = partners[partnerSel.value];
        if (p && p.type === 'dealer') {
            document.getElementById('channel').value = 'dealer'; document.getElementById('onCredit').checked = true;
            document.getElementById('cName').value = p.name; document.getElementById('cPhone').value = p.phone || '';
            document.getElementById('cGstin').value = p.gstin || ''; document.getElementById('cState').value = p.state || companyState;
            document.getElementById('cAddr').value = p.address || '';
        }
        render();
    });
    document.getElementById('posForm').addEventListener('submit', e => { if (!lines.length) { e.preventDefault(); document.getElementById('scanMsg').textContent = 'Add at least one product.'; } });
    render();
})();
</script>
@endpush
