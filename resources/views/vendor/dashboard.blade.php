@extends('layouts.vendor')
@section('title', 'Contractor dashboard · ' . setting('company_name'))

@section('content')
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos'];
@endphp
<x-ins.page :title="$greeting . ', ' . (\Illuminate\Support\Str::of($vendor->contact_person ?: auth()->user()->name)->before(' '))"
            :eyebrow="auth()->user()->name . ($vendor->category ? ' · ' . $vendor->category->name : '')" :printable="false"
            subtitle="Your work with {{ setting('company_name', 'us') }}: assigned sites, documents to sign and messages from the team.">

    @if($toSign->count())
        <div class="ins-note is-warn"><i class="fa-solid fa-file-signature"></i>
            <div><strong>{{ $toSign->count() }} {{ \Illuminate\Support\Str::plural('document', $toSign->count()) }} waiting for your signature</strong>
                - {{ $toSign->pluck('title')->take(2)->join(', ') }}{{ $toSign->count() > 2 ? '…' : '' }}.
                <a href="{{ route('vendor.documents.index') }}">Review and sign</a></div>
        </div>
    @endif

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Active sites" :value="$active->count()" icon="fa-helmet-safety" tone="hero" :href="route('vendor.projects')">
            <span>{{ $projects->count() }} assigned in total</span>
        </x-ins.kpi>
        <x-ins.kpi label="Documents to sign" :value="$toSign->count()" icon="fa-file-signature" :tone="$toSign->count() ? 'warn' : 'pos'" :href="route('vendor.documents.index')">
            <span>{{ $documents->where('is_signed', true)->count() }} signed</span>
        </x-ins.kpi>
        <x-ins.kpi label="New messages" :value="$updates->where('created_at', '>=', now()->subDays(7))->count()" icon="fa-comments" tone="info">
            <span>from the team in the last 7 days</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="Your sites" :link="route('vendor.projects')" flush>
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <thead><tr><th>Project</th><th>Status</th><th style="min-width:150px">Progress</th><th>Target</th><th></th></tr></thead>
                    <tbody>
                        @forelse($active as $p)
                            <tr>
                                <td class="name"><a href="{{ route('vendor.project.comments', $p->id) }}">{{ $p->name }}</a><small>{{ $p->location }}</small></td>
                                <td><span class="ins-pill {{ $statusTone[$p->projectStatus->name ?? ''] ?? '' }}">{{ $p->projectStatus->name ?? '-' }}</span></td>
                                <td><div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill" style="width:{{ $p->progress }}%"></div></div><span class="ins-bar-val">{{ $p->progress }}%</span></div></td>
                                <td class="muted">{{ $p->estimated_end_date ? \Carbon\Carbon::parse($p->estimated_end_date)->format('d M Y') : '-' }}</td>
                                <td class="num"><a href="{{ route('vendor.project.comments', $p->id) }}" class="ins-btn" style="height:30px"><i class="fa-regular fa-comments"></i> {{ $p->comments_count }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="ins-empty"><i class="fa-regular fa-folder-open" style="color:var(--ins-muted)"></i><strong>No active sites</strong>You'll see projects here once you're assigned.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>

        <div style="display:grid;gap:16px;align-content:start;min-width:0">
            <x-ins.panel title="Latest messages" flush>
                <ul class="ins-list">
                    @forelse($updates as $u)
                        <li>
                            <span class="avatar">{{ mb_substr($u->author, 0, 1) }}</span>
                            <div class="main">
                                <a href="{{ route('vendor.project.comments', $u->project_id) }}"><strong>{{ \Illuminate\Support\Str::limit($u->comment, 70) }}</strong></a>
                                <small>{{ $u->author }} · {{ $u->project }} · {{ \Carbon\Carbon::parse($u->created_at)->diffForHumans() }}</small>
                            </div>
                        </li>
                    @empty
                        <li><div class="main"><small>No messages yet.</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>

            <x-ins.panel title="Documents" :link="route('vendor.documents.index')" flush>
                <ul class="ins-list">
                    @forelse($documents->take(4) as $d)
                        <li>
                            <span class="avatar" style="{{ $d->is_signed ? 'background:var(--ins-pos-bg);color:var(--ins-pos)' : '' }}"><i class="fa-solid {{ $d->is_signed ? 'fa-check' : 'fa-pen-nib' }}"></i></span>
                            <div class="main"><a href="{{ route('vendor.documents.show', $d->id) }}"><strong>{{ $d->title }}</strong></a><small>{{ $d->project->name ?? '' }}</small></div>
                            <div class="end"><span class="ins-pill {{ $d->is_signed ? 'is-pos' : 'is-warn' }}">{{ $d->is_signed ? 'Signed' : 'To sign' }}</span></div>
                        </li>
                    @empty
                        <li><div class="main"><small>No documents shared with you yet.</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
