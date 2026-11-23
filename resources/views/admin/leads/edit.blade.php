@extends('layouts.admin')

@section('content')
<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>Edit Lead · {{ $lead->lead_id }}</h4>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.leads.index') }}">Leads</a></li>
            <li class="breadcrumb-item"><a href="{{ route('leads.show', $lead) }}">{{ $lead->name }}</a></li>
            <li class="breadcrumb-item active" aria-current="page">Edit</li>
        </ol>
    </nav>
</div>

@include('admin.leads._form', ['action' => route('admin.leads.update', $lead->id), 'method' => 'PUT', 'submit' => 'Save changes'])
@endsection
