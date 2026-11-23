@extends('layouts.admin')

@section('content')

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>{{ $task->task_id }} &middot; {{ $task->title }}</h4>
        <div class="action_area">
            <a href="{{ route('admin.tasks.edit', $task->id) }}" class="btn ms-auto">Edit Task</a>
        </div>
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.tasks.index') }}">Tasks</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $task->task_id }}</li>
        </ol>
    </nav>
</div>

@php
    $done    = $task->actual_due_date !== null;
    $overdue = !$done && $task->due_date && $task->due_date->isPast() && !$task->due_date->isToday();
    $people  = $task->assignees->isNotEmpty() ? $task->assignees : collect([$task->assignedStaff])->filter();
@endphp

<div class="postbox mb-3">
    <div class="postbox_body">
        <div class="row">
            <div class="col-md-4">
                <strong>Project:</strong><br>
                @if($task->project)
                    <a href="{{ route('admin.projects.show', $task->project->id) }}">{{ $task->project->name }}</a>
                @else
                    -
                @endif
            </div>
            <div class="col-md-4">
                <strong>Client:</strong><br>
                {{ $task->project?->client?->user?->name ?? '-' }}
            </div>
            <div class="col-md-4">
                <strong>Assigned To:</strong><br>
                {{ $people->pluck('name')->join(', ') ?: '-' }}
            </div>

            <div class="col-md-4 mt-3">
                <strong>Status:</strong><br>
                {{ $task->statusInfo->name ?? '-' }}
                @if($overdue)
                    <span class="badge bg-danger ms-1">Overdue</span>
                @endif
            </div>
            <div class="col-md-4 mt-3">
                <strong>Priority:</strong><br>
                {{ $task->priority->name ?? '-' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Active:</strong><br>
                {{ ucfirst($task->status) }}
            </div>

            <div class="col-md-4 mt-3">
                <strong>Start Date:</strong><br>
                {{ $task->start_date?->format('d-m-Y') ?? '-' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Due Date:</strong><br>
                {{ $task->due_date?->format('d-m-Y') ?? '-' }}
            </div>
            <div class="col-md-4 mt-3">
                <strong>Completed On:</strong><br>
                {{ $task->actual_due_date?->format('d-m-Y') ?? '-' }}
            </div>

            <div class="col-md-12 mt-3">
                <strong>Description:</strong><br>
                {!! nl2br(e($task->description ?: '-')) !!}
            </div>
        </div>
    </div>
</div>

<div class="postbox mb-3">
    <div class="postbox_body">
        <strong>Documents</strong>
        @if(!empty($task->documents))
            <ul class="mb-0 mt-2">
                @foreach($task->documents as $file)
                    <li><a href="{{ secure_file_url($file) }}" target="_blank">{{ basename($file) }}</a></li>
                @endforeach
            </ul>
        @else
            <p class="mb-0 mt-2 text-muted">No documents attached.</p>
        @endif
    </div>
</div>

@endsection
