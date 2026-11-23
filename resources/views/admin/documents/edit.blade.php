@extends('layouts.admin')

@section('content')

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>Edit Document</h4>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.documents.index', ['role' => $role]) }}">{{ $roles[$role] }} Documents</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $document->title }}</li>
        </ol>
    </nav>
</div>

@include('admin.documents._form', [
    'action'      => route('admin.documents.update', $document->id),
    'submitLabel' => 'Update Document',
])

@endsection
