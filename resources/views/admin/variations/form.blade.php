@extends('layouts.admin')
@section('title', $variation->exists ? 'Edit ' . $variation->variation_no : 'Raise variation')

@section('content')
@php
    $v = fn ($k) => old($k, $variation->{$k});
    $wbs = $contract->project?->wbs ?? collect();
@endphp
<x-ins.page :title="$variation->exists ? 'Edit ' . $variation->variation_no : 'Raise variation'" eyebrow="Variations" :printable="false"
            :subtitle="$contract->contract_no . ' · ' . $contract->title . ' · current value ' . inr($contract->revisedValue())">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $variation->exists ? route('admin.variations.update', $variation) : route('admin.variations.store') }}">
        @csrf @if($variation->exists) @method('PUT') @endif
        <input type="hidden" name="contract_id" value="{{ $contract->id }}">
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:16px;min-width:0">
                <x-ins.panel title="What is changing">
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label">Title *</label><input name="title" class="form-control" required maxlength="255" value="{{ $v('title') }}" placeholder="e.g. Additional study table and wall panelling"></div>
                        <div class="col-md-4"><label class="form-label">Reason *</label>
                            <select name="reason" class="form-select" id="v-reason">@foreach(\App\Models\Variation::REASONS as $k => $t)<option value="{{ $k }}" @selected($v('reason') === $k)>{{ $t }}</option>@endforeach</select></div>
                        <div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="4" class="form-control" placeholder="Scope, specification, where on site, drawings referred to">{{ $v('description') }}</textarea></div>
                        <div class="col-md-6"><label class="form-label">Asked for by (at client)</label><input name="requested_by_name" class="form-control" value="{{ $v('requested_by_name') }}"></div>
                        <div class="col-md-6"><label class="form-label">Asked on</label><input type="date" name="requested_on" class="form-control" value="{{ old('requested_on', $variation->requested_on?->format('Y-m-d')) }}"></div>
                        <div class="col-md-6"><label class="form-label">WBS line</label>
                            <select name="wbs_id" class="form-select"><option value="">—</option>@foreach($wbs as $w)<option value="{{ $w->id }}" @selected((int) $v('wbs_id') === $w->id)>{{ $w->label() }}</option>@endforeach</select></div>
                    </div>
                </x-ins.panel>
                <x-ins.panel title="Client agreement">
                    <label class="form-check"><input type="checkbox" name="client_approved" value="1" class="form-check-input" @checked(old('client_approved', $variation->client_approved))> Client has agreed in writing</label>
                    <input name="client_approval_ref" class="form-control mt-2" maxlength="120" value="{{ $v('client_approval_ref') }}" placeholder="Email / letter / signed VO reference">
                    <label class="form-check mt-3"><input type="checkbox" name="execution_allowed" value="1" class="form-check-input" @checked(old('execution_allowed', $variation->execution_allowed)) @disabled(!$contract->allow_variation_before_approval)>
                        Start the work before internal approval</label>
                    <div class="os-muted">{{ $contract->allow_variation_before_approval ? 'Allowed under this contract for urgent work - the value stays at risk until approved.' : 'Not allowed under this contract - no work until the variation is approved.' }}</div>
                </x-ins.panel>
            </div>
            <div style="display:grid;gap:16px">
                <x-ins.panel title="Value & time">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label">Amount, excl. GST (₹) *</label><input type="number" step="1" name="amount" id="v-amt" class="form-control" required value="{{ $v('amount') !== null ? (float) $v('amount') : '' }}">
                            <div class="form-text">Omissions are saved as a deduction.</div></div>
                        <div class="col-12"><label class="form-label">Our cost to do it (₹)</label><input type="number" step="1" min="0" name="cost_estimate" id="v-cost" class="form-control" value="{{ $v('cost_estimate') !== null ? (float) $v('cost_estimate') : '' }}"></div>
                        <div class="col-12"><label class="form-label">Time impact (days)</label><input type="number" step="1" min="-365" max="365" name="time_impact_days" class="form-control" value="{{ $v('time_impact_days') ?? 0 }}"></div>
                    </div>
                    <dl class="os-kv mt-3 mb-0">
                        <dt>Margin</dt><dd id="v-margin">—</dd>
                        <dt>New value</dt><dd id="v-new" class="fw-semibold">—</dd>
                    </dl>
                </x-ins.panel>
                <div class="d-flex gap-2 justify-content-end flex-wrap">
                    <a href="{{ $variation->exists ? route('admin.variations.show', $variation) : route('admin.contracts.show', $contract) }}" class="ins-btn">Cancel</a>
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
    var base = {{ $contract->revisedValue() }};
    function calc() {
        var amt = parseFloat(document.getElementById('v-amt').value) || 0, cost = parseFloat(document.getElementById('v-cost').value);
        if (document.getElementById('v-reason').value === 'omission' && amt > 0) amt = -amt;
        document.getElementById('v-new').textContent = Insights.inr(base + amt);
        var m = document.getElementById('v-margin');
        m.textContent = amt > 0 && !isNaN(cost) ? ((amt - cost) / amt * 100).toFixed(1) + '%' : '—';
    }
    ['v-amt', 'v-cost', 'v-reason'].forEach(function (id) { document.getElementById(id).addEventListener('input', calc); document.getElementById(id).addEventListener('change', calc); });
    calc();
})();
</script>
@endpush
