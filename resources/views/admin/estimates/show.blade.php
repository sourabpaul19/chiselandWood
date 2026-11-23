@extends('layouts.admin')
@section('title', $estimate->estimate_no . ' · ' . $estimate->title)

@section('content')
@php
    $u = auth()->user();
    $isCurrent = $version->id === $estimate->current_version_id;
    $vTone = ['draft' => 'muted', 'in_approval' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'superseded' => 'muted'];
    $margin = $version->marginPct();
    $approvedV = $estimate->versions->firstWhere('id', $estimate->approved_version_id);
@endphp
<x-ins.page :title="$estimate->title" eyebrow="Estimates & BOQ" :printable="true" export="boq-table"
            :subtitle="$estimate->estimate_no . ' · ' . $estimate->partyLabel() . ($estimate->site_location ? ' · ' . $estimate->site_location : '') . ($estimate->area_sqft ? ' · ' . number_format($estimate->area_sqft) . ' sq ft' : '')">
    <x-slot:actions>
        <a href="{{ route('admin.estimates.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Estimates</a>
        @if($estimate->versions->count() > 1)<a href="{{ route('admin.estimates.compare', $estimate) }}" class="ins-btn"><i class="fa-solid fa-code-compare"></i> Compare versions</a>@endif
        @if($approvedV && $u->hasPermission('quotations.create'))
            <a href="{{ route('admin.quotations.create', ['estimate' => $estimate->id]) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-file-invoice"></i> Make quotation (V{{ $approvedV->version_no }})</a>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    {{-- Version bar --}}
    <div class="os-tabs" style="margin-top:0">
        @foreach($estimate->versions as $ver)
            <a href="{{ route('admin.estimates.show', [$estimate, 'v' => $ver->version_no]) }}" class="{{ $ver->id === $version->id ? 'is-on' : '' }}" title="{{ $ver->reason }}">
                V{{ $ver->version_no }} <span class="os-pill is-{{ $vTone[$ver->status] ?? 'muted' }}" style="padding:3px 7px;font-size:10.5px">{{ $ver->is_final ? 'Final' : ucfirst(str_replace('_', ' ', $ver->status)) }}</span>
                <b>{{ inr_short($ver->selling_value) }}</b>
            </a>
        @endforeach
    </div>

    @if(!$isCurrent)
        <div class="ins-note mb-3"><i class="fa-solid fa-clock-rotate-left"></i> You are looking at an older version (V{{ $version->version_no }}). It is read-only.
            <a href="{{ route('admin.estimates.show', $estimate) }}">Go to the current version</a>.</div>
    @endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Selling value" :value="inr_short($version->selling_value)" icon="fa-indian-rupee-sign" tone="hero">
            <span>{{ $version->items->count() }} lines · excl. GST</span>
        </x-ins.kpi>
        <x-ins.kpi label="Loaded cost" :value="inr_short($version->total_cost)" icon="fa-coins" tone="info">
            <span>direct {{ inr_short($version->direct_cost) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Margin" :value="$margin === null ? '–' : $margin . '%'" icon="fa-percent" :tone="$margin === null ? null : ($margin < 10 ? 'neg' : ($margin < 18 ? 'warn' : 'pos'))">
            <span>{{ inr($version->marginAmount()) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Rate per sq ft" :value="$estimate->area_sqft ? inr($version->selling_value / $estimate->area_sqft) : '—'" icon="fa-ruler-combined">
            <span>{{ $estimate->area_sqft ? 'on ' . number_format($estimate->area_sqft) . ' sq ft' : 'set the area to see this' }}</span>
        </x-ins.kpi>
    </div>

    @if($isCurrent)
        @include('partials.approval-box', [
            'approval' => $approval,
            'canDecide' => $canDecide,
            'submitRoute' => $version->isEditable() && $u->hasPermission('estimates.edit') ? route('admin.estimates.submit', $estimate) : null,
            'submitLabel' => 'Send V' . $version->version_no . ' for approval',
        ])
    @endif

    {{-- ============================ BOQ ============================ --}}
    <x-ins.panel :title="'Bill of quantities · V' . $version->version_no" :sub="$version->reason ? 'Why this version: ' . $version->reason : null" :flush="true" id="boq">
        <x-slot:head>
            <div class="d-flex gap-2 flex-wrap no-print">
                @if($isCurrent && !$editable && $u->hasPermission('estimates.edit') && in_array($version->status, ['in_approval', 'approved', 'superseded'], true))
                    <button type="button" class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#reviseModal"><i class="fa-solid fa-code-branch"></i> Revise (new version)</button>
                @endif
            </div>
        </x-slot:head>

        @if($editable)
            <form method="POST" action="{{ route('admin.estimates.save-items', $estimate) }}" id="boq-form">
                @csrf
                <div class="d-flex flex-wrap gap-3 align-items-end px-3 pt-3 pb-2" style="border-bottom:1px solid var(--ins-line)">
                    @foreach(['site_overhead_pct' => 'Site overhead', 'corporate_overhead_pct' => 'Corporate overhead', 'contingency_pct' => 'Contingency', 'margin_pct' => 'Default margin'] as $k => $label)
                        <div style="width:150px"><label class="form-label small mb-1">{{ $label }} %</label>
                            <input type="number" step="0.5" name="{{ $k }}" value="{{ (float) $version->{$k} }}" class="form-control form-control-sm boq-pct" required></div>
                    @endforeach
                    <div class="flex-grow-1" style="min-width:260px;position:relative">
                        <label class="form-label small mb-1">Add from rate library</label>
                        <input type="search" id="rate-search" class="form-control form-control-sm" placeholder="Type to search rates - e.g. tile, carpenter, plywood" autocomplete="off">
                        <div id="rate-results" class="dropdown-menu" style="max-height:300px;overflow:auto"></div>
                    </div>
                </div>
                <div class="ins-table-wrap">
                    <table class="ins-table boq-grid" id="boq-table">
                        <thead>
                        <tr>
                            <th style="width:46px">#</th><th style="min-width:150px">WBS</th><th style="min-width:230px">Item &amp; specification</th>
                            <th style="width:90px">Qty</th><th style="width:80px">Unit</th>
                            <th style="width:110px">Material ₹</th><th style="width:70px">Wst %</th><th style="width:100px">Labour ₹</th>
                            <th style="width:100px">Subcon ₹</th><th style="width:100px">Transp. ₹</th><th style="width:80px">Margin %</th>
                            <th class="text-end" style="width:110px">Sell rate</th><th class="text-end" style="width:120px">Amount</th><th style="width:36px"></th>
                        </tr>
                        </thead>
                        <tbody id="boq-body">
                        @foreach($version->items as $i => $it)
                            @include('admin.estimates._row', ['i' => $i, 'it' => $it])
                        @endforeach
                        </tbody>
                        <tfoot>
                        <tr class="fw-semibold">
                            <td colspan="11"><button type="button" class="ins-btn" id="add-line"><i class="fa-solid fa-plus"></i> Add line</button>
                                <span class="os-muted ms-3">Direct <b id="t-direct">—</b> · Loaded cost <b id="t-cost">—</b> · Margin <b id="t-margin">—</b></span></td>
                            <td class="text-end">Total</td><td class="text-end" id="t-sell">—</td><td></td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="d-flex justify-content-between align-items-center p-3 gap-2 flex-wrap" style="position:sticky;bottom:0;background:var(--ins-surface);border-top:1px solid var(--ins-line);z-index:2">
                    <span class="os-muted" id="dirty-note">All changes saved.</span>
                    <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save BOQ</button>
                </div>
            </form>
            <template id="row-tpl">@include('admin.estimates._row', ['i' => '__I__', 'it' => new \App\Models\EstimateItem(['quantity' => 1, 'markup_pct' => $version->margin_pct])])</template>
        @else
            <div class="ins-table-wrap">
                <table class="ins-table" id="boq-table">
                    <thead><tr><th>#</th><th>Item</th><th class="text-end">Qty</th><th>Unit</th><th class="text-end">Material</th><th class="text-end">Labour</th><th class="text-end">Subcon</th><th class="text-end">Transp.</th><th class="text-end">Cost/unit</th><th class="text-end">Margin</th><th class="text-end">Sell rate</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    @foreach($version->items->groupBy(fn ($i) => $i->wbs_code ?: '—') as $code => $group)
                        <tr style="background:var(--ins-canvas)"><td colspan="11" class="fw-semibold">{{ $code !== '—' ? $code . ' · ' : '' }}{{ $group->first()->wbs_name ?: 'General' }}</td><td class="text-end fw-semibold">{{ inr($group->sum('selling_amount')) }}</td></tr>
                        @foreach($group as $it)
                            <tr>
                                <td class="os-muted">{{ $it->item_no }}</td>
                                <td><b>{{ $it->name }}</b>@if($it->specification)<div class="os-muted">{{ $it->specification }}</div>@endif</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format($it->quantity, 3), '0'), '.') }}</td><td>{{ $it->uom }}</td>
                                <td class="text-end">{{ (float) $it->material_rate ? inr($it->material_rate) : '—' }}@if((float) $it->wastage_pct)<div class="os-muted">+{{ (float) $it->wastage_pct }}%</div>@endif</td>
                                <td class="text-end">{{ (float) $it->labour_rate ? inr($it->labour_rate) : '—' }}</td>
                                <td class="text-end">{{ (float) $it->subcontract_rate ? inr($it->subcontract_rate) : '—' }}</td>
                                <td class="text-end">{{ (float) $it->transport_rate ? inr($it->transport_rate) : '—' }}</td>
                                <td class="text-end">{{ inr($it->unit_cost) }}</td>
                                <td class="text-end">{{ (float) $it->markup_pct }}%</td>
                                <td class="text-end">{{ inr($it->selling_rate) }}</td>
                                <td class="text-end fw-semibold">{{ inr($it->selling_amount) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                    <tfoot><tr class="fw-semibold"><td colspan="11" class="text-end">Total (excl. GST)</td><td class="text-end">{{ inr($version->selling_value) }}</td></tr></tfoot>
                </table>
            </div>
            <p class="os-muted px-3 py-2 mb-0">Loadings: site overhead {{ (float) $version->site_overhead_pct }}% · corporate overhead {{ (float) $version->corporate_overhead_pct }}% · contingency {{ (float) $version->contingency_pct }}% · default margin {{ (float) $version->margin_pct }}%.
                {{ $version->locked_at ? 'Frozen ' . $version->locked_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') . '.' : '' }}</p>
        @endif
    </x-ins.panel>

    <div class="ins-grid ins-g-3" style="align-items:start">
        <x-ins.panel title="Cost build-up">
            <div class="ins-chart" style="height:210px"><canvas id="cost-split"></canvas></div>
        </x-ins.panel>
        <x-ins.panel title="By WBS section" :flush="true">
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <tbody>
                    @forelse($byWbs as $code => $w)
                        @php $wm = $w['sell'] > 0 ? round(($w['sell'] - $w['cost']) / $w['sell'] * 100, 1) : null; @endphp
                        <tr><td>{{ $code !== '—' ? $code . ' · ' : '' }}{{ $w['name'] }}<div class="os-muted">{{ $w['lines'] }} lines</div></td>
                            <td class="text-end fw-semibold">{{ inr($w['sell']) }}<div class="os-muted">{{ $wm !== null ? $wm . '% margin' : '' }}</div></td></tr>
                    @empty
                        <tr><td><div class="ins-empty">No lines yet.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
        <div style="display:grid;gap:16px">
            <x-ins.panel title="Versions" sub="Each revision is kept with its reason">
                @foreach($estimate->versions->sortByDesc('version_no') as $ver)
                    <div class="py-2" style="border-bottom:1px solid var(--ins-line)">
                        <div class="d-flex justify-content-between">
                            <a href="{{ route('admin.estimates.show', [$estimate, 'v' => $ver->version_no]) }}" class="fw-semibold">V{{ $ver->version_no }}{{ $ver->is_final ? ' · Final' : '' }}</a>
                            <span>{{ inr($ver->selling_value) }}</span>
                        </div>
                        <div class="os-muted">{{ $ver->creator?->name ?? '—' }} · {{ $ver->created_at->timezone('Asia/Kolkata')->format('d M Y') }} · <span class="os-pill is-{{ $vTone[$ver->status] ?? 'muted' }}" style="padding:2px 7px;font-size:10.5px">{{ ucfirst(str_replace('_', ' ', $ver->status)) }}</span></div>
                        @if($ver->reason)<div class="os-step-comment">{{ $ver->reason }}</div>@endif
                    </div>
                @endforeach
            </x-ins.panel>
            <x-ins.panel title="Links">
                <dl class="os-kv">
                    <dt>Lead</dt><dd>@if($estimate->lead)<a href="{{ route('leads.show', $estimate->lead) }}">{{ $estimate->lead->lead_id }}</a> <span class="os-muted">{{ $estimate->lead->leadStatus?->name }}</span>@else — @endif</dd>
                    <dt>Tender</dt><dd>@if($estimate->tender)<a href="{{ route('admin.tenders.show', $estimate->tender) }}">{{ $estimate->tender->tender_no }}</a>@else — @endif</dd>
                    <dt>Estimator</dt><dd>{{ $estimate->owner?->name ?? '—' }}</dd>
                    <dt>Quotations</dt><dd>@forelse($estimate->quotations as $q)<a href="{{ route('admin.quotations.show', $q) }}" class="d-block">{{ $q->quotation_no }} · {{ ucfirst($q->status) }}</a>@empty — @endforelse</dd>
                </dl>
                @if($u->hasPermission('estimates.delete'))
                    <form method="POST" action="{{ route('admin.estimates.destroy', $estimate) }}" class="mt-3 no-print" onsubmit="return confirm('Move {{ $estimate->estimate_no }} to trash?')">@csrf @method('DELETE')
                        <button class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i> Move to trash</button></form>
                @endif
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>

<div class="modal fade" id="reviseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.estimates.revise', $estimate) }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Revise - create V{{ $estimate->versions->max('version_no') + 1 }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="os-muted">V{{ $version->version_no }} stays exactly as it is. The new version starts as a copy you can edit.
                    @if($version->status === 'in_approval') The pending approval for V{{ $version->version_no }} will be withdrawn.@endif</p>
                <label class="form-label">Reason for the revision *</label>
                <textarea name="reason" rows="3" class="form-control" required minlength="5" maxlength="500" placeholder="e.g. Client dropped the false ceiling in bedrooms; wardrobe laminate changed to acrylic"></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Create new version</button></div>
        </form>
    </div>
</div>
@endsection

@push('styles')
<style>
.boq-grid td { padding: 6px 4px; vertical-align: top; }
.boq-grid { min-width: 1500px; }
.boq-grid [data-f=wbs_code], .boq-grid [data-f=cost_code_id] { width: 175px; }
.boq-grid [data-f=name], .boq-grid [data-f=specification] { min-width: 230px; }
.boq-grid [data-f=quantity] { width: 88px; }
.boq-grid [data-f=uom] { width: 72px; }
.boq-grid [data-f=material_rate], .boq-grid [data-f=labour_rate], .boq-grid [data-f=subcontract_rate], .boq-grid [data-f=transport_rate] { width: 100px; }
.boq-grid [data-f=wastage_pct], .boq-grid [data-f=markup_pct] { width: 66px; }
.boq-grid .form-control, .boq-grid .form-select { font-size: 13px; padding: 4px 6px; }
.boq-grid .boq-spec { margin-top: 3px; font-size: 12px !important; color: var(--ins-muted); }
.boq-grid .calc { padding-top: 10px !important; white-space: nowrap; font-variant-numeric: tabular-nums; }
.boq-grid tr.is-zero .calc-amt { color: var(--ins-warn); }
</style>
@endpush

@push('scripts')
<script>
Insights.donut('cost-split', @json(array_keys($costSplit)), @json(array_map(fn ($v) => round(max(0, $v)), array_values($costSplit))));
@if($editable)
(function () {
    var form = document.getElementById('boq-form'), body = document.getElementById('boq-body'), tpl = document.getElementById('row-tpl').innerHTML;
    var wbs = @json(collect($wbsOptions)->keyBy('code'));
    var fmt = function (n) { return Insights.inr(n); };
    var num = function (el) { var v = parseFloat(el && el.value); return isNaN(v) ? 0 : v; };
    var pct = function (n) { return num(form.querySelector('[name=' + n + ']')); };
    var dirty = false;

    function renumber() {
        body.querySelectorAll('tr').forEach(function (tr, i) {
            tr.querySelector('.row-no').textContent = i + 1;
            tr.querySelectorAll('[data-f]').forEach(function (el) { el.name = 'items[' + i + '][' + el.dataset.f + ']'; });
        });
    }
    function recalc() {
        var factor = 1 + (pct('site_overhead_pct') + pct('corporate_overhead_pct') + pct('contingency_pct')) / 100;
        var tDirect = 0, tCost = 0, tSell = 0;
        body.querySelectorAll('tr').forEach(function (tr) {
            var f = function (k) { return num(tr.querySelector('[data-f=' + k + ']')); };
            var direct = f('material_rate') * (1 + f('wastage_pct') / 100) + f('labour_rate') + f('subcontract_rate') + f('transport_rate');
            var mk = tr.querySelector('[data-f=markup_pct]').value === '' ? pct('margin_pct') : f('markup_pct');
            var loaded = Math.round(direct * factor * 100) / 100;
            var sell = Math.round(loaded * (1 + mk / 100) * 100) / 100;
            var qty = f('quantity');
            tr.querySelector('.calc-rate').textContent = fmt(sell);
            tr.querySelector('.calc-amt').textContent = fmt(sell * qty);
            tr.classList.toggle('is-zero', sell * qty === 0);
            tDirect += direct * qty; tCost += loaded * qty; tSell += sell * qty;
        });
        document.getElementById('t-direct').textContent = fmt(tDirect);
        document.getElementById('t-cost').textContent = fmt(tCost);
        document.getElementById('t-sell').textContent = fmt(tSell);
        document.getElementById('t-margin').textContent = tSell > 0 ? ((tSell - tCost) / tSell * 100).toFixed(1) + '%' : '—';
    }
    function markDirty() { if (!dirty) { dirty = true; document.getElementById('dirty-note').innerHTML = '<span class="ins-warn"><i class="fa-solid fa-circle-exclamation"></i> Unsaved changes</span>'; } }
    function addRow(values) {
        var holder = document.createElement('tbody');
        holder.innerHTML = tpl.replace(/__I__/g, body.children.length);
        var tr = holder.firstElementChild;
        Object.keys(values || {}).forEach(function (k) { var el = tr.querySelector('[data-f=' + k + ']'); if (el && values[k] !== null && values[k] !== undefined) el.value = values[k]; });
        body.appendChild(tr);
        renumber(); recalc(); markDirty();
        return tr;
    }

    form.addEventListener('input', function (e) { if (e.target.closest('#rate-search')) return; recalc(); markDirty(); });
    form.addEventListener('change', function (e) {
        if (e.target.dataset.f === 'wbs_code') {
            var w = wbs[e.target.value], cc = e.target.closest('tr').querySelector('[data-f=cost_code_id]');
            if (w && w.cost_code_id && !cc.value) cc.value = w.cost_code_id;
        }
    });
    form.addEventListener('click', function (e) {
        if (e.target.closest('.row-del')) { e.target.closest('tr').remove(); renumber(); recalc(); markDirty(); }
        if (e.target.closest('.row-dup')) {
            var src = e.target.closest('tr'), vals = {};
            src.querySelectorAll('[data-f]').forEach(function (el) { vals[el.dataset.f] = el.value; });
            var tr = addRow(vals); src.after(tr); renumber(); recalc();
        }
    });
    document.getElementById('add-line').addEventListener('click', function () {
        var last = body.lastElementChild, w = last ? last.querySelector('[data-f=wbs_code]').value : '';
        addRow({wbs_code: w, cost_code_id: w && wbs[w] ? wbs[w].cost_code_id : ''}).querySelector('[data-f=name]').focus();
    });
    form.addEventListener('submit', function () { dirty = false; renumber(); });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    // Rate library search -> new line with the rate in the right column
    var search = document.getElementById('rate-search'), results = document.getElementById('rate-results'), timer;
    var col = {material: 'material_rate', labour: 'labour_rate', subcontract: 'subcontract_rate', equipment: 'transport_rate', transport: 'transport_rate', overhead: 'transport_rate'};
    search.addEventListener('input', function () {
        clearTimeout(timer);
        if (search.value.trim().length < 2) { results.classList.remove('show'); return; }
        timer = setTimeout(function () {
            fetch(@json(route('admin.rates.search')) + '?q=' + encodeURIComponent(search.value.trim()), {headers: {Accept: 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (rows) {
                    results.innerHTML = rows.length ? '' : '<span class="dropdown-item-text os-muted">No matching rates</span>';
                    rows.forEach(function (r) {
                        var a = document.createElement('button'); a.type = 'button'; a.className = 'dropdown-item';
                        a.innerHTML = '<b></b> <span class="os-muted"></span><span class="float-end"></span>';
                        a.querySelector('b').textContent = r.name;
                        a.querySelector('.os-muted').textContent = r.code + ' · ' + r.type;
                        a.querySelector('.float-end').textContent = fmt(r.current_rate) + '/' + r.uom;
                        a.addEventListener('click', function () {
                            var last = body.lastElementChild, w = last ? last.querySelector('[data-f=wbs_code]').value : '';
                            var v = {name: r.name, specification: r.specification || '', uom: r.uom, rate_item_id: r.id, cost_code_id: r.cost_code_id || '', wbs_code: w, quantity: 1};
                            v[col[r.type]] = r.current_rate;
                            if (r.type === 'material') v.wastage_pct = r.wastage_pct;
                            addRow(v).querySelector('[data-f=quantity]').select();
                            results.classList.remove('show'); search.value = '';
                        });
                        results.appendChild(a);
                    });
                    // The panel body scrolls (overflow:auto) and would clip the list - pin it to the viewport under the box.
                    var box = search.getBoundingClientRect();
                    Object.assign(results.style, {position: 'fixed', top: (box.bottom + 2) + 'px', left: box.left + 'px', width: box.width + 'px', zIndex: 1060});
                    results.classList.add('show');
                });
        }, 250);
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('#rate-search, #rate-results')) results.classList.remove('show'); });
    window.addEventListener('scroll', function (e) { if (e.target !== results) results.classList.remove('show'); }, true);

    recalc();
})();
@endif
</script>
@endpush
