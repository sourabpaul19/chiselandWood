@extends('layouts.vendor')
@section('title', 'Assigned projects')

@section('content')
@php $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos']; @endphp
<x-ins.page title="Assigned projects" eyebrow="Projects" :printable="false"
            subtitle="Every site you're working on with us. Open a project to talk to the site team and share photos.">

    @if($projects->isEmpty())
        <x-ins.panel><div class="ins-empty"><i class="fa-regular fa-folder-open" style="color:var(--ins-muted)"></i><strong>No projects yet</strong>You'll see projects here once you're assigned.</div></x-ins.panel>
    @endif

    <div class="ins-grid ins-g-2">
        @foreach($projects as $p)
            @php $lead = $p->staffs->first(); @endphp
            <x-ins.panel :title="$p->name" :sub="$p->project_id . ' · ' . ($p->type->name ?? 'Project')">
                <x-slot:head><span class="ins-pill {{ $statusTone[$p->projectStatus->name ?? ''] ?? '' }}">{{ $p->projectStatus->name ?? '-' }}</span></x-slot:head>

                <div class="ins-bar" style="margin-bottom:14px">
                    <div class="ins-bar-track" style="height:10px"><div class="ins-bar-fill {{ $p->progress >= 100 ? 'is-pos' : '' }}" style="width:{{ $p->progress }}%"></div></div>
                    <span class="ins-bar-val" style="font-weight:750;color:var(--ins-ink);font-size:14px">{{ $p->progress }}%</span>
                </div>

                <div class="row g-2" style="font-size:13px">
                    <div class="col-6"><small class="text-muted d-block">Site</small>{{ $p->location ?: '-' }}</div>
                    <div class="col-6"><small class="text-muted d-block">Client</small>{{ $p->client->company_name ?: ($p->client->user->name ?? '-') }}</div>
                    <div class="col-6"><small class="text-muted d-block">Start</small>{{ $p->start_date ? \Carbon\Carbon::parse($p->start_date)->format('d M Y') : '-' }}</div>
                    <div class="col-6"><small class="text-muted d-block">Target completion</small>{{ $p->estimated_end_date ? \Carbon\Carbon::parse($p->estimated_end_date)->format('d M Y') : '-' }}</div>
                    <div class="col-12"><small class="text-muted d-block">Site contact</small>
                        {{ $lead ? ($lead->user->name ?? '') . ($lead->designation ? ' · ' . $lead->designation : '') . ($lead->phone ? ' · ' . $lead->phone : '') : 'To be confirmed' }}
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-3 pt-3" style="border-top:1px dashed var(--ins-line)">
                    <span style="font-size:12.5px;color:var(--ins-muted)"><i class="fa-regular fa-comments"></i> {{ $p->comments_count }} {{ \Illuminate\Support\Str::plural('message', $p->comments_count) }}</span>
                    <a class="ins-btn ins-btn-primary" href="{{ route('vendor.project.comments', $p->id) }}"><i class="fa-regular fa-comments"></i> Open discussion</a>
                </div>
            </x-ins.panel>
        @endforeach
    </div>
</x-ins.page>
@endsection
