@extends('layouts.vendor')

@section('content')

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>Your Documents</h4>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('vendor.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item active" aria-current="page">Documents</li>
        </ol>
    </nav>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<table class="data_table">
    <thead>
        <tr>
            <th>Title</th>
            <th>Project</th>
            <th>Received On</th>
            <th>Status</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        @forelse($documents as $doc)
        <tr>
            <td>{{ $doc->title }}</td>
            <td>{{ $doc->project->name ?? '-' }}</td>
            <td>{{ $doc->created_at?->format('d-m-Y') }}</td>
            <td>
                @if($doc->is_signed)
                    <span style="color:green;">Signed</span>
                @else
                    <span style="color:#d9534f;">Awaiting your signature</span>
                @endif
            </td>
            <td>
                <a href="{{ route('vendor.documents.show', $doc->id) }}" class="btn">{{ $doc->is_signed ? 'View' : 'View / Sign' }}</a>
                @if($doc->is_signed && $doc->signed_file_path)
                    <a href="{{ secure_file_url($doc->signed_file_path) }}" class="btn" target="_blank">Signed Copy</a>
                @endif
            </td>
        </tr>
        @empty
        <tr><td colspan="5" class="text-center">No documents have been shared with you yet.</td></tr>
        @endforelse
    </tbody>
</table>
@endsection
