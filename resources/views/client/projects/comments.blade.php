@extends('layouts.client')
@section('title', $project->name)

@section('content')
@php $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos']; @endphp
<x-ins.page :title="$project->name" eyebrow="Project discussion" :printable="false"
            subtitle="Talk to your design team: ask questions, approve designs and share site photos.">
    <x-slot:actions>
        <a href="{{ route('client.projects') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> All projects</a>
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="ins-grid ins-g-main">
        <div style="min-width:0">
            @include('partials.project-thread', [
                'routes' => ['store' => 'client.projects.comments.store', 'update' => 'client.projects.comments.update',
                             'delete' => 'client.projects.comments.delete', 'image' => 'client.projects.comments.image.delete'],
            ])
        </div>

        <div style="display:grid;gap:16px;align-content:start;min-width:0">
            <x-ins.panel title="Project at a glance">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="ins-pill {{ $statusTone[$project->projectStatus->name ?? ''] ?? '' }}">{{ $project->projectStatus->name ?? '-' }}</span>
                    <strong style="font-size:20px">{{ $project->progress }}%</strong>
                </div>
                <div class="ins-bar-track" style="height:10px"><div class="ins-bar-fill {{ $project->progress >= 100 ? 'is-pos' : '' }}" style="width:{{ $project->progress }}%"></div></div>
                <dl class="mt-3 mb-0" style="font-size:13px">
                    <dt>Project code</dt><dd>{{ $project->project_id }}</dd>
                    <dt>Location</dt><dd>{{ $project->location ?: '-' }}</dd>
                    <dt>Target completion</dt><dd>{{ $project->estimated_end_date ? \Carbon\Carbon::parse($project->estimated_end_date)->format('d M Y') : '-' }}</dd>
                </dl>
            </x-ins.panel>
            <x-ins.panel title="Your team" flush>
                <ul class="ins-list">
                    @forelse($project->staffs as $member)
                        <li>
                            <span class="avatar">{{ mb_substr($member->user->name ?? '?', 0, 1) }}</span>
                            <div class="main"><strong>{{ $member->user->name ?? '' }}</strong><small>{{ $member->designation }}</small></div>
                        </li>
                    @empty
                        <li><div class="main"><small>Your team is being assigned.</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
