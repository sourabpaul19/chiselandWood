@extends('layouts.admin')

@section('content')

@php
    $heading   = $role ? $roles[$role] . ' Documents' : 'All Documents';
    $recipient = $role ? $roles[$role] : 'Recipient';
    $keep      = fn (array $extra = []) => array_filter(array_merge(request()->only('role', 'search', 'user_id', 'project_id', 'status'), $extra), fn ($v) => $v !== null && $v !== '');
@endphp

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>{{ $heading }}</h4>
        <div class="action_area">
            <a href="{{ route('admin.documents.signed', array_filter(['role' => $role])) }}" class="btn">View Signed Documents</a>
            <a href="{{ route('admin.documents.create', ['role' => $role ?? 'client']) }}" class="btn btn-theme">
                <i class="fa-solid fa-upload" style="font-size:11px"></i> Upload {{ $role ? $roles[$role] : '' }} Document
            </a>
        </div>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            @if($role)
                <li class="breadcrumb-item"><a href="{{ route('admin.documents.index') }}">Documents</a></li>
            @endif
            <li class="breadcrumb-item active" aria-current="page">{{ $heading }}</li>
        </ol>
    </nav>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

{{-- Client / Contractor switch --}}
<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link {{ !$role ? 'active' : '' }}" href="{{ route('admin.documents.index') }}">All</a>
    </li>
    @foreach($roles as $key => $label)
        <li class="nav-item">
            <a class="nav-link {{ $role === $key ? 'active' : '' }}" href="{{ route('admin.documents.index', ['role' => $key]) }}">{{ $label }} Documents</a>
        </li>
    @endforeach
</ul>

<div class="table_top_header">
    <ul class="status_list">
        <li><a href="{{ route('admin.documents.index', $keep(['status' => null])) }}" class="{{ !request('status') ? 'signed' : '' }}">All ({{ $counts['all'] }})</a></li>
        <li>|</li>
        <li><a href="{{ route('admin.documents.index', $keep(['status' => 'signed'])) }}" class="{{ request('status') == 'signed' ? 'signed' : '' }}">Signed ({{ $counts['signed'] }})</a></li>
        <li>|</li>
        <li><a href="{{ route('admin.documents.index', $keep(['status' => 'unsigned'])) }}" class="{{ request('status') == 'unsigned' ? 'signed' : '' }}">Pending ({{ $counts['unsigned'] }})</a></li>
    </ul>

    <form method="GET" action="{{ route('admin.documents.index') }}" class="search_bar ps-sm-2 d-flex gap-2">
        @foreach(request()->only('role', 'status', 'user_id', 'project_id') as $k => $v)
            @if($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        <input type="search" name="search" class="textbox" value="{{ request('search') }}" placeholder="Search title, project, name..">
        <button type="submit" class="btn">Search</button>
        @if(request('search'))
            <a href="{{ route('admin.documents.index', $keep(['search' => null])) }}" class="btn">Clear</a>
        @endif
    </form>
</div>

<div class="table_top_header">
    <form method="GET" action="{{ route('admin.documents.index') }}" class="filter_bar pe-sm-2 d-flex gap-2">
        @if($role)<input type="hidden" name="role" value="{{ $role }}">@endif
        @if(request('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif

        <select name="status" class="select" onchange="this.form.submit()">
            <option value="">All Status</option>
            <option value="signed" {{ request('status')=='signed' ? 'selected' : '' }}>Signed</option>
            <option value="unsigned" {{ request('status')=='unsigned' ? 'selected' : '' }}>Pending</option>
        </select>

        <select name="user_id" class="select" onchange="this.form.submit()">
            <option value="">All {{ $role ? $roles[$role] . 's' : 'Clients & Contractors' }}</option>
            @foreach($users as $user)
                <option value="{{ $user->id }}" {{ request('user_id')==$user->id ? 'selected' : '' }}>
                    {{ $role ? '' : ucfirst($user->role) . ' - ' }}{{ $user->name }}
                </option>
            @endforeach
        </select>

        <select name="project_id" class="select" onchange="this.form.submit()">
            <option value="">All Projects</option>
            @foreach($projects as $project)
                <option value="{{ $project->id }}" {{ request('project_id')==$project->id ? 'selected' : '' }}>{{ $project->name }}</option>
            @endforeach
        </select>

        @if(request()->hasAny(['status', 'user_id', 'project_id', 'search']))
            <a href="{{ route('admin.documents.index', array_filter(['role' => $role])) }}" class="btn">Reset</a>
        @endif
    </form>
</div>

<table class="data_table">
    <thead>
        <tr>
            <th>ID</th>
            <th>Title</th>
            <th>Project</th>
            <th>{{ $recipient }}</th>
            @unless($role)<th>Type</th>@endunless
            <th>Status</th>
            <th>Uploaded</th>
            <th>Original</th>
            <th>Signed Copy</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        @forelse($documents as $doc)
        <tr>
            <td>{{ $doc->id }}</td>
            <td>{{ $doc->title }}</td>
            <td>{{ $doc->project->name ?? '-' }}</td>
            <td>{{ $doc->user->name ?? '-' }}</td>
            @unless($role)<td>{{ ucfirst($doc->user->role ?? '-') }}</td>@endunless
            <td>
                @if($doc->is_signed)
                    <span style="color:green;">Signed</span>
                    <br><small class="text-muted">{{ $doc->updated_at?->format('d-m-Y') }}</small>
                @else
                    <span style="color:#d9534f;">Pending</span>
                @endif
            </td>
            <td>{{ $doc->created_at?->format('d-m-Y') }}</td>
            <td>
                <a href="{{ secure_file_url($doc->file_path) }}" class="btn" target="_blank">View</a>
            </td>
            <td>
                @if($doc->is_signed && $doc->signed_file_path)
                    <a href="{{ secure_file_url($doc->signed_file_path) }}" class="btn" target="_blank">View Signed</a>
                @else
                    N/A
                @endif
            </td>
            <td>
                @if(!$doc->is_signed)
                    <a href="{{ route('admin.documents.edit', $doc->id) }}" class="btn">Edit</a>
                @else
                    <span class="text-danger">Locked</span>
                @endif
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="{{ $role ? 9 : 10 }}" class="text-center">
                No {{ $role ? strtolower($roles[$role]) . ' ' : '' }}documents found.
            </td>
        </tr>
        @endforelse
    </tbody>
</table>

<div class="mt-3">
    {{ $documents->links() }}
</div>
@endsection
