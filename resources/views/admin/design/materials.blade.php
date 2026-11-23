@extends('layouts.admin')
@section('title', 'Material approvals')

@section('content')
@php
    $tone = ['proposed' => 'muted', 'sample_submitted' => 'warn', 'designer_approved' => 'info', 'client_approved' => 'pos', 'rejected' => 'neg'];
    $u = auth()->user();
    $canEdit = $u->hasPermission('design.edit');
    $canApprove = $u->hasPermission('design.approve');
@endphp
<x-ins.page title="Material approvals" eyebrow="Design control" export="ma-table"
            subtitle="Proposed → sample submitted → designer approved → client approved (on the client portal). Order only what the client has approved.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <nav class="os-tabs">
        <a href="{{ route('admin.material-approvals.index', request()->except('status')) }}" class="{{ !request('status') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(\App\Models\MaterialApproval::STATUSES as $k => $l)<a href="{{ route('admin.material-approvals.index', ['status' => $k] + request()->except('status')) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ \Illuminate\Support\Str::before($l, ' -') }} <b>{{ $counts[$k] ?? 0 }}</b></a>@endforeach
        <form method="GET" class="ms-auto m-0">@if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
            <select name="project" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All projects</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->name }}</option>@endforeach</select></form>
    </nav>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel :flush="true">
            <div class="ins-table-wrap">
                <table class="ins-table" id="ma-table">
                    <thead><tr><th>MA</th><th>Material</th><th>Project · where</th><th>Status</th><th>Trail</th><th></th></tr></thead>
                    <tbody>
                    @forelse($items as $m)
                        <tr>
                            <td class="fw-semibold">{{ $m->ma_no }}</td>
                            <td><b>{{ $m->material }}</b>{{ $m->brand ? ' · ' . $m->brand : '' }}@if($m->specification)<div class="os-muted">{{ $m->specification }}</div>@endif
                                @foreach($m->photos as $ph)<a href="{{ route('site.photo', $ph) }}" target="_blank" class="me-1"><i class="fa-regular fa-image"></i></a>@endforeach</td>
                            <td>{{ $m->project?->name }}<div class="os-muted">{{ $m->location_use }}</div></td>
                            <td><span class="os-pill is-{{ $tone[$m->status] }}">{{ \App\Models\MaterialApproval::STATUSES[$m->status] }}</span></td>
                            <td class="os-muted" style="font-size:12px">
                                Proposed by {{ $m->proposer?->name }}
                                @if($m->sample_submitted_on)<br>Sample {{ $m->sample_submitted_on->format('d M') }}@endif
                                @if($m->designer_at)<br>{{ $m->designer?->name }}: {{ $m->status === 'rejected' && !$m->client_at ? 'rejected' : 'approved' }}{{ $m->designer_comment ? ' - ' . $m->designer_comment : '' }}@endif
                                @if($m->client_at)<br><b>{{ $m->clientUser?->name }}</b> (client): {{ $m->status === 'client_approved' ? 'approved' : 'rejected' }}{{ $m->client_comment ? ' - “' . $m->client_comment . '”' : '' }}@endif
                            </td>
                            <td class="text-end">
                                @if($m->status === 'proposed' && $canEdit)
                                    <form method="POST" action="{{ route('admin.material-approvals.advance', $m) }}" class="d-inline">@csrf<button name="action" value="sample" class="ins-btn">Sample in</button></form>
                                @elseif($m->status === 'sample_submitted' && $canApprove)
                                    <form method="POST" action="{{ route('admin.material-approvals.advance', $m) }}" class="d-flex gap-1">@csrf
                                        <input name="comment" class="form-control form-control-sm" placeholder="Comment" style="width:130px">
                                        <button name="action" value="designer_approve" class="ins-btn ins-btn-primary">Approve</button><button name="action" value="reject" class="ins-btn os-btn-danger">Reject</button></form>
                                @elseif($m->status === 'designer_approved')<span class="os-muted">with client</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="ins-empty">No material approvals here.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
        @if($u->hasPermission('design.create'))
            <x-ins.panel title="Propose a material">
                <form method="POST" action="{{ route('admin.material-approvals.store') }}" enctype="multipart/form-data" class="d-grid gap-2">@csrf
                    <select name="project_id" class="form-select" required>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->name }}</option>@endforeach</select>
                    <input name="material" class="form-control" required placeholder="Material - e.g. Matt laminate, walnut">
                    <input name="brand" class="form-control" placeholder="Brand / code">
                    <select name="inventory_item_id" class="form-select"><option value="">Linked inventory item…</option>@foreach($inventory as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
                    <input name="location_use" class="form-control" placeholder="Where it is used">
                    <textarea name="specification" rows="2" class="form-control" placeholder="Specification"></textarea>
                    <input type="file" name="photo" accept="image/*" class="form-control">
                    <button class="ins-btn ins-btn-primary">Propose</button>
                </form>
            </x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection
