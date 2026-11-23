@extends('layouts.admin')
@section('title', $bom->exists ? 'Edit ' . $bom->bom_no : 'New BOM')

@section('content')
@php
    $rows = old('items', $bom->exists ? $bom->items->map(fn ($i) => $i->only(['inventory_item_id', 'quantity', 'scrap_pct']))->all() : []);
    $rows = array_pad($rows, max(6, count($rows) + 2), ['inventory_item_id' => '', 'quantity' => '', 'scrap_pct' => '']);
    $ops = old('ops', $bom->exists ? $bom->operations->map(fn ($o) => $o->only(['name', 'workstation', 'hours', 'rate_per_hour']))->all() : []);
    $ops = array_pad($ops, max(4, count($ops) + 1), ['name' => '', 'workstation' => '', 'hours' => '', 'rate_per_hour' => '']);
@endphp
<x-ins.page :title="$bom->exists ? 'Edit ' . $bom->bom_no : 'New bill of materials'" eyebrow="Factory" :subtitle="$bom->exists ? 'Saving creates version ' . ($bom->version + 1) . '.' : 'Materials per one unit, scrap allowance, and the operations with hours and labour rate.'">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ $bom->exists ? route('admin.boms.update', $bom) : route('admin.boms.store') }}" id="bom-form">@csrf @if($bom->exists) @method('PUT') @endif
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:12px">
                <x-ins.panel title="Product">
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label">Finished product (stock item) *</label><select name="product_item_id" class="form-select" required>@foreach($items as $i)<option value="{{ $i->id }}" @selected(old('product_item_id', $bom->product_item_id) == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">BOM name *</label><input name="name" class="form-control" required value="{{ old('name', $bom->name) }}" placeholder="7 ft wardrobe, 3-door, laminate"></div>
                    </div>
                </x-ins.panel>
                <x-ins.panel title="Materials (per unit)" :flush="true">
                    <table class="ins-table" id="mat"><thead><tr><th>Item</th><th style="width:110px" class="text-end">Qty</th><th style="width:90px" class="text-end">Scrap %</th><th class="text-end" style="width:120px">Amount</th></tr></thead><tbody>
                    @foreach($rows as $k => $r)
                        <tr><td><select name="items[{{ $k }}][inventory_item_id]" class="form-select form-select-sm it"><option value="">—</option>@foreach($items as $i)<option value="{{ $i->id }}" data-rate="{{ (float) $i->purchase_price }}" @selected($r['inventory_item_id'] == $i->id)>{{ $i->name }} · {{ inr($i->purchase_price) }}</option>@endforeach</select></td>
                            <td><input type="number" step="0.001" min="0" name="items[{{ $k }}][quantity]" value="{{ $r['quantity'] }}" class="form-control form-control-sm text-end q"></td>
                            <td><input type="number" step="0.5" min="0" max="50" name="items[{{ $k }}][scrap_pct]" value="{{ $r['scrap_pct'] }}" class="form-control form-control-sm text-end sc"></td>
                            <td class="text-end amt"></td></tr>
                    @endforeach
                    </tbody></table>
                </x-ins.panel>
                <x-ins.panel title="Operations (labour per unit)" :flush="true">
                    <table class="ins-table" id="ops"><thead><tr><th>Operation</th><th>Workstation</th><th style="width:90px" class="text-end">Hours</th><th style="width:110px" class="text-end">₹ / hour</th><th class="text-end" style="width:110px">Amount</th></tr></thead><tbody>
                    @foreach($ops as $k => $o)
                        <tr><td><input name="ops[{{ $k }}][name]" value="{{ $o['name'] }}" class="form-control form-control-sm" placeholder="Cutting / edge banding / assembly…"></td>
                            <td><input name="ops[{{ $k }}][workstation]" value="{{ $o['workstation'] }}" class="form-control form-control-sm"></td>
                            <td><input type="number" step="0.25" min="0" name="ops[{{ $k }}][hours]" value="{{ $o['hours'] }}" class="form-control form-control-sm text-end h"></td>
                            <td><input type="number" step="1" min="0" name="ops[{{ $k }}][rate_per_hour]" value="{{ $o['rate_per_hour'] }}" class="form-control form-control-sm text-end r"></td>
                            <td class="text-end oamt"></td></tr>
                    @endforeach
                    </tbody></table>
                </x-ins.panel>
            </div>
            <x-ins.panel title="Costing">
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label">Overhead %</label><input type="number" step="0.5" min="0" name="overhead_pct" class="form-control" id="ovh" value="{{ old('overhead_pct', (float) $bom->overhead_pct) }}"></div>
                    <div class="col-6"><label class="form-label">Target margin %</label><input type="number" step="0.5" min="0" max="90" name="target_margin_pct" class="form-control" id="tm" value="{{ old('target_margin_pct', (float) $bom->target_margin_pct) }}"></div>
                    <div class="col-12"><label class="form-label">Selling price <span class="os-muted">(blank = cost ÷ (1 − margin))</span></label><input type="number" step="1" min="0" name="selling_price" class="form-control" id="sp" value="{{ old('selling_price', $bom->selling_price) }}"></div>
                </div>
                <table class="table table-sm">
                    <tr><td>Material</td><td class="text-end" id="c-mat"></td></tr><tr><td>Labour</td><td class="text-end" id="c-lab"></td></tr><tr><td>Overhead</td><td class="text-end" id="c-ovh"></td></tr>
                    <tr class="fw-bold"><td>Manufacturing cost</td><td class="text-end" id="c-cost"></td></tr><tr><td>Selling price</td><td class="text-end" id="c-price"></td></tr><tr class="fw-semibold"><td>Margin</td><td class="text-end" id="c-margin"></td></tr>
                </table>
                <textarea name="notes" rows="2" class="form-control mb-2" placeholder="Notes">{{ old('notes', $bom->notes) }}</textarea>
                <button class="ins-btn ins-btn-primary w-100">Save BOM</button>
                <a href="{{ route('admin.boms.index') }}" class="ins-btn w-100 mt-2">Cancel</a>
            </x-ins.panel>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var f = document.getElementById('bom-form'), set = function (id, v) { document.getElementById(id).textContent = Insights.inr(v); };
    function calc() {
        var mat = 0, lab = 0;
        f.querySelectorAll('#mat tbody tr').forEach(function (tr) {
            var o = tr.querySelector('.it').selectedOptions[0], rate = o && o.dataset.rate ? parseFloat(o.dataset.rate) : 0,
                a = rate * (parseFloat(tr.querySelector('.q').value) || 0) * (1 + (parseFloat(tr.querySelector('.sc').value) || 0) / 100);
            mat += a; tr.querySelector('.amt').textContent = a ? Insights.inr(a) : '';
        });
        f.querySelectorAll('#ops tbody tr').forEach(function (tr) {
            var a = (parseFloat(tr.querySelector('.h').value) || 0) * (parseFloat(tr.querySelector('.r').value) || 0);
            lab += a; tr.querySelector('.oamt').textContent = a ? Insights.inr(a) : '';
        });
        var ovh = (mat + lab) * (parseFloat(document.getElementById('ovh').value) || 0) / 100, cost = mat + lab + ovh,
            tm = parseFloat(document.getElementById('tm').value) || 0, sp = parseFloat(document.getElementById('sp').value) || (tm < 100 ? cost / (1 - tm / 100) : cost);
        set('c-mat', mat); set('c-lab', lab); set('c-ovh', ovh); set('c-cost', cost); set('c-price', sp);
        document.getElementById('c-margin').textContent = Insights.inr(sp - cost) + (sp ? ' · ' + ((sp - cost) / sp * 100).toFixed(1) + '%' : '');
    }
    f.addEventListener('input', calc); f.addEventListener('change', calc); calc();
})();
</script>
@endpush
