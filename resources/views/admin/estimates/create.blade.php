@extends('layouts.admin')
@section('title', 'New estimate')

@section('content')
@php $v = fn ($k, $d = null) => old($k, $estimate->{$k} ?? $d); @endphp
<x-ins.page title="New estimate" eyebrow="Estimates & BOQ" :printable="false"
            subtitle="Set the job and the cost loadings. You build the BOQ on the next screen.">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ route('admin.estimates.store') }}">
        @csrf
        <div class="ins-grid ins-g-main" style="align-items:start">
            <x-ins.panel title="Job">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label">Title *</label><input name="title" class="form-control" required maxlength="255" value="{{ $v('title') }}" placeholder="e.g. 3BHK turnkey interior - Mitra residence"></div>
                    <div class="col-md-6"><label class="form-label">Lead</label>
                        <select name="lead_id" class="form-select"><option value="">—</option>@foreach($leads as $l)<option value="{{ $l->id }}" @selected((int) $v('lead_id') === $l->id)>{{ $l->lead_id }} · {{ $l->project_name ?: ($l->company_name ?: $l->name) }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Client</label>
                        <select name="client_id" class="form-select"><option value="">—</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected((int) $v('client_id') === $c->id)>{{ $c->company_name ?: $c->user?->name }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Tender <small class="text-muted">(GO only)</small></label>
                        <select name="tender_id" class="form-select"><option value="">—</option>@foreach($tenders as $t)<option value="{{ $t->id }}" @selected((int) $v('tender_id') === $t->id)>{{ $t->tender_no }} · {{ $t->title }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Estimator</label>
                        <select name="owner_user_id" class="form-select">@foreach($owners as $o)<option value="{{ $o->id }}" @selected((int) $v('owner_user_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
                    <div class="col-md-8"><label class="form-label">Site location</label><input name="site_location" class="form-control" value="{{ $v('site_location') }}"></div>
                    <div class="col-md-4"><label class="form-label">Area (sq ft)</label><input type="number" min="1" name="area_sqft" class="form-control" value="{{ $v('area_sqft') }}"></div>
                    <div class="col-12"><label class="form-label">Start the BOQ with</label>
                        <select name="wbs_template_id" class="form-select"><option value="">An empty BOQ</option>@foreach($templates as $t)<option value="{{ $t->id }}">One line per WBS section of “{{ $t->name }}” ({{ $t->items_count }})</option>@endforeach</select></div>
                </div>
            </x-ins.panel>
            <div style="display:grid;gap:16px">
                <x-ins.panel title="Cost loadings" sub="Applied on top of direct cost (material + labour + subcontract + transport)">
                    <div class="row g-3">
                        <div class="col-6"><label class="form-label">Site overhead %</label><input type="number" step="0.5" min="0" max="50" name="site_overhead_pct" class="form-control" value="{{ old('site_overhead_pct', 5) }}" required></div>
                        <div class="col-6"><label class="form-label">Corporate overhead %</label><input type="number" step="0.5" min="0" max="50" name="corporate_overhead_pct" class="form-control" value="{{ old('corporate_overhead_pct', 4) }}" required></div>
                        <div class="col-6"><label class="form-label">Contingency %</label><input type="number" step="0.5" min="0" max="50" name="contingency_pct" class="form-control" value="{{ old('contingency_pct', 3) }}" required></div>
                        <div class="col-6"><label class="form-label">Default margin %</label><input type="number" step="0.5" min="-50" max="200" name="margin_pct" class="form-control" value="{{ old('margin_pct', 20) }}" required></div>
                    </div>
                    <p class="os-muted mt-3 mb-0">Selling rate = direct cost × (1 + overheads + contingency) × (1 + margin). Margin can be changed per line.</p>
                </x-ins.panel>
                <div class="d-flex gap-2 justify-content-end">
                    <a href="{{ route('admin.estimates.index') }}" class="ins-btn">Cancel</a>
                    <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-arrow-right"></i> Create & build BOQ</button>
                </div>
            </div>
        </div>
    </form>
</x-ins.page>
@endsection
