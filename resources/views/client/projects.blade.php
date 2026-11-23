@extends('layouts.client')
@section('title', 'My projects')

@section('content')
@php $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos']; @endphp
<x-ins.page title="My projects" eyebrow="Projects" :printable="false"
            subtitle="Progress, timeline and your design team for each project. Open a project to message the team.">

    @if($projects->isEmpty())
        <x-ins.panel><div class="ins-empty"><i class="fa-regular fa-folder-open" style="color:var(--ins-muted)"></i><strong>No projects yet</strong>Your projects will appear here once they're set up.</div></x-ins.panel>
    @endif

    <div class="ins-grid ins-g-2">
        @foreach($projects as $p)
            <x-ins.panel :title="$p->name" :sub="($p->type->name ?? 'Project') . ' · ' . $p->project_id">
                <x-slot:head><span class="ins-pill {{ $statusTone[$p->projectStatus->name ?? ''] ?? '' }}">{{ $p->projectStatus->name ?? '-' }}</span></x-slot:head>

                <div class="ins-bar" style="margin-bottom:14px">
                    <div class="ins-bar-track" style="height:10px"><div class="ins-bar-fill {{ $p->progress >= 100 ? 'is-pos' : '' }}" style="width:{{ $p->progress }}%"></div></div>
                    <span class="ins-bar-val" style="font-weight:750;color:var(--ins-ink);font-size:14px">{{ $p->progress }}%</span>
                </div>

                <div class="row g-2" style="font-size:13px">
                    <div class="col-6"><small class="text-muted d-block">Location</small>{{ $p->location ?: '-' }}</div>
                    <div class="col-6"><small class="text-muted d-block">Budget</small>{{ $p->estimated_budget ? inr($p->estimated_budget) : '-' }}</div>
                    <div class="col-6"><small class="text-muted d-block">Started</small>{{ $p->start_date ? \Carbon\Carbon::parse($p->start_date)->format('d M Y') : '-' }}</div>
                    <div class="col-6"><small class="text-muted d-block">{{ $p->actual_end_date ? 'Completed' : 'Target completion' }}</small>
                        {{ ($p->actual_end_date ?: $p->estimated_end_date) ? \Carbon\Carbon::parse($p->actual_end_date ?: $p->estimated_end_date)->format('d M Y') : '-' }}</div>
                    <div class="col-12"><small class="text-muted d-block">Your team</small>
                        @forelse($p->staffs as $member)
                            <span class="ins-pill is-brand" style="margin:2px 4px 2px 0">{{ $member->user->name ?? '' }}{{ $member->designation ? ' · ' . $member->designation : '' }}</span>
                        @empty
                            <span class="text-muted">Being assigned</span>
                        @endforelse
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-3 pt-3" style="border-top:1px dashed var(--ins-line)">
                    <span style="font-size:12.5px;color:var(--ins-muted)"><i class="fa-regular fa-comments"></i> {{ $p->comments_count }} {{ \Illuminate\Support\Str::plural('message', $p->comments_count) }}</span>
                    <a class="ins-btn ins-btn-primary" href="{{ route('client.projects.comments', $p->id) }}"><i class="fa-regular fa-comments"></i> Open discussion</a>
                </div>
            </x-ins.panel>
        @endforeach
    </div>
</x-ins.page>
@endsection
