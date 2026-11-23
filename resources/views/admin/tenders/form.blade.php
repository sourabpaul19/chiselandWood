@extends('layouts.admin')
@section('title', $tender->exists ? 'Edit ' . $tender->tender_no : 'Register tender')

@section('content')
@php
    $v = fn ($k) => old($k, $tender->{$k});
    $dt = fn ($k, $fmt) => old($k, $tender->{$k} ? $tender->{$k}->format($fmt) : '');
@endphp
<x-ins.page :title="$tender->exists ? 'Edit ' . $tender->tender_no : 'Register tender'" eyebrow="Tenders" :printable="false"
            subtitle="Capture the tender terms. After saving, record the GO / NO-GO decision before estimating.">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $tender->exists ? route('admin.tenders.update', $tender) : route('admin.tenders.store') }}">
        @csrf @if($tender->exists) @method('PUT') @endif
        <div class="ins-grid ins-g-main" style="align-items:start">
            <div style="display:grid;gap:16px;min-width:0">
                <x-ins.panel title="Tender">
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label">Title / work *</label><input name="title" class="form-control" required value="{{ $v('title') }}" placeholder="e.g. Interior fit-out of 3rd floor, IT Park Block B"></div>
                        <div class="col-md-4"><label class="form-label">Client's tender ref.</label><input name="reference_no" class="form-control" value="{{ $v('reference_no') }}"></div>
                        <div class="col-md-6"><label class="form-label">Client (from master)</label>
                            <select name="client_id" class="form-select"><option value="">— Not in master yet —</option>
                                @foreach($clients as $c)<option value="{{ $c->id }}" @selected((int) $v('client_id') === $c->id)>{{ $c->company_name ?: $c->user?->name }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">or client name</label><input name="client_name" class="form-control" value="{{ $v('client_name') }}"></div>
                        <div class="col-md-6"><label class="form-label">Linked lead</label>
                            <select name="lead_id" class="form-select"><option value="">—</option>
                                @foreach($leads as $l)<option value="{{ $l->id }}" @selected((int) $v('lead_id') === $l->id)>{{ $l->lead_id }} · {{ $l->project_name ?: ($l->company_name ?: $l->name) }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">Location</label><input name="location" class="form-control" value="{{ $v('location') }}"></div>
                        <div class="col-md-4"><label class="form-label">Tender value (₹)</label><input type="number" min="0" step="1000" name="tender_value" class="form-control" value="{{ $v('tender_value') !== null ? (float) $v('tender_value') : '' }}"></div>
                        <div class="col-md-4"><label class="form-label">Submission deadline</label><input type="datetime-local" name="submission_deadline" class="form-control" value="{{ $dt('submission_deadline', 'Y-m-d\TH:i') }}"></div>
                        <div class="col-md-4"><label class="form-label">Pre-bid meeting</label><input type="date" name="pre_bid_date" class="form-control" value="{{ $dt('pre_bid_date', 'Y-m-d') }}"></div>
                    </div>
                </x-ins.panel>

                <x-ins.panel title="Commercial terms">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label">EMD (₹)</label><input type="number" min="0" step="100" name="emd_amount" class="form-control" value="{{ $v('emd_amount') !== null ? (float) $v('emd_amount') : '' }}"></div>
                        <div class="col-md-4"><label class="form-label">EMD mode</label>
                            <select name="emd_mode" class="form-select"><option value="">—</option>@foreach(\App\Models\Tender::EMD_MODES as $m)<option @selected($v('emd_mode') === $m)>{{ $m }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label">EMD status</label>
                            <select name="emd_status" class="form-select">@foreach(['pending' => 'To be paid', 'paid' => 'Paid', 'refunded' => 'Refunded', 'forfeited' => 'Forfeited', 'not_required' => 'Not required'] as $k => $t)<option value="{{ $k }}" @selected($v('emd_status') === $k)>{{ $t }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label">Security deposit (%)</label><input type="number" min="0" max="100" step="0.5" name="security_deposit_pct" class="form-control" value="{{ $v('security_deposit_pct') !== null ? (float) $v('security_deposit_pct') : '' }}"></div>
                        <div class="col-md-4"><label class="form-label">Bid validity (days)</label><input type="number" min="1" name="validity_days" class="form-control" value="{{ $v('validity_days') }}"></div>
                        <div class="col-md-4"><label class="form-label">Expected margin (%)</label><input type="number" step="0.5" name="expected_margin_pct" class="form-control" value="{{ $v('expected_margin_pct') !== null ? (float) $v('expected_margin_pct') : '' }}"></div>
                        <div class="col-12"><label class="form-label">Payment terms</label><input name="payment_terms" class="form-control" maxlength="500" value="{{ $v('payment_terms') }}" placeholder="e.g. 10% advance against BG, monthly RA bills, 5% retention for 12 months"></div>
                    </div>
                </x-ins.panel>

                <x-ins.panel title="Risk & competition">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label">Risk level</label>
                            <select name="risk_level" class="form-select"><option value="">—</option>@foreach(['low', 'medium', 'high'] as $r)<option value="{{ $r }}" @selected($v('risk_level') === $r)>{{ ucfirst($r) }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label">Win probability (%)</label><input type="number" min="0" max="100" step="5" name="probability" class="form-control" value="{{ $v('probability') }}"></div>
                        <div class="col-md-4"><label class="form-label">Owner</label>
                            <select name="owner_user_id" class="form-select"><option value="">—</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((int) $v('owner_user_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
                        <div class="col-12"><label class="form-label">Competition</label><input name="competition" class="form-control" maxlength="500" value="{{ $v('competition') }}" placeholder="Known bidders"></div>
                        <div class="col-12"><label class="form-label">Risks</label><textarea name="risk_notes" rows="3" class="form-control" placeholder="Tight schedule, LD clause, unclear specs, payment history…">{{ $v('risk_notes') }}</textarea></div>
                    </div>
                </x-ins.panel>
            </div>
            <div>
                <x-ins.panel title="Save">
                    <p class="os-muted">BOQ, drawings and specifications are uploaded on the tender page after saving.</p>
                    <div class="d-flex gap-2 justify-content-end">
                        <a href="{{ $tender->exists ? route('admin.tenders.show', $tender) : route('admin.tenders.index') }}" class="ins-btn">Cancel</a>
                        <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ $tender->exists ? 'Save changes' : 'Register tender' }}</button>
                    </div>
                </x-ins.panel>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection
