@extends('layouts.admin')
@section('title', $contract->exists ? 'Edit ' . $contract->contract_no : 'New contract')

@section('content')
@php
    $v = fn ($k) => old($k, $contract->{$k});
    $d = fn ($k) => old($k, $contract->{$k} ? \Carbon\Carbon::parse($contract->{$k})->format('Y-m-d') : '');
    $n = fn ($k) => old($k, $contract->{$k} !== null ? (float) $contract->{$k} : '');
    $live = $contract->exists && $contract->status !== 'draft';
    $canActivate = !$contract->exists && auth()->user()->hasPermission('contracts.approve');
    $lead = $quote?->estimate?->lead;
@endphp
<x-ins.page :title="$contract->exists ? 'Edit ' . $contract->contract_no : 'New contract'" eyebrow="Contracts" :printable="false"
            :subtitle="$quote ? 'From ' . $quote->quotation_no . ' (' . ucfirst($quote->status) . ') · ' . $quote->estimate?->estimate_no . ' V' . $quote->version?->version_no : 'Record the signed LOI, work order or agreement.'">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($quote && !$v('client_id') && $lead)
        <div class="ins-note mb-3"><i class="fa-solid fa-triangle-exclamation"></i> {{ $lead->name }} is still a lead, not a client.
            <a href="{{ route('leads.show', $lead) }}#convert">Convert the lead</a> to create the client and portal login first, then come back - or pick an existing client below.</div>
    @endif

    <form method="POST" action="{{ $contract->exists ? route('admin.contracts.update', $contract) : route('admin.contracts.store') }}">
        @csrf @if($contract->exists) @method('PUT') @endif
        @foreach(['quotation_id', 'estimate_id', 'estimate_version_id', 'lead_id'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $v($k) }}">@endforeach

        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:16px;min-width:0">
                <x-ins.panel title="Contract">
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label">Title *</label><input name="title" class="form-control" required value="{{ $v('title') }}"></div>
                        <div class="col-md-4"><label class="form-label">Type *</label>
                            <select name="contract_type" class="form-select">@foreach(\App\Models\Contract::TYPES as $k => $t)<option value="{{ $k }}" @selected($v('contract_type') === $k)>{{ $t }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">Client *</label>
                            <select name="client_id" class="form-select" @disabled($live) required>
                                <option value="">— Choose —</option>
                                @foreach($clients as $c)<option value="{{ $c->id }}" @selected((int) $v('client_id') === $c->id)>{{ $c->company_name ?: $c->user?->name }}</option>@endforeach
                            </select></div>
                        <div class="col-md-6"><label class="form-label">Client's WO / PO / ref. no.</label><input name="client_reference" class="form-control" maxlength="100" value="{{ $v('client_reference') }}"></div>
                        <div class="col-md-4"><label class="form-label">Contract date *</label><input type="date" name="contract_date" class="form-control" required value="{{ $d('contract_date') }}"></div>
                        <div class="col-md-4"><label class="form-label">Start date</label><input type="date" name="start_date" class="form-control" value="{{ $d('start_date') }}"></div>
                        <div class="col-md-4"><label class="form-label">Completion date</label><input type="date" name="completion_date" class="form-control" value="{{ $d('completion_date') }}"></div>
                        <div class="col-md-6"><label class="form-label">Contract value, excl. GST (₹) *</label><input type="number" min="1" step="1" name="contract_value" class="form-control" required value="{{ $n('contract_value') }}"></div>
                        <div class="col-md-6"><label class="form-label">GST %</label><select name="gst_rate" class="form-select">@foreach([18, 12, 28, 5, 0] as $g)<option value="{{ $g }}" @selected((float) $v('gst_rate') == $g)>{{ $g }}%</option>@endforeach</select></div>
                    </div>
                </x-ins.panel>

                <x-ins.panel title="Commercial terms">
                    <div class="row g-3">
                        <div class="col-md-3"><label class="form-label">Advance %</label><input type="number" step="0.5" min="0" max="100" name="advance_pct" class="form-control" value="{{ $n('advance_pct') }}"></div>
                        <div class="col-md-3"><label class="form-label">Retention %</label><input type="number" step="0.5" min="0" max="25" name="retention_pct" class="form-control" value="{{ $n('retention_pct') }}"></div>
                        <div class="col-md-3"><label class="form-label">Retention released after (days)</label><input type="number" min="0" name="retention_release_days" class="form-control" value="{{ $v('retention_release_days') }}" placeholder="e.g. 365"></div>
                        <div class="col-md-3"><label class="form-label">Payment within (days)</label><input type="number" min="0" name="payment_terms_days" class="form-control" value="{{ $v('payment_terms_days') }}"></div>
                        <div class="col-md-3"><label class="form-label">LD % per week</label><input type="number" step="0.1" min="0" max="10" name="ld_pct_per_week" class="form-control" value="{{ $n('ld_pct_per_week') }}"></div>
                        <div class="col-md-3"><label class="form-label">LD cap %</label><input type="number" step="0.5" min="0" max="100" name="ld_cap_pct" class="form-control" value="{{ $n('ld_cap_pct') }}"></div>
                        <div class="col-md-3"><label class="form-label">Security deposit %</label><input type="number" step="0.5" min="0" max="25" name="security_deposit_pct" class="form-control" value="{{ $n('security_deposit_pct') }}"></div>
                        <div class="col-md-3"><label class="form-label">Warranty (months)</label><input type="number" min="0" max="120" name="warranty_months" class="form-control" value="{{ $v('warranty_months') }}"></div>
                        <div class="col-12"><label class="form-label">Payment terms</label><textarea name="payment_terms" rows="3" class="form-control">{{ $v('payment_terms') }}</textarea></div>
                    </div>
                </x-ins.panel>

                <x-ins.panel title="Guarantees & insurance">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Performance guarantee (₹)</label><input type="number" min="0" step="1" name="performance_guarantee_amount" class="form-control" value="{{ $n('performance_guarantee_amount') }}"></div>
                        <div class="col-md-6"><label class="form-label">PG valid until</label><input type="date" name="pg_expiry_date" class="form-control" value="{{ $d('pg_expiry_date') }}"></div>
                        <div class="col-md-6"><label class="form-label">Insurance policy</label><input name="insurance_policy" class="form-control" maxlength="120" value="{{ $v('insurance_policy') }}" placeholder="CAR / workmen policy no."></div>
                        <div class="col-md-6"><label class="form-label">Insurance valid until</label><input type="date" name="insurance_expiry_date" class="form-control" value="{{ $d('insurance_expiry_date') }}"></div>
                    </div>
                </x-ins.panel>

                <x-ins.panel title="Variation rules">
                    <textarea name="variation_rules" rows="3" class="form-control" placeholder="How changes are priced and approved">{{ $v('variation_rules') }}</textarea>
                    <label class="form-check mt-2"><input type="checkbox" name="allow_variation_before_approval" value="1" class="form-check-input" @checked(old('allow_variation_before_approval', $contract->allow_variation_before_approval))>
                        The client allows urgent variation work to start before the variation is approved</label>
                </x-ins.panel>
            </div>

            <div style="display:grid;gap:16px">
                @if($canActivate)
                    <x-ins.panel title="Create the project" sub="Sets up the project from this contract straight away">
                        <label class="form-check mb-3"><input type="checkbox" name="activate" value="1" class="form-check-input" id="activate" @checked(old('activate', (bool) $quote))> Contract is signed - activate it now</label>
                        <div id="activate-opts" class="d-grid gap-2">
                            <select name="project_type_id" class="form-select"><option value="">Project type…</option>@foreach($projectTypes as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
                            <select name="project_manager_id" class="form-select"><option value="">Project manager…</option>@foreach($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select>
                            <select name="project_director_id" class="form-select"><option value="">Project director…</option>@foreach($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select>
                            <select name="staff_ids[]" class="form-select" multiple size="4" title="Site team">@foreach($staff as $s)<option value="{{ $s->id }}">{{ $s->user?->name }}</option>@endforeach</select>
                            <p class="os-muted mb-0">Creates the project ID, WBS with budgets from the approved estimate, billing schedule from the quotation's payment terms, procurement plan and team - and marks the lead won.</p>
                        </div>
                    </x-ins.panel>
                @elseif(!$contract->exists)
                    <div class="ins-note">You can save this as a draft. A Director activates it, which creates the project.</div>
                @endif
                @if($quote)
                    <x-ins.panel title="From the quotation">
                        <dl class="os-kv">
                            <dt>Quotation</dt><dd><a href="{{ route('admin.quotations.show', $quote) }}">{{ $quote->quotation_no }}</a></dd>
                            <dt>Value</dt><dd>{{ inr($quote->subtotal) }} + GST</dd>
                            <dt>Cost (V{{ $quote->version?->version_no }})</dt><dd>{{ inr($quote->version?->total_cost ?? 0) }}</dd>
                            <dt>Timeline</dt><dd>{{ $quote->timeline ?: '—' }}</dd>
                        </dl>
                    </x-ins.panel>
                @endif
                <div class="d-flex gap-2 justify-content-end">
                    <a href="{{ $contract->exists ? route('admin.contracts.show', $contract) : route('admin.contracts.index') }}" class="ins-btn">Cancel</a>
                    <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ $contract->exists ? 'Save' : 'Save contract' }}</button>
                </div>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var cb = document.getElementById('activate'), opts = document.getElementById('activate-opts');
    if (!cb) return;
    var sync = function () { opts.style.opacity = cb.checked ? 1 : .4; opts.querySelectorAll('select').forEach(function (s) { s.disabled = !cb.checked; }); };
    cb.addEventListener('change', sync); sync();
})();
</script>
@endpush
