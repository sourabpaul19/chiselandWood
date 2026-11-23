@extends('layouts.staff')
@section('title', $project->name)

@section('content')
@php
    $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos'];
    $today = now()->toDateString();
@endphp
<x-ins.page :title="$project->name" eyebrow="Project" :printable="false"
            :subtitle="'Client: ' . ($project->client->company_name ?: ($project->client->user->name ?? '-')) . ' · ' . ($project->location ?: '')">
    <x-slot:actions>
        <a href="{{ route('staff.projects') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> My projects</a>
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="ins-grid ins-g-main">
        <div style="min-width:0">
            <x-ins.panel title="My tasks on this project" flush class="mb-3">
                <ul class="ins-list">
                    @forelse($tasks as $t)
                        @php $late = !$t->actual_due_date && $t->due_date && $t->due_date < $today; @endphp
                        <li>
                            <span class="avatar" style="{{ $t->actual_due_date ? 'background:var(--ins-pos-bg);color:var(--ins-pos)' : ($late ? 'background:var(--ins-neg-bg);color:var(--ins-neg)' : '') }}">
                                <i class="fa-solid {{ $t->actual_due_date ? 'fa-check' : ($late ? 'fa-clock' : 'fa-list-check') }}"></i></span>
                            <div class="main"><a href="{{ route('tasks.show', $t->id) }}"><strong>{{ $t->title }}</strong></a><small>{{ $t->status_name ?: 'To Do' }} · due {{ $t->due_date ? \Carbon\Carbon::parse($t->due_date)->format('d M') : '-' }}</small></div>
                            <div class="end"><a href="{{ route('tasks.show', $t->id) }}" class="ins-btn" style="height:30px">Open</a></div>
                        </li>
                    @empty
                        <li><div class="main"><small>No tasks assigned to you on this project.</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>
            <div style="height:16px"></div>

            <h2 class="ins-panel-title" style="margin:0 0 10px">Discussion</h2>
            @include('partials.project-thread', [
                'routes' => ['store' => 'staff.comments.store', 'update' => 'staff.comments.update',
                             'delete' => 'staff.comments.delete', 'image' => 'staff.comments.image.delete'],
            ])
        </div>

        <div style="display:grid;gap:16px;align-content:start;min-width:0">
            <x-ins.panel title="Project">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="ins-pill {{ $statusTone[$project->projectStatus->name ?? ''] ?? '' }}">{{ $project->projectStatus->name ?? '-' }}</span>
                    <strong style="font-size:20px">{{ $project->progress }}%</strong>
                </div>
                <div class="ins-bar-track" style="height:10px"><div class="ins-bar-fill" style="width:{{ $project->progress }}%"></div></div>
                <dl class="mt-3 mb-0" style="font-size:13px">
                    <dt>Code</dt><dd>{{ $project->project_id }}</dd>
                    <dt>Start → target</dt><dd>{{ $project->start_date ? \Carbon\Carbon::parse($project->start_date)->format('d M Y') : '-' }} → {{ $project->estimated_end_date ? \Carbon\Carbon::parse($project->estimated_end_date)->format('d M Y') : '-' }}</dd>
                    <dt>Client phone</dt><dd>@if($project->client->phone)<a href="tel:{{ $project->client->phone }}">{{ $project->client->phone }}</a>@else - @endif</dd>
                </dl>
            </x-ins.panel>
            <x-ins.panel title="Team & vendors" flush>
                <ul class="ins-list">
                    @foreach($project->staffs as $m)
                        <li><span class="avatar">{{ mb_substr($m->user->name ?? '?', 0, 1) }}</span>
                            <div class="main"><strong>{{ $m->user->name ?? '' }}</strong><small>{{ $m->designation }}</small></div></li>
                    @endforeach
                    @foreach($project->vendors as $v)
                        <li><span class="avatar" style="background:var(--ins-warn-bg);color:var(--ins-warn)"><i class="fa-solid fa-helmet-safety"></i></span>
                            <div class="main"><strong>{{ $v->user->name ?? '' }}</strong><small>{{ $v->contact_person }}{{ $v->phone ? ' · ' . $v->phone : '' }}</small></div></li>
                    @endforeach
                </ul>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
