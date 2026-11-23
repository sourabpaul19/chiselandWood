@extends('layouts.vendor')
@section('title', $project->name)

@section('content')
@php $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos']; @endphp
<x-ins.page :title="$project->name" eyebrow="Site discussion" :printable="false"
            subtitle="Coordinate with the ChiselWood site team: progress updates, questions and photos.">
    <x-slot:actions>
        <a href="{{ route('vendor.projects') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> All projects</a>
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="ins-grid ins-g-main">
        <div style="min-width:0">
            @include('partials.project-thread', [
                'routes' => ['store' => 'vendor.project.comments.store', 'update' => 'vendor.project.comments.update',
                             'delete' => 'vendor.project.comments.delete', 'image' => 'vendor.comment.image.delete'],
            ])
        </div>

        <div style="display:grid;gap:16px;align-content:start;min-width:0">
            <x-ins.panel title="Site details">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="ins-pill {{ $statusTone[$project->projectStatus->name ?? ''] ?? '' }}">{{ $project->projectStatus->name ?? '-' }}</span>
                    <strong style="font-size:20px">{{ $project->progress }}%</strong>
                </div>
                <div class="ins-bar-track" style="height:10px"><div class="ins-bar-fill" style="width:{{ $project->progress }}%"></div></div>
                <dl class="mt-3 mb-0" style="font-size:13px">
                    <dt>Project code</dt><dd>{{ $project->project_id }}</dd>
                    <dt>Site</dt><dd>{{ $project->location ?: '-' }}</dd>
                    <dt>Target completion</dt><dd>{{ $project->estimated_end_date ? \Carbon\Carbon::parse($project->estimated_end_date)->format('d M Y') : '-' }}</dd>
                </dl>
            </x-ins.panel>
            <x-ins.panel title="Site team" flush>
                <ul class="ins-list">
                    @forelse($project->staffs as $member)
                        <li>
                            <span class="avatar">{{ mb_substr($member->user->name ?? '?', 0, 1) }}</span>
                            <div class="main"><strong>{{ $member->user->name ?? '' }}</strong><small>{{ $member->designation }}</small></div>
                            @if($member->phone)<div class="end"><a href="tel:{{ $member->phone }}" class="ins-btn" style="height:30px"><i class="fa-solid fa-phone"></i></a></div>@endif
                        </li>
                    @empty
                        <li><div class="main"><small>Team being assigned.</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
