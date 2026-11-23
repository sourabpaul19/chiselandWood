@extends('layouts.admin')
@section('title', $quotation->exists ? 'Edit ' . $quotation->quotation_no : 'New quotation')

@section('content')
@php
    $v = fn ($k) => old($k, $quotation->{$k});
    $d = fn ($k) => old($k, $quotation->{$k} ? $quotation->{$k}->format('Y-m-d') : '');
    $schedule = old('schedule', $quotation->payment_schedule ?: []);
    $states = ['WB' => 'West Bengal', 'OD' => 'Odisha', 'JH' => 'Jharkhand', 'BR' => 'Bihar', 'AS' => 'Assam', 'SK' => 'Sikkim', 'MH' => 'Maharashtra', 'DL' => 'Delhi', 'KA' => 'Karnataka', 'TN' => 'Tamil Nadu', 'TS' => 'Telangana', 'GJ' => 'Gujarat', 'UP' => 'Uttar Pradesh', 'RJ' => 'Rajasthan', 'KL' => 'Kerala', 'HR' => 'Haryana', 'PB' => 'Punjab'];
@endphp
<x-ins.page :title="$quotation->exists ? 'Edit ' . $quotation->quotation_no : 'New quotation'" eyebrow="Quotations" :printable="false"
            :subtitle="'From ' . $estimate->estimate_no . ' V' . $version->version_no . ' (approved) · selling value ' . inr($version->selling_value) . ' excl. GST'">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $quotation->exists ? route('admin.quotations.update', $quotation) : route('admin.quotations.store') }}">
        @csrf @if($quotation->exists) @method('PUT') @endif
        <input type="hidden" name="estimate_id" value="{{ $estimate->id }}">
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:16px;min-width:0">
                <x-ins.panel title="Addressed to">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Name *</label><input name="to_name" class="form-control" required value="{{ $v('to_name') }}"></div>
                        <div class="col-md-6"><label class="form-label">Company</label><input name="to_company" class="form-control" value="{{ $v('to_company') }}"></div>
                        <div class="col-12"><label class="form-label">Address</label><input name="to_address" class="form-control" value="{{ $v('to_address') }}"></div>
                        <div class="col-md-6"><label class="form-label">State <small class="text-muted">(decides CGST+SGST or IGST)</small></label>
                            <select name="to_state" class="form-select">@foreach($states as $k => $s)<option value="{{ $k }}" @selected($v('to_state') === $k)>{{ $s }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">GSTIN</label><input name="to_gstin" class="form-control text-uppercase" maxlength="15" value="{{ $v('to_gstin') }}"></div>
                        <div class="col-12"><label class="form-label">Subject *</label><input name="subject" class="form-control" required value="{{ $v('subject') }}"></div>
                    </div>
                </x-ins.panel>

                <x-ins.panel title="Letter & scope">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label">Cover letter</label><textarea name="cover_letter" rows="5" class="form-control">{{ $v('cover_letter') }}</textarea></div>
                        <div class="col-12"><label class="form-label">Scope of work</label><textarea name="scope" rows="3" class="form-control">{{ $v('scope') }}</textarea></div>
                        <div class="col-md-6"><label class="form-label">Exclusions <small class="text-muted">(one per line)</small></label><textarea name="exclusions" rows="5" class="form-control">{{ $v('exclusions') }}</textarea></div>
                        <div class="col-md-6"><label class="form-label">Assumptions <small class="text-muted">(one per line)</small></label><textarea name="assumptions" rows="5" class="form-control">{{ $v('assumptions') }}</textarea></div>
                    </div>
                </x-ins.panel>

                <x-ins.panel title="Payment schedule" sub="Must add up to 100%">
                    <table class="os-rows" id="sched">
                        <tbody>
                        @foreach(array_values($schedule) + array_fill(count($schedule), max(0, 6 - count($schedule)), ['milestone' => '', 'percent' => '']) as $i => $row)
                            <tr><td class="os-handle">{{ $i + 1 }}</td>
                                <td><input name="schedule[{{ $i }}][milestone]" value="{{ $row['milestone'] ?? '' }}" class="form-control form-control-sm" placeholder="Milestone"></td>
                                <td style="width:120px"><div class="input-group input-group-sm"><input type="number" step="0.5" min="0" max="100" name="schedule[{{ $i }}][percent]" value="{{ $row['percent'] ?? '' }}" class="form-control sched-pct"><span class="input-group-text">%</span></div></td></tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="text-end mt-2 os-muted">Total: <b id="sched-total">0</b>%</div>
                </x-ins.panel>

                <x-ins.panel title="Terms">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label">Timeline</label><input name="timeline" class="form-control" maxlength="500" value="{{ $v('timeline') }}"></div>
                        <div class="col-md-6"><label class="form-label">Warranty</label><textarea name="warranty" rows="3" class="form-control">{{ $v('warranty') }}</textarea></div>
                        <div class="col-md-6"><label class="form-label">Variation terms</label><textarea name="variation_terms" rows="3" class="form-control">{{ $v('variation_terms') }}</textarea></div>
                        <div class="col-12"><label class="form-label">Terms &amp; conditions <small class="text-muted">(one per line)</small></label><textarea name="terms" rows="5" class="form-control">{{ $v('terms') }}</textarea></div>
                    </div>
                </x-ins.panel>
            </div>

            <div style="display:grid;gap:16px">
                <x-ins.panel title="Price">
                    <div class="row g-3">
                        <div class="col-6"><label class="form-label">Date *</label><input type="date" name="quotation_date" class="form-control" required value="{{ $d('quotation_date') }}"></div>
                        <div class="col-6"><label class="form-label">Valid until *</label><input type="date" name="valid_until" class="form-control" required value="{{ $d('valid_until') }}"></div>
                        <div class="col-6"><label class="form-label">Discount (₹)</label><input type="number" min="0" step="1" name="discount_amount" id="q-disc" class="form-control" value="{{ (float) $v('discount_amount') ?: '' }}"></div>
                        <div class="col-6"><label class="form-label">GST %</label><select name="gst_rate" id="q-gst" class="form-select">@foreach([18, 12, 28, 5, 0] as $g)<option value="{{ $g }}" @selected((float) $v('gst_rate') == $g)>{{ $g }}%</option>@endforeach</select></div>
                        <div class="col-12"><label class="form-check"><input type="checkbox" name="show_rates" value="1" class="form-check-input" @checked(old('show_rates', $quotation->exists ? $quotation->show_rates : true))> Show item rates (untick for section totals only)</label></div>
                    </div>
                    <dl class="os-kv mt-3">
                        <dt>BOQ value</dt><dd>{{ inr($version->selling_value) }}</dd>
                        <dt>Taxable</dt><dd id="q-sub">—</dd>
                        <dt>GST</dt><dd id="q-tax">—</dd>
                        <dt>Total</dt><dd class="fw-semibold" id="q-total">—</dd>
                        <dt>Margin</dt><dd id="q-margin">—</dd>
                    </dl>
                </x-ins.panel>
                <div class="d-flex gap-2 justify-content-end">
                    <a href="{{ $quotation->exists ? route('admin.quotations.show', $quotation) : route('admin.estimates.show', $estimate) }}" class="ins-btn">Cancel</a>
                    <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ $quotation->exists ? 'Save' : 'Create draft' }}</button>
                </div>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var sell = {{ (float) $version->selling_value }}, cost = {{ (float) $version->total_cost }};
    function price() {
        var disc = parseFloat(document.getElementById('q-disc').value) || 0, gst = parseFloat(document.getElementById('q-gst').value) || 0;
        var sub = Math.max(0, sell - disc), tax = sub * gst / 100;
        document.getElementById('q-sub').textContent = Insights.inr(sub);
        document.getElementById('q-tax').textContent = Insights.inr(tax);
        document.getElementById('q-total').textContent = Insights.inr(sub + tax);
        var m = sub > 0 ? (sub - cost) / sub * 100 : 0;
        var el = document.getElementById('q-margin'); el.textContent = m.toFixed(1) + '%'; el.className = m < 10 ? 'ins-neg' : (m < 18 ? 'ins-warn' : 'ins-pos');
    }
    function sched() {
        var t = 0; document.querySelectorAll('.sched-pct').forEach(function (i) { t += parseFloat(i.value) || 0; });
        var el = document.getElementById('sched-total'); el.textContent = t; el.className = Math.abs(t - 100) < 0.01 || t === 0 ? 'ins-pos' : 'ins-neg';
    }
    document.addEventListener('input', function (e) { if (e.target.id === 'q-disc') price(); if (e.target.classList.contains('sched-pct')) sched(); });
    document.getElementById('q-gst').addEventListener('change', price);
    price(); sched();
})();
</script>
@endpush
