@extends('layouts.admin')
@section('title', $indent->exists ? 'Edit ' . $indent->indent_no : 'New indent')

@section('content')
@php
    $v = fn ($k) => old($k, $indent->{$k});
    $lines = old('items', $indent->exists ? $indent->items->map(fn ($i) => $i->only(['inventory_item_id', 'procurement_plan_item_id', 'description', 'quantity', 'uom', 'estimated_rate']))->all() : [[]]);
@endphp
<x-ins.page :title="$indent->exists ? 'Edit ' . $indent->indent_no : 'New material indent'" eyebrow="Procurement" :printable="false"
            subtitle="Ask for material for a project or the store. Lines are checked against the project's procurement plan when you save.">
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $indent->exists ? route('admin.indents.update', $indent) : route('admin.indents.store') }}" id="indent-form">
        @csrf @if($indent->exists) @method('PUT') @endif
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:16px;min-width:0">
                <x-ins.panel title="Items" :flush="true">
                    <x-slot:head><span class="os-muted" id="plan-note"></span></x-slot:head>
                    <div class="ins-table-wrap">
                        <table class="os-rows" id="lines">
                            <thead><tr class="os-muted"><th></th><th>Item</th><th style="width:110px">Qty</th><th style="width:80px">Unit</th><th style="width:120px">Est. rate ₹</th><th></th></tr></thead>
                            <tbody>
                            @foreach($lines as $i => $l)
                                <tr>
                                    <td class="os-handle">{{ $i + 1 }}</td>
                                    <td>
                                        <select data-n="inventory_item_id" class="form-select form-select-sm item-pick">
                                            <option value="">— Pick an item —</option>
                                            @foreach($items as $it)<option value="{{ $it->id }}" data-uom="{{ $it->unit?->short_name }}" data-rate="{{ (float) $it->purchase_price }}" @selected(($l['inventory_item_id'] ?? null) == $it->id)>{{ $it->name }}</option>@endforeach
                                        </select>
                                        <input data-n="description" class="form-control form-control-sm mt-1" placeholder="…or describe a non-stock item" value="{{ $l['description'] ?? '' }}">
                                        <input type="hidden" data-n="procurement_plan_item_id" value="{{ $l['procurement_plan_item_id'] ?? '' }}">
                                    </td>
                                    <td><input type="number" step="0.001" min="0" data-n="quantity" class="form-control form-control-sm" value="{{ $l['quantity'] ?? '' }}"></td>
                                    <td><input data-n="uom" class="form-control form-control-sm" value="{{ $l['uom'] ?? '' }}"></td>
                                    <td><input type="number" step="0.01" min="0" data-n="estimated_rate" class="form-control form-control-sm" value="{{ isset($l['estimated_rate']) && (float) $l['estimated_rate'] ? (float) $l['estimated_rate'] : '' }}"></td>
                                    <td><button type="button" class="os-icon-btn row-del"><i class="fa-solid fa-xmark"></i></button></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex gap-2 flex-wrap p-3">
                        <button type="button" class="ins-btn" id="add-line"><i class="fa-solid fa-plus"></i> Add line</button>
                        <div class="dropdown" id="plan-wrap" style="display:none">
                            <button type="button" class="ins-btn" data-bs-toggle="dropdown"><i class="fa-solid fa-list-check"></i> Add from project plan</button>
                            <div class="dropdown-menu" id="plan-menu" style="max-height:320px;overflow:auto;min-width:420px"></div>
                        </div>
                    </div>
                </x-ins.panel>
                <x-ins.panel title="Notes">
                    <textarea name="notes" rows="2" class="form-control" placeholder="Brand preference, delivery instructions…">{{ $v('notes') }}</textarea>
                    <label class="form-label mt-3">If anything is over budget - why?</label>
                    <textarea name="over_budget_reason" rows="2" class="form-control" placeholder="Needed only when a line is above the project plan or not in it">{{ $v('over_budget_reason') }}</textarea>
                </x-ins.panel>
            </div>
            <div style="display:grid;gap:16px">
                <x-ins.panel title="Request">
                    <div class="d-grid gap-3">
                        <div><label class="form-label">Project</label>
                            <select name="project_id" id="f-project" class="form-select"><option value="">Stock / overhead (no project)</option>
                                @foreach($projects as $p)<option value="{{ $p->id }}" @selected((int) $v('project_id') === $p->id)>{{ $p->name }} ({{ $p->project_id }})</option>@endforeach</select></div>
                        <div><label class="form-label">WBS line</label>
                            <select name="wbs_id" class="form-select"><option value="">—</option>@foreach($wbs as $w)<option value="{{ $w->id }}" @selected((int) $v('wbs_id') === $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select>
                            <div class="form-text">Choose the project and save once to load its WBS lines.</div></div>
                        <div><label class="form-label">Deliver to *</label>
                            <select name="warehouse_id" class="form-select" required>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((int) $v('warehouse_id') === $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></div>
                        <div class="row g-2">
                            <div class="col-7"><label class="form-label">Needed by *</label><input type="date" name="required_by" class="form-control" required value="{{ old('required_by', $indent->required_by?->format('Y-m-d')) }}" min="{{ today()->toDateString() }}"></div>
                            <div class="col-5"><label class="form-label">Priority</label><select name="priority" class="form-select"><option value="normal">Normal</option><option value="urgent" @selected($v('priority') === 'urgent')>Urgent</option></select></div>
                        </div>
                    </div>
                </x-ins.panel>
                <div class="d-flex gap-2 justify-content-end flex-wrap">
                    <a href="{{ $indent->exists ? route('admin.indents.show', $indent) : route('admin.indents.index') }}" class="ins-btn">Cancel</a>
                    <button class="ins-btn">Save draft</button>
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
    var body = document.querySelector('#lines tbody'), tpl = body.firstElementChild.cloneNode(true);
    function renumber() {
        body.querySelectorAll('tr').forEach(function (tr, i) {
            tr.querySelector('.os-handle').textContent = i + 1;
            tr.querySelectorAll('[data-n]').forEach(function (el) { el.name = 'items[' + i + '][' + el.dataset.n + ']'; });
        });
    }
    function blank() { var tr = tpl.cloneNode(true); tr.querySelectorAll('input,select').forEach(function (el) { el.value = ''; }); return tr; }
    document.getElementById('add-line').addEventListener('click', function () { body.appendChild(blank()); renumber(); });
    body.addEventListener('click', function (e) { if (e.target.closest('.row-del') && body.children.length > 1) { e.target.closest('tr').remove(); renumber(); } });
    body.addEventListener('change', function (e) {
        if (!e.target.classList.contains('item-pick')) return;
        var o = e.target.selectedOptions[0], tr = e.target.closest('tr');
        if (o && o.value) { tr.querySelector('[data-n=uom]').value = o.dataset.uom || ''; if (!tr.querySelector('[data-n=estimated_rate]').value) tr.querySelector('[data-n=estimated_rate]').value = o.dataset.rate || ''; }
    });
    renumber();

    // Project procurement plan -> quick add budgeted lines
    var proj = document.getElementById('f-project'), menu = document.getElementById('plan-menu'), wrap = document.getElementById('plan-wrap'), note = document.getElementById('plan-note');
    var url = @json(route('admin.indents.plan', ['project' => '__P__']));
    function loadPlan() {
        menu.innerHTML = ''; wrap.style.display = 'none'; note.textContent = '';
        if (!proj.value) return;
        fetch(url.replace('__P__', proj.value), {headers: {Accept: 'application/json'}}).then(function (r) { return r.json(); }).then(function (rows) {
            note.textContent = rows.length ? rows.length + ' budgeted lines in this project\'s plan' : 'This project has no procurement plan - every line will be flagged as unbudgeted';
            rows.forEach(function (p) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'dropdown-item';
                b.textContent = p.name + ' · ' + p.qty + ' ' + (p.uom || '') + (p.wbs ? ' · ' + p.wbs : '') + (p.item_id ? '' : ' (no stock item)');
                b.addEventListener('click', function () {
                    var tr = body.lastElementChild;
                    if (tr.querySelector('[data-n=inventory_item_id]').value || tr.querySelector('[data-n=description]').value) { tr = blank(); body.appendChild(tr); }
                    if (p.item_id) tr.querySelector('[data-n=inventory_item_id]').value = p.item_id; else tr.querySelector('[data-n=description]').value = p.name;
                    tr.querySelector('[data-n=procurement_plan_item_id]').value = p.id;
                    tr.querySelector('[data-n=quantity]').value = p.qty;
                    tr.querySelector('[data-n=uom]').value = p.uom || '';
                    tr.querySelector('[data-n=estimated_rate]').value = p.rate;
                    renumber();
                });
                menu.appendChild(b);
            });
            wrap.style.display = rows.length ? '' : 'none';
        });
    }
    proj.addEventListener('change', loadPlan); loadPlan();
})();
</script>
@endpush
