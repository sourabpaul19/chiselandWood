@extends('layouts.admin')
@section('title', \App\Models\MaterialMovement::TYPES[$m->type])

@section('content')
@php
    $t = $m->type;
    $lines = old('items', $prefill ?: [[]]);
    $needsFrom = in_array($t, ['issue', 'transfer', 'wastage'], true);
    $needsTo = in_array($t, ['return', 'transfer', 'adjustment'], true);
    $help = ['issue' => 'Material leaves a store and is charged to the project (WBS & cost code) at FIFO cost.',
        'return' => 'Unused material comes back from site into a store; the project is credited at the rate it was charged.',
        'transfer' => 'Move stock between locations - e.g. central warehouse to a site store. Project cost is not affected.',
        'wastage' => 'Write off damaged or lost material. Tag the project if it happened on site so it counts in the wastage check.',
        'adjustment' => 'Correct a location after a physical count. Use + to add and − to remove.'][$t];
@endphp
<x-ins.page :title="\App\Models\MaterialMovement::TYPES[$t]" eyebrow="Stock movements" :printable="false" :subtitle="$help">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <nav class="os-tabs" style="margin-top:0">
        @foreach(\App\Models\MaterialMovement::TYPES as $k => $label)<a href="{{ route('admin.stock.create', ['type' => $k, 'project' => $m->project_id]) }}" class="{{ $t === $k ? 'is-on' : '' }}">{{ $label }}</a>@endforeach
    </nav>

    <form method="POST" action="{{ route('admin.stock.store') }}" id="mv-form">
        @csrf
        <input type="hidden" name="type" value="{{ $t }}">
        <input type="hidden" name="indent_id" value="{{ $m->indent_id }}">
        <div class="ins-grid ins-g-main" style="align-items:start">
            <x-ins.panel title="Items" :flush="true">
                <table class="os-rows" id="lines">
                    <thead><tr class="os-muted"><th></th><th>Item</th><th style="width:130px">Qty {{ $t === 'adjustment' ? '(+/−)' : '' }}</th><th style="width:120px" class="text-end">Available</th><th>Note</th><th></th></tr></thead>
                    <tbody>
                    @foreach($lines as $i => $l)
                        <tr>
                            <td class="os-handle">{{ $i + 1 }}</td>
                            <td><select data-n="inventory_item_id" class="form-select form-select-sm item-pick" required><option value="">— Item —</option>
                                @foreach($items as $it)<option value="{{ $it->id }}" data-uom="{{ $it->unit?->short_name }}" @selected(($l['inventory_item_id'] ?? null) == $it->id)>{{ $it->name }}</option>@endforeach</select></td>
                            <td><input type="number" step="0.001" data-n="quantity" class="form-control form-control-sm" required value="{{ $l['quantity'] ?? '' }}" @if($t !== 'adjustment') min="0.001" @endif></td>
                            <td class="text-end avail os-muted">—</td>
                            <td><input data-n="note" class="form-control form-control-sm" value="{{ $l['note'] ?? '' }}" maxlength="255"></td>
                            <td><button type="button" class="os-icon-btn row-del"><i class="fa-solid fa-xmark"></i></button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="p-3"><button type="button" class="ins-btn" id="add-line"><i class="fa-solid fa-plus"></i> Add item</button></div>
            </x-ins.panel>
            <div style="display:grid;gap:16px">
                <x-ins.panel title="Details">
                    <div class="d-grid gap-3">
                        <div><label class="form-label">Date *</label><input type="date" name="movement_date" class="form-control" required max="{{ today()->toDateString() }}" value="{{ old('movement_date', $m->movement_date->format('Y-m-d')) }}"></div>
                        @if($needsFrom || $t === 'return')
                            <div><label class="form-label">{{ $t === 'return' ? 'Returned from (site)' : 'From location *' }}</label>
                                <select name="from_warehouse_id" id="f-from" class="form-select" @required($needsFrom)><option value="">—</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected(old('from_warehouse_id', $m->from_warehouse_id) == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></div>
                        @endif
                        @if($needsTo)
                            <div><label class="form-label">{{ $t === 'adjustment' ? 'Location *' : 'To location *' }}</label>
                                <select name="to_warehouse_id" id="f-to" class="form-select" required>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected(old('to_warehouse_id', $m->to_warehouse_id) == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></div>
                        @endif
                        @if(in_array($t, ['issue', 'return', 'wastage', 'transfer'], true))
                            <div><label class="form-label">Project {{ in_array($t, ['issue', 'return'], true) ? '*' : '' }}</label>
                                <select name="project_id" class="form-select" @required(in_array($t, ['issue', 'return'], true))><option value="">—</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(old('project_id', $m->project_id) == $p->id)>{{ $p->name }} ({{ $p->project_id }})</option>@endforeach</select></div>
                        @endif
                        @if($m->project_id && in_array($t, ['issue', 'return', 'wastage'], true))
                            <div><label class="form-label">WBS line</label>
                                <select name="wbs_id" class="form-select"><option value="">—</option>@foreach(\App\Models\ProjectWbs::where('project_id', $m->project_id)->orderBy('sort')->get() as $w)<option value="{{ $w->id }}" @selected(old('wbs_id', $m->wbs_id) == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></div>
                        @endif
                        @if($t === 'issue')
                            <div><label class="form-label">Received at site by *</label><input name="received_by" class="form-control" required maxlength="120" value="{{ old('received_by') }}" placeholder="Site supervisor / employee"></div>
                        @endif
                        <div><label class="form-label">{{ in_array($t, ['wastage', 'adjustment'], true) ? 'Reason *' : 'Purpose' }}</label>
                            <input name="purpose" class="form-control" maxlength="255" @required(in_array($t, ['wastage', 'adjustment'], true)) value="{{ old('purpose') }}"
                                   placeholder="{{ ['issue' => 'e.g. Kitchen carcass, 2nd floor', 'return' => 'e.g. Excess after wardrobes', 'transfer' => 'e.g. Stock for next week', 'wastage' => 'e.g. Sheets broken in unloading', 'adjustment' => 'e.g. Monthly stock count'][$t] }}"></div>
                    </div>
                </x-ins.panel>
                <div class="d-flex gap-2 justify-content-end"><a href="{{ route('admin.stock.movements') }}" class="ins-btn">Cancel</a><button class="ins-btn ins-btn-primary"><i class="fa-solid fa-check"></i> Post</button></div>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var stock = @json($stockMap), body = document.querySelector('#lines tbody'), tpl = body.firstElementChild.cloneNode(true);
    var srcSel = document.getElementById({{ $t === 'adjustment' ? "'f-to'" : "'f-from'" }});
    function renumber() { body.querySelectorAll('tr').forEach(function (tr, i) { tr.querySelector('.os-handle').textContent = i + 1; tr.querySelectorAll('[data-n]').forEach(function (el) { el.name = 'items[' + i + '][' + el.dataset.n + ']'; }); }); }
    function avail() {
        var wh = srcSel ? srcSel.value : '';
        body.querySelectorAll('tr').forEach(function (tr) {
            var item = tr.querySelector('[data-n=inventory_item_id]'), cell = tr.querySelector('.avail'), qty = parseFloat(tr.querySelector('[data-n=quantity]').value) || 0;
            if (!item.value || !wh || {{ $t === 'return' ? 'true' : 'false' }}) { cell.textContent = '—'; return; }
            var have = parseFloat((stock[wh] || {})[item.value] || 0);
            cell.textContent = have + ' ' + (item.selectedOptions[0].dataset.uom || '');
            cell.className = 'text-end avail ' + (qty > have && {{ $t === 'adjustment' ? 'false' : 'true' }} ? 'ins-neg fw-semibold' : 'os-muted');
        });
    }
    document.getElementById('add-line').addEventListener('click', function () { var tr = tpl.cloneNode(true); tr.querySelectorAll('input,select').forEach(function (el) { el.value = ''; }); body.appendChild(tr); renumber(); avail(); });
    body.addEventListener('click', function (e) { if (e.target.closest('.row-del') && body.children.length > 1) { e.target.closest('tr').remove(); renumber(); } });
    document.getElementById('mv-form').addEventListener('input', avail);
    document.getElementById('mv-form').addEventListener('change', avail);
    renumber(); avail();
})();
</script>
@endpush
