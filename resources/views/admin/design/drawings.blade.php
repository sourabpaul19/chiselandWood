@extends('layouts.admin')
@section('title', 'Drawing register')

@section('content')
@php
    $rTone = ['submitted' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'superseded' => 'muted'];
    $u = auth()->user();
    $canEdit = $u->hasPermission('design.create');
    $canApprove = $u->hasPermission('design.approve');
@endphp
<x-ins.page title="Drawing register" eyebrow="Design control" export="dwg-table"
            subtitle="Every drawing with its revisions. Only the latest approved revision is current - superseded ones are kept for the record and never issued.">
    <x-slot:actions>
        <form method="GET" class="m-0 d-flex gap-2">
            <select name="project" class="form-select" onchange="this.form.submit()"><option value="">All projects</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected($project?->id === $p->id)>{{ $p->name }}</option>@endforeach</select>
            <select name="discipline" class="form-select" onchange="this.form.submit()"><option value="">All disciplines</option>@foreach(\App\Models\Drawing::DISCIPLINES as $d)<option @selected(request('discipline') === $d)>{{ $d }}</option>@endforeach</select>
        </form>
        @if($canEdit)<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#dwgModal"><i class="fa-solid fa-plus"></i> Drawing</button>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($pending->isNotEmpty())
        <x-ins.panel title="Revisions waiting for approval" :flush="true">
            <table class="ins-table"><thead><tr><th>Drawing</th><th>Project</th><th>Rev</th><th>Change</th><th>File</th>@if($canApprove)<th style="width:380px">Decision</th>@endif</tr></thead><tbody>
            @foreach($pending as $r)
                <tr><td><b>{{ $r->drawing->drawing_no }}</b> {{ $r->drawing->title }}</td><td>{{ $r->drawing->project?->name }}</td><td><span class="os-pill is-warn">{{ $r->revision }}</span></td>
                    <td class="os-muted">{{ $r->change_note ?: '—' }}</td><td><a href="{{ route('admin.drawings.download', $r) }}"><i class="fa-solid fa-download"></i></a></td>
                    @if($canApprove)<td><form method="POST" action="{{ route('admin.drawings.review', $r) }}" class="d-flex gap-2">@csrf
                        <input name="review_comment" class="form-control form-control-sm" placeholder="Comment (needed to reject)">
                        <button name="decision" value="approved" class="ins-btn ins-btn-primary">Approve</button><button name="decision" value="rejected" class="ins-btn os-btn-danger">Reject</button></form></td>@endif</tr>
            @endforeach
            </tbody></table>
        </x-ins.panel>
    @endif

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="dwg-table">
                <thead><tr><th>No.</th><th>Title</th><th>Project</th><th>Discipline</th><th>Current</th><th>Revision history</th><th></th></tr></thead>
                <tbody>
                @forelse($drawings as $d)
                    <tr>
                        <td class="fw-semibold text-nowrap">{{ $d->drawing_no }}</td>
                        <td>{{ $d->title }}</td>
                        <td>{{ $d->project?->name }}</td>
                        <td class="os-muted">{{ $d->discipline }}</td>
                        <td>@if($d->current)<a href="{{ route('admin.drawings.download', $d->current) }}" class="os-pill is-pos" title="Download current"><i class="fa-solid fa-download"></i> Rev {{ $d->current->revision }}</a>
                                <div class="os-muted">{{ $d->current->revision_date?->format('d M Y') }}</div>
                            @else<span class="os-pill is-warn">None approved</span>@endif</td>
                        <td>@foreach($d->revisions as $r)<a href="{{ route('admin.drawings.download', $r) }}" class="os-pill is-{{ $rTone[$r->status] }} me-1 mb-1 d-inline-block" title="{{ ucfirst($r->status) }}{{ $r->change_note ? ' - ' . $r->change_note : '' }}{{ $r->review_comment ? ' · ' . $r->review_comment : '' }}" @if($r->status === 'superseded') style="text-decoration:line-through" @endif>{{ $r->revision }}</a>@endforeach</td>
                        <td class="text-end">@if($canEdit)<button class="ins-btn" data-bs-toggle="modal" data-bs-target="#revModal" data-action="{{ route('admin.drawings.revise', $d) }}" data-name="{{ $d->drawing_no }} · {{ $d->title }}">New revision</button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No drawings registered{{ $project ? ' for ' . $project->name : '' }}.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <p class="ins-foot-note">Green = current approved revision · amber = waiting for approval · struck-through = superseded (download is stamped SUPERSEDED) · red = rejected.</p>
</x-ins.page>

@if($canEdit)
@php $revFields = function () use ($designers) { return view('admin.design._rev-fields', ['designers' => $designers])->render(); }; @endphp
<div class="modal fade" id="dwgModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('admin.drawings.store') }}" enctype="multipart/form-data" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">Register a drawing</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-md-6"><label class="form-label">Project *</label><select name="project_id" class="form-select" required>@foreach($projects as $p)<option value="{{ $p->id }}" @selected($project?->id === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Discipline</label><select name="discipline" class="form-select"><option value="">—</option>@foreach(\App\Models\Drawing::DISCIPLINES as $d)<option>{{ $d }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Drawing no. *</label><input name="drawing_no" class="form-control" required maxlength="40" placeholder="CW-ID-101"></div>
            <div class="col-md-8"><label class="form-label">Title *</label><input name="title" class="form-control" required placeholder="Living room furniture layout"></div>
            {!! $revFields() !!}
        </div></div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Register</button></div>
    </form></div></div>
<div class="modal fade" id="revModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" enctype="multipart/form-data" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">New revision · <span class="rev-name"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-3">{!! $revFields() !!}</div>
            <div class="form-text mt-2">The current revision stays in use until this one is approved.</div></div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Submit for approval</button></div>
    </form></div></div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var m = document.getElementById('revModal'); if (!m) return;
    m.addEventListener('show.bs.modal', function (e) { m.querySelector('form').action = e.relatedTarget.dataset.action; m.querySelector('.rev-name').textContent = e.relatedTarget.dataset.name; });
})();
</script>
@endpush
