@extends('layouts.admin')
@section('title', 'New RFQ')

@section('content')
@php
    $lines = old('items', $indent ? $indent->items->where('inventory_item_id', '!=', null)->filter(fn ($i) => $i->balanceToOrder() > 0)
        ->map(fn ($i) => ['inventory_item_id' => $i->inventory_item_id, 'quantity' => $i->balanceToOrder(), 'indent_item_id' => $i->id])->values()->all() : [[]]);
    $preVendors = old('vendor_ids', $indent ? $indent->items->pluck('item.vendor_id')->filter()->unique()->values()->all() : []);
@endphp
<x-ins.page title="New request for quotation" eyebrow="RFQs" :printable="false"
            :subtitle="$indent ? 'From ' . $indent->indent_no . ($indent->project ? ' · ' . $indent->project->name : '') : 'Pick the items and the suppliers to ask.'">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($indent && $indent->items->whereNull('inventory_item_id')->count())
        <div class="ins-note mb-3">{{ $indent->items->whereNull('inventory_item_id')->count() }} indent line(s) are not stock items - create them in Inventory first to quote for them.</div>
    @endif

    <form method="POST" action="{{ route('admin.rfqs.store') }}">
        @csrf
        <input type="hidden" name="indent_id" value="{{ $indent?->id }}">
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:16px;min-width:0">
                <x-ins.panel title="Items" :flush="true">
                    <table class="os-rows" id="lines">
                        <tbody>
                        @foreach($lines as $i => $l)
                            <tr>
                                <td class="os-handle">{{ $i + 1 }}</td>
                                <td><select data-n="inventory_item_id" class="form-select form-select-sm" required><option value="">— Item —</option>
                                    @foreach($items as $it)<option value="{{ $it->id }}" @selected(($l['inventory_item_id'] ?? null) == $it->id)>{{ $it->name }} ({{ $it->unit?->short_name }})</option>@endforeach</select>
                                    <input type="hidden" data-n="indent_item_id" value="{{ $l['indent_item_id'] ?? '' }}"></td>
                                <td style="width:130px"><input type="number" step="0.001" min="0.001" data-n="quantity" class="form-control form-control-sm" required value="{{ $l['quantity'] ?? '' }}" placeholder="Qty"></td>
                                <td style="width:40px"><button type="button" class="os-icon-btn row-del"><i class="fa-solid fa-xmark"></i></button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="p-3"><button type="button" class="ins-btn" id="add-line"><i class="fa-solid fa-plus"></i> Add item</button></div>
                </x-ins.panel>
                <x-ins.panel title="Suppliers to ask" sub="Three or more for a fair comparison. Grade A/B first.">
                    <div class="row g-2">
                        @foreach($vendors as $v)
                            <div class="col-md-6">
                                <label class="d-flex gap-2 align-items-center p-2" style="border:1px solid var(--ins-line);border-radius:8px;cursor:pointer">
                                    <input type="checkbox" name="vendor_ids[]" value="{{ $v->id }}" class="form-check-input mt-0" @checked(in_array($v->id, $preVendors))>
                                    <span class="flex-grow-1"><b>{{ $v->displayName() }}</b><span class="os-muted d-block">{{ $v->inventory_vendor_state }}{{ $v->credit_days ? ' · ' . $v->credit_days . ' days credit' : '' }}</span></span>
                                    @if($v->grade)<span class="os-pill is-{{ ['A' => 'pos', 'B' => 'info', 'C' => 'warn', 'D' => 'neg'][$v->grade] }}">{{ $v->grade }}</span>@endif
                                </label>
                            </div>
                        @endforeach
                    </div>
                </x-ins.panel>
            </div>
            <div style="display:grid;gap:16px">
                <x-ins.panel title="RFQ">
                    <div class="d-grid gap-3">
                        <div><label class="form-label">Title *</label><input name="title" class="form-control" required value="{{ old('title', $rfq->title) }}"></div>
                        <div><label class="form-label">Project</label><select name="project_id" class="form-select"><option value="">—</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(old('project_id', $rfq->project_id) == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                        <div><label class="form-label">Deliver to *</label><select name="warehouse_id" class="form-select" required>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id', $rfq->warehouse_id) == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></div>
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label">Quotes by *</label><input type="date" name="quote_due_date" class="form-control" required value="{{ old('quote_due_date', $rfq->quote_due_date?->format('Y-m-d')) }}"></div>
                            <div class="col-6"><label class="form-label">Needed by</label><input type="date" name="required_by" class="form-control" value="{{ old('required_by', $rfq->required_by?->format('Y-m-d')) }}"></div>
                        </div>
                        <div><label class="form-label">Terms</label><textarea name="terms" rows="4" class="form-control">{{ old('terms', $rfq->terms) }}</textarea></div>
                    </div>
                </x-ins.panel>
                <div class="d-flex gap-2 justify-content-end"><a href="{{ route('admin.rfqs.index') }}" class="ins-btn">Cancel</a><button class="ins-btn ins-btn-primary">Create RFQ</button></div>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var body = document.querySelector('#lines tbody'), tpl = body.firstElementChild.cloneNode(true);
    function renumber() { body.querySelectorAll('tr').forEach(function (tr, i) { tr.querySelector('.os-handle').textContent = i + 1; tr.querySelectorAll('[data-n]').forEach(function (el) { el.name = 'items[' + i + '][' + el.dataset.n + ']'; }); }); }
    document.getElementById('add-line').addEventListener('click', function () { var tr = tpl.cloneNode(true); tr.querySelectorAll('input,select').forEach(function (el) { el.value = ''; }); body.appendChild(tr); renumber(); });
    body.addEventListener('click', function (e) { if (e.target.closest('.row-del') && body.children.length > 1) { e.target.closest('tr').remove(); renumber(); } });
    renumber();
})();
</script>
@endpush
