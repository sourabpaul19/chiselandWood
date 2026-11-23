@extends('layouts.staff')
@section('title', 'My projects')

@section('content')
@php $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos']; @endphp
<x-ins.page title="My projects" eyebrow="Work" :printable="false"
            subtitle="Projects you're on the team for, or have tasks in. Open one to see your tasks there and talk to the client and vendors.">

    <div class="ins-grid ins-g-2">
        @forelse($projects as $p)
            <x-ins.panel :title="$p->name" :sub="$p->project_id . ' · ' . ($p->client->company_name ?: ($p->client->user->name ?? ''))">
                <x-slot:head><span class="ins-pill {{ $statusTone[$p->projectStatus->name ?? ''] ?? '' }}">{{ $p->projectStatus->name ?? '-' }}</span></x-slot:head>
                <div class="ins-bar" style="margin-bottom:12px">
                    <div class="ins-bar-track" style="height:10px"><div class="ins-bar-fill {{ $p->progress >= 100 ? 'is-pos' : '' }}" style="width:{{ $p->progress }}%"></div></div>
                    <span class="ins-bar-val" style="font-weight:750;color:var(--ins-ink);font-size:14px">{{ $p->progress }}%</span>
                </div>
                <div class="row g-2" style="font-size:13px">
                    <div class="col-6"><small class="text-muted d-block">Location</small>{{ $p->location ?: '-' }}</div>
                    <div class="col-6"><small class="text-muted d-block">Target</small>{{ $p->estimated_end_date ? \Carbon\Carbon::parse($p->estimated_end_date)->format('d M Y') : '-' }}</div>
                    <div class="col-6"><small class="text-muted d-block">My role</small>{{ in_array($p->id, $onTeam) ? 'Project team' : 'Task assignee' }}</div>
                    <div class="col-6"><small class="text-muted d-block">My open tasks</small>{{ $myTasks[$p->id] ?? 0 }}</div>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-3 pt-3" style="border-top:1px dashed var(--ins-line)">
                    <span style="font-size:12.5px;color:var(--ins-muted)"><i class="fa-regular fa-comments"></i> {{ $p->comments_count }} {{ \Illuminate\Support\Str::plural('message', $p->comments_count) }}</span>
                    <a class="ins-btn ins-btn-primary" href="{{ route('staff.project', $p->id) }}">Open project</a>
                </div>
            </x-ins.panel>
        @empty
            <x-ins.panel><div class="ins-empty"><i class="fa-regular fa-folder-open" style="color:var(--ins-muted)"></i><strong>No projects yet</strong>You'll see projects here once you're added to a team.</div></x-ins.panel>
        @endforelse
    </div>
</x-ins.page>
@endsection
