@extends('layouts.admin')
@section('title', $type === 'contra' ? 'Contra voucher' : 'Journal voucher')

@section('content')
@php
    $contra = $type === 'contra';
    $choices = $contra ? $accounts->filter(fn ($a) => $a->is_bank || $a->is_cash) : $accounts;
    $rows = old('lines', [[], [], [], []]);
@endphp
<x-ins.page :title="$contra ? 'Contra voucher' : 'Journal voucher'" eyebrow="Accounts"
            :subtitle="$contra ? 'Move money between bank and cash accounts (cash withdrawn, deposited, transfer between banks).' : 'Adjustments that no document covers - provisions, depreciation, corrections. Debits must equal credits.'">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('admin.journals.store') }}">@csrf
        <input type="hidden" name="voucher_type" value="{{ $contra ? 'contra' : 'journal' }}">
        <x-ins.panel>
            <div class="row g-3 mb-3">
                <div class="col-md-3"><label class="form-label">Date *</label><input type="date" name="entry_date" class="form-control" required max="{{ today()->toDateString() }}" value="{{ old('entry_date', today()->toDateString()) }}"></div>
                <div class="col-md-6"><label class="form-label">Narration *</label><input name="narration" class="form-control" required maxlength="500" value="{{ old('narration') }}" placeholder="{{ $contra ? 'Cash withdrawn for site petty cash' : 'Depreciation on tools for October' }}"></div>
                @unless($contra)<div class="col-md-3"><label class="form-label">Project</label><select name="project_id" class="form-select"><option value="">—</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(old('project_id') == $p->id)>{{ $p->name }}</option>@endforeach</select></div>@endunless
            </div>
            <table class="ins-table" id="jv">
                <thead><tr><th>Account</th><th style="width:160px" class="text-end">Debit</th><th style="width:160px" class="text-end">Credit</th><th>Note</th><th style="width:40px"></th></tr></thead>
                <tbody>
                @foreach($rows as $i => $r)
                    <tr><td><select name="lines[{{ $i }}][account_id]" class="form-select form-select-sm"><option value="">—</option>@foreach($choices as $a)<option value="{{ $a->id }}" @selected(($r['account_id'] ?? null) == $a->id)>{{ $a->label() }}</option>@endforeach</select></td>
                        <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit]" value="{{ $r['debit'] ?? '' }}" class="form-control form-control-sm text-end dr"></td>
                        <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit]" value="{{ $r['credit'] ?? '' }}" class="form-control form-control-sm text-end cr"></td>
                        <td><input name="lines[{{ $i }}][note]" value="{{ $r['note'] ?? '' }}" class="form-control form-control-sm"></td>
                        <td><button type="button" class="os-icon-btn rm"><i class="fa-solid fa-xmark"></i></button></td></tr>
                @endforeach
                </tbody>
                <tfoot><tr><td><button type="button" class="ins-btn" id="add"><i class="fa-solid fa-plus"></i> Line</button></td><th class="text-end" id="tdr"></th><th class="text-end" id="tcr"></th><td colspan="2" id="diff"></td></tr></tfoot>
            </table>
        </x-ins.panel>
        <div class="d-flex justify-content-end gap-2"><a href="{{ route('admin.journals.index') }}" class="ins-btn">Cancel</a><button class="ins-btn ins-btn-primary" id="post">Post voucher</button></div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var tb = document.querySelector('#jv tbody'), n = tb.rows.length, tpl = tb.rows[0].cloneNode(true);
    function calc() {
        var d = 0, c = 0;
        tb.querySelectorAll('.dr').forEach(function (i) { d += parseFloat(i.value) || 0; });
        tb.querySelectorAll('.cr').forEach(function (i) { c += parseFloat(i.value) || 0; });
        document.getElementById('tdr').textContent = Insights.inr(d); document.getElementById('tcr').textContent = Insights.inr(c);
        var ok = d > 0 && Math.abs(d - c) < 0.01;
        document.getElementById('diff').innerHTML = ok ? '<span class="ins-pos">Balanced</span>' : '<span class="ins-neg">Difference ' + Insights.inr(Math.abs(d - c)) + '</span>';
        document.getElementById('post').disabled = !ok;
    }
    tb.addEventListener('input', function (e) {   // a line is either debit or credit
        if (e.target.classList.contains('dr') && e.target.value) e.target.closest('tr').querySelector('.cr').value = '';
        if (e.target.classList.contains('cr') && e.target.value) e.target.closest('tr').querySelector('.dr').value = '';
        calc();
    });
    tb.addEventListener('click', function (e) { var b = e.target.closest('.rm'); if (b && tb.rows.length > 2) { b.closest('tr').remove(); calc(); } });
    document.getElementById('add').addEventListener('click', function () {
        var r = tpl.cloneNode(true), i = n++;
        r.querySelectorAll('[name]').forEach(function (el) { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + i + ']'); el.value = ''; });
        tb.appendChild(r);
    });
    calc();
})();
</script>
@endpush
