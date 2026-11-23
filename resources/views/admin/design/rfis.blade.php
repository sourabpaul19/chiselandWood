@extends('layouts.admin')
@section('title', 'RFIs')

@section('content')
@php
    $tone = ['open' => 'warn', 'under_review' => 'info', 'answered' => 'pos', 'closed' => 'muted'];
    $canEdit = auth()->user()->hasPermission('design.edit');
@endphp
<x-ins.page title="RFIs" eyebrow="Design control" subtitle="Requests for information from site to design: open → under review → answered → closed.">
    <x-slot:actions>
        @if(auth()->user()->hasPermission('design.create'))<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#rfiModal"><i class="fa-solid fa-plus"></i> RFI</button>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <nav class="os-tabs">
        <a href="{{ route('admin.rfis.index', request()->except('status')) }}" class="{{ !request('status') ? 'is-on' : '' }}">Not closed <b>{{ $counts->except('closed')->sum() }}</b></a>
        @foreach(\App\Models\Rfi::STATUSES as $k => $l)<a href="{{ route('admin.rfis.index', ['status' => $k] + request()->except('status')) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ $l }} <b>{{ $counts[$k] ?? 0 }}</b></a>@endforeach
        <form method="GET" class="ms-auto m-0">@if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
            <select name="project" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All projects</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->name }}</option>@endforeach</select></form>
    </nav>

    <div style="display:grid;gap:12px">
        @forelse($rfis as $r)
            <div class="os-card" style="padding:14px 16px">
                <div class="d-flex justify-content-between gap-2 flex-wrap">
                    <div><b>{{ $r->rfi_no }}</b> · {{ $r->subject }}
                        <div class="os-muted">{{ $r->project?->name }}{{ $r->drawing ? ' · ' . $r->drawing->drawing_no : '' }} · raised by {{ $r->raiser?->name }} {{ $r->raised_on?->format('d M') }} · to {{ $r->responsible?->name }} · due {{ $r->due_date?->format('d M') }}</div></div>
                    <span class="os-pill is-{{ $r->isOverdue() ? 'neg' : $tone[$r->status] }}">{{ $r->isOverdue() ? 'Overdue' : \App\Models\Rfi::STATUSES[$r->status] }}</span>
                </div>
                <div class="mt-2" style="white-space:pre-line">{{ $r->question }}</div>
                @if($r->response)<div class="os-step-comment mt-2"><b>{{ $r->responder?->name }}</b> {{ $r->responded_at?->timezone('Asia/Kolkata')->format('d M, h:i A') }}: {{ $r->response }}</div>@endif
                @if($canEdit && $r->status !== 'closed')
                    <form method="POST" action="{{ route('admin.rfis.update', $r) }}" class="d-flex gap-2 mt-2 flex-wrap">@csrf
                        @if(in_array($r->status, ['open', 'under_review']))
                            <input name="response" class="form-control form-control-sm" style="flex:1;min-width:240px" placeholder="Answer">
                            <button name="status" value="answered" class="ins-btn ins-btn-primary">Answer</button>
                            @if($r->status === 'open')<button name="status" value="under_review" class="ins-btn">Mark under review</button>@endif
                        @endif
                        <button name="status" value="closed" class="ins-btn">Close</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="ins-empty">No RFIs here.</div>
        @endforelse
    </div>
</x-ins.page>

<div class="modal fade" id="rfiModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('admin.rfis.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">Raise an RFI</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label">Project *</label><select name="project_id" id="rfi-proj" class="form-select" required>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Drawing</label><select name="drawing_id" id="rfi-dwg" class="form-select"><option value="">—</option>@foreach($drawings as $d)<option value="{{ $d->id }}" data-project="{{ $d->project_id }}">{{ $d->drawing_no }} · {{ $d->title }}</option>@endforeach</select></div>
            <div class="col-12"><label class="form-label">Subject *</label><input name="subject" class="form-control" required></div>
            <div class="col-12"><label class="form-label">Question *</label><textarea name="question" rows="4" class="form-control" required></textarea></div>
            <div class="col-md-6"><label class="form-label">Who answers *</label><select name="responsible_user_id" class="form-select" required>@foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Answer needed by *</label><input type="date" name="due_date" class="form-control" required min="{{ today()->toDateString() }}" value="{{ today()->addDays(2)->toDateString() }}"></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Raise</button></div>
    </form></div></div>
@endsection

@push('scripts')
<script>
(function () {
    var p = document.getElementById('rfi-proj'), d = document.getElementById('rfi-dwg'); if (!p) return;
    function f() { Array.prototype.forEach.call(d.options, function (o) { if (o.dataset.project) o.hidden = o.dataset.project !== p.value; }); if (d.selectedOptions[0] && d.selectedOptions[0].hidden) d.value = ''; }
    p.addEventListener('change', f); f();
})();
</script>
@endpush
