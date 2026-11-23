@extends('layouts.admin')
@section('title', $bill ? 'Edit ' . $bill->ra_no : 'New RA bill')

@section('content')
@php
    $c = $contract;
    $cv = (float) $c->contract_value;
    $sumContract = collect($lines)->sum('contract_amount');
@endphp
<x-ins.page :title="$bill ? 'Edit ' . $bill->ra_no : 'New RA bill'" :eyebrow="$c->contract_no . ' · ' . $c->project?->name . ' · ' . $c->client?->user?->name"
            subtitle="Enter the cumulative % complete for each line. The bill is the increase since the last bill - suggested values come from the site schedule.">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($bill?->status === 'disputed')<div class="alert alert-warning"><b>Client disputed:</b> {{ $bill->client_comment }}</div>@endif

    <form method="POST" action="{{ $bill ? route('admin.client-ra-bills.update', $bill) : route('admin.client-ra-bills.store', $c) }}" id="cra-form">
        @csrf @if($bill) @method('PUT') @endif
        <div class="ins-grid ins-g-main" style="align-items:start">
            <x-ins.panel title="Measurement" :sub="'Contract ' . inr($cv) . ($sumContract != $cv ? ' + variations ' . inr($sumContract - $cv) : '') . ' · billed so far ' . inr($previousGross)" :flush="true">
                <div class="ins-table-wrap">
                    <table class="ins-table" id="cra-lines">
                        <thead><tr><th>Line</th><th class="text-end">Value</th><th class="text-end">Previous</th><th class="text-end" style="width:120px">Cumulative %</th><th class="text-end">This bill</th></tr></thead>
                        <tbody>
                        @foreach($lines as $l)
                            @php $key = $l['variation_id'] ? 'v' . $l['variation_id'] : 'w' . $l['wbs_id']; $val = old('cumulative.' . $key, $l['suggested_pct']); @endphp
                            <tr>
                                <td>{{ $l['description'] }}@if($l['variation_id']) <span class="os-pill is-info">variation</span>@endif</td>
                                <td class="text-end">{{ inr($l['contract_amount']) }}</td>
                                <td class="text-end os-muted">{{ rtrim(rtrim(number_format($l['previous_pct'], 2), '0'), '.') }}%</td>
                                <td><input type="number" step="0.01" min="{{ $l['previous_pct'] }}" max="100" name="cumulative[{{ $key }}]" value="{{ $val }}"
                                           class="form-control form-control-sm text-end pct" data-value="{{ $l['contract_amount'] }}" data-prev="{{ $l['previous_pct'] }}"></td>
                                <td class="text-end amt"></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="4" class="text-end">Work done this bill</th><th class="text-end" id="t-gross"></th></tr></tfoot>
                    </table>
                </div>
            </x-ins.panel>

            <x-ins.panel title="Bill">
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label">Period from</label><input type="date" name="period_from" class="form-control" value="{{ old('period_from', $bill?->period_from?->toDateString() ?? $periodFrom) }}"></div>
                    <div class="col-6"><label class="form-label">Period to *</label><input type="date" name="period_to" class="form-control" required max="{{ today()->toDateString() }}" value="{{ old('period_to', $bill?->period_to?->toDateString() ?? today()->toDateString()) }}"></div>
                </div>
                <table class="table table-sm mb-2">
                    <tr><td>Work done</td><td class="text-end fw-semibold" id="s-gross"></td></tr>
                    <tr><td>+ GST {{ (float) $c->gst_rate }}%</td><td class="text-end" id="s-gst"></td></tr>
                    <tr><td>− Advance recovery <span class="os-muted">({{ (float) $c->advance_pct }}%, {{ inr($advance) }} left)</span></td><td class="text-end ins-neg" id="s-adv"></td></tr>
                    <tr><td>− Retention {{ (float) $c->retention_pct }}%</td><td class="text-end ins-neg" id="s-ret"></td></tr>
                    <tr class="fw-bold"><td>Net receivable</td><td class="text-end" id="s-net"></td></tr>
                    @if($c->client?->tds_applicable)<tr><td class="os-muted">Client will deduct TDS {{ (float) ($c->client->tds_rate ?? 2) }}%</td><td class="text-end os-muted" id="s-tds"></td></tr>@endif
                </table>
                <label class="form-check mb-3"><input type="checkbox" name="is_final" value="1" class="form-check-input" id="is-final" @checked(old('is_final', $bill?->is_final))> Final bill (recovers the whole remaining advance)</label>
                <div class="d-grid gap-2">
                    <button name="submit" value="1" class="ins-btn ins-btn-primary"><i class="fa-solid fa-paper-plane"></i> Save & send to client</button>
                    <button class="ins-btn">Save draft</button>
                    <a href="{{ $bill ? route('admin.client-ra-bills.show', $bill) : route('admin.client-ra-bills.index') }}" class="ins-btn">Cancel</a>
                </div>
            </x-ins.panel>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var advPct = {{ (float) $c->advance_pct }}, retPct = {{ (float) $c->retention_pct }}, gstPct = {{ (float) $c->gst_rate }}, advLeft = {{ $advance }},
        tdsPct = {{ $c->client?->tds_applicable ? (float) ($c->client->tds_rate ?? 2) : 0 }};
    var t = document.getElementById('cra-lines'), fin = document.getElementById('is-final');
    function set(id, v) { var e = document.getElementById(id); if (e) e.textContent = Insights.inr(v); }
    function calc() {
        var g = 0;
        t.querySelectorAll('.pct').forEach(function (i) {
            var a = (parseFloat(i.dataset.value) || 0) * ((parseFloat(i.value) || 0) - parseFloat(i.dataset.prev)) / 100;
            g += a; i.closest('tr').querySelector('.amt').textContent = Math.abs(a) >= 1 ? Insights.inr(a) : '';
            i.classList.toggle('is-invalid', (parseFloat(i.value) || 0) < parseFloat(i.dataset.prev) || parseFloat(i.value) > 100);
        });
        var adv = fin.checked ? advLeft : Math.min(advLeft, g * advPct / 100), ret = g * retPct / 100, gst = g * gstPct / 100;
        set('t-gross', g); set('s-gross', g); set('s-gst', gst); set('s-adv', adv); set('s-ret', ret); set('s-net', g + gst - adv - ret); set('s-tds', g * tdsPct / 100);
    }
    t.addEventListener('input', calc); fin.addEventListener('change', calc); calc();
})();
</script>
@endpush
