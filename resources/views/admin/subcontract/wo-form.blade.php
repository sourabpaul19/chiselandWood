@extends('layouts.admin')
@section('title', $wo->exists ? 'Edit ' . $wo->wo_no : 'New work order')

@section('content')
@php
    $items = old('items', $wo->exists ? $wo->items->map(fn ($i) => $i->only(['description', 'uom', 'quantity', 'rate']))->all() : []);
    if (!$items) { $items = [['description' => '', 'uom' => '', 'quantity' => '', 'rate' => '']]; }
@endphp
<x-ins.page :title="$wo->exists ? 'Edit ' . $wo->wo_no : 'New work order'" eyebrow="Subcontract" subtitle="Scope, rates and terms for a contractor. Saved as draft, then sent for approval and issued.">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $wo->exists ? route('admin.work-orders.update', $wo) : route('admin.work-orders.store') }}" id="wo-form">
        @csrf @if($wo->exists) @method('PUT') @endif
        <x-ins.panel title="Contractor & project">
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label">Project *</label>
                    <select name="project_id" class="form-select" required onchange="location.href='{{ route('admin.work-orders.create') }}?project='+this.value" @disabled($wo->exists)>
                        <option value="">Choose…</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(old('project_id', $wo->project_id) == $p->id)>{{ $p->name }}</option>@endforeach</select>
                    @if($wo->exists)<input type="hidden" name="project_id" value="{{ $wo->project_id }}">@endif</div>
                <div class="col-md-6"><label class="form-label">Contractor *</label>
                    <select name="vendor_id" class="form-select" required><option value="">Choose…</option>
                        @foreach($vendors as $v)<option value="{{ $v->id }}" @selected(old('vendor_id', $wo->vendor_id) == $v->id)>{{ $v->displayName() }}{{ $v->category ? ' · ' . $v->category->name : '' }}{{ $v->grade ? ' · grade ' . $v->grade : '' }}</option>@endforeach</select></div>
                <div class="col-md-8"><label class="form-label">Title *</label><input name="title" class="form-control" required value="{{ old('title', $wo->title) }}" placeholder="e.g. Carpentry - wardrobes and kitchen"></div>
                <div class="col-md-4"><label class="form-label">WBS line</label><select name="wbs_id" class="form-select"><option value="">—</option>@foreach($wbs as $w)<option value="{{ $w->id }}" @selected(old('wbs_id', $wo->wbs_id) == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label">Scope of work</label><textarea name="scope" rows="3" class="form-control">{{ old('scope', $wo->scope) }}</textarea></div>
                <div class="col-md-3"><label class="form-label">Start *</label><input type="date" name="start_date" class="form-control" required value="{{ old('start_date', $wo->start_date?->format('Y-m-d')) }}"></div>
                <div class="col-md-3"><label class="form-label">Finish *</label><input type="date" name="end_date" class="form-control" required value="{{ old('end_date', $wo->end_date?->format('Y-m-d')) }}"></div>
            </div>
        </x-ins.panel>

        <x-ins.panel title="Rates (BOQ)" sub="Quantities here cap what can be billed - extra work needs a variation">
            @if($boq->isNotEmpty())
                <x-slot:head><div class="dropdown"><button type="button" class="ins-btn dropdown-toggle" data-bs-toggle="dropdown">From estimate</button>
                    <ul class="dropdown-menu dropdown-menu-end" style="max-height:300px;overflow:auto">@foreach($boq as $l)<li><a href="#" class="dropdown-item boq-pick" data-r="{{ json_encode(['description' => $l->name, 'uom' => $l->uom, 'quantity' => (float) $l->quantity, 'rate' => (float) $l->budget_rate]) }}">{{ $l->name }} <span class="os-muted">{{ (float) $l->quantity }} {{ $l->uom }}</span></a></li>@endforeach</ul></div></x-slot:head>
            @endif
            <div class="ins-table-wrap">
                <table class="ins-table" id="wo-items">
                    <thead><tr><th>Description</th><th style="width:100px">Unit</th><th style="width:120px" class="text-end">Qty</th><th style="width:130px" class="text-end">Rate</th><th style="width:140px" class="text-end">Amount</th><th style="width:40px"></th></tr></thead>
                    <tbody>
                    @foreach($items as $i => $r)
                        <tr><td><input name="items[{{ $i }}][description]" class="form-control form-control-sm" value="{{ $r['description'] }}"></td>
                            <td><input name="items[{{ $i }}][uom]" class="form-control form-control-sm" value="{{ $r['uom'] }}"></td>
                            <td><input name="items[{{ $i }}][quantity]" type="number" step="0.001" min="0" class="form-control form-control-sm text-end q" value="{{ $r['quantity'] }}"></td>
                            <td><input name="items[{{ $i }}][rate]" type="number" step="0.01" min="0" class="form-control form-control-sm text-end r" value="{{ $r['rate'] }}"></td>
                            <td class="text-end amt"></td><td><button type="button" class="os-icon-btn rm"><i class="fa-solid fa-xmark"></i></button></td></tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="4"><button type="button" class="ins-btn" id="add-row"><i class="fa-solid fa-plus"></i> Line</button></td><td class="text-end fw-bold" id="wo-total"></td><td></td></tr></tfoot>
                </table>
            </div>
        </x-ins.panel>

        <x-ins.panel title="Commercial terms">
            <div class="row g-3">
                <div class="col-md-2"><label class="form-label">Advance %</label><input type="number" step="0.01" name="advance_pct" class="form-control" value="{{ old('advance_pct', (float) $wo->advance_pct) }}"><div class="form-text">recovered pro-rata from RA bills</div></div>
                <div class="col-md-2"><label class="form-label">Retention %</label><input type="number" step="0.01" name="retention_pct" class="form-control" value="{{ old('retention_pct', (float) $wo->retention_pct) }}"><div class="form-text">held till defects liability ends</div></div>
                <div class="col-md-2"><label class="form-label">GST %</label><select name="gst_rate" class="form-select">@foreach([0, 5, 12, 18, 28] as $g)<option value="{{ $g }}" @selected((float) old('gst_rate', $wo->gst_rate) == $g)>{{ $g }}%</option>@endforeach</select></div>
                <div class="col-md-2"><label class="form-label">TDS %</label><input type="number" step="0.01" name="tds_rate" class="form-control" value="{{ old('tds_rate', (float) $wo->tds_rate) }}"><div class="form-text">194C: 1% individual, 2% firm</div></div>
                <div class="col-md-4"><label class="form-label">Payment terms</label><input name="payment_terms" class="form-control" value="{{ old('payment_terms', $wo->payment_terms) }}" placeholder="e.g. 7 days after certification"></div>
            </div>
        </x-ins.panel>

        <div class="d-flex gap-2 justify-content-end">
            <a href="{{ $wo->exists ? route('admin.work-orders.show', $wo) : route('admin.work-orders.index') }}" class="ins-btn">Cancel</a>
            <button class="ins-btn">Save draft</button>
            <button name="submit" value="1" class="ins-btn ins-btn-primary"><i class="fa-solid fa-paper-plane"></i> Save & send for approval</button>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var tb = document.querySelector('#wo-items tbody'), n = tb.rows.length;
    function calc() {
        var t = 0;
        tb.querySelectorAll('tr').forEach(function (tr) {
            var a = (parseFloat(tr.querySelector('.q').value) || 0) * (parseFloat(tr.querySelector('.r').value) || 0);
            t += a; tr.querySelector('.amt').textContent = a ? Insights.inr(a) : '';
        });
        document.getElementById('wo-total').textContent = Insights.inr(t);
    }
    function add(r) {
        r = r || {}; var i = n++, tr = document.createElement('tr');
        tr.innerHTML = '<td><input name="items[' + i + '][description]" class="form-control form-control-sm"></td><td><input name="items[' + i + '][uom]" class="form-control form-control-sm"></td>' +
            '<td><input name="items[' + i + '][quantity]" type="number" step="0.001" min="0" class="form-control form-control-sm text-end q"></td><td><input name="items[' + i + '][rate]" type="number" step="0.01" min="0" class="form-control form-control-sm text-end r"></td>' +
            '<td class="text-end amt"></td><td><button type="button" class="os-icon-btn rm"><i class="fa-solid fa-xmark"></i></button></td>';
        ['description', 'uom', 'quantity', 'rate'].forEach(function (k) { if (r[k] !== undefined) tr.querySelector('[name$="[' + k + ']"]').value = r[k]; });
        tb.appendChild(tr); calc();
    }
    document.getElementById('add-row').addEventListener('click', function () { add(); });
    tb.addEventListener('input', calc);
    tb.addEventListener('click', function (e) { var b = e.target.closest('.rm'); if (b && tb.rows.length > 1) { b.closest('tr').remove(); calc(); } });
    document.querySelectorAll('.boq-pick').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault(); var r = JSON.parse(a.dataset.r), last = tb.rows[tb.rows.length - 1];
            if (last && !last.querySelector('[name$="[description]"]').value) last.remove();
            add(r);
        });
    });
    calc();
})();
</script>
@endpush
