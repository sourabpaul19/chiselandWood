@extends('layouts.admin')

@section('content')
@php $heading = 'Signed ' . ($role ? $roles[$role] . ' ' : '') . 'Documents'; @endphp

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>{{ $heading }}</h4>
        <div class="action_area">
            <a href="{{ route('admin.documents.create', ['role' => $role ?? 'client']) }}" class="btn ms-auto">Upload New Document</a>
        </div>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.documents.index', array_filter(['role' => $role])) }}">{{ $role ? $roles[$role] . ' Documents' : 'All Documents' }}</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $heading }}</li>
        </ol>
    </nav>
</div>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link {{ !$role ? 'active' : '' }}" href="{{ route('admin.documents.signed') }}">All</a>
    </li>
    @foreach($roles as $key => $label)
        <li class="nav-item">
            <a class="nav-link {{ $role === $key ? 'active' : '' }}" href="{{ route('admin.documents.signed', ['role' => $key]) }}">{{ $label }}</a>
        </li>
    @endforeach
</ul>

<table class="data_table">
    <thead>
        <tr>
            <th>Title</th>
            <th>Project</th>
            <th>Signed By</th>
            <th>Type</th>
            <th>Signed On</th>
            <th>Signed Document</th>
        </tr>
    </thead>
    <tbody>
        @forelse($documents as $doc)
        <tr>
            <td>{{ $doc->title }}</td>
            <td>{{ $doc->project->name ?? '-' }}</td>
            <td>{{ $doc->user->name ?? '-' }}</td>
            <td>{{ ucfirst($doc->user->role ?? '-') }}</td>
            <td>{{ $doc->updated_at?->format('d-m-Y') }}</td>
            <td>
                @if($doc->signed_file_path)
                    <a href="{{ secure_file_url($doc->signed_file_path) }}" class="btn" target="_blank">Download</a>
                @else
                    -
                @endif
            </td>
        </tr>
        @empty
        <tr><td colspan="6" class="text-center">No signed documents yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
