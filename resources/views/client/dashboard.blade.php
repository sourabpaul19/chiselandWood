@extends('layouts.client')
@section('title', 'My dashboard · ' . setting('company_name'))

@section('content')
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $first = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');
    $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos'];
@endphp
<x-ins.page :title="$greeting . ', ' . $first" :eyebrow="$client->company_name ?: 'Welcome'" :printable="false"
            subtitle="Everything about your projects with {{ setting('company_name', 'us') }} - progress, documents and payments.">

    @if($toSign->count())
        <div class="ins-note is-warn"><i class="fa-solid fa-file-signature"></i>
            <div><strong>{{ $toSign->count() }} {{ \Illuminate\Support\Str::plural('document', $toSign->count()) }} waiting for your signature.</strong>
                <a href="{{ route('client.documents.index') }}">Review and sign</a></div>
        </div>
    @endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Active projects" :value="$active->count()" icon="fa-compass-drafting" tone="hero" :href="route('client.projects')">
            <span>{{ $projects->count() }} in total</span>
        </x-ins.kpi>
        <x-ins.kpi label="Amount due" :value="inr($due)" icon="fa-hourglass-half" :tone="$due > 0 ? 'warn' : 'pos'" :href="route('client.invoices')">
            <span>{{ $bills->where('due', '>', 0)->count() }} open {{ \Illuminate\Support\Str::plural('invoice', $bills->where('due', '>', 0)->count()) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Paid so far" :value="inr($paid)" icon="fa-circle-check" tone="pos" :href="route('client.invoices')">
            <span>of {{ inr($bills->sum('total')) }} invoiced</span>
        </x-ins.kpi>
        <x-ins.kpi label="Documents" :value="$documents->count()" icon="fa-file-signature" :tone="$toSign->count() ? 'warn' : 'info'" :href="route('client.documents.index')">
            <span>{{ $toSign->count() ? $toSign->count() . ' to sign' : 'All signed' }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="Your projects" :link="route('client.projects')" flush>
            @forelse($projects as $p)
                @php $late = $p->estimated_end_date && \Carbon\Carbon::parse($p->estimated_end_date)->isPast() && ($p->projectStatus->name ?? '') !== 'Completed'; @endphp
                <div style="padding:14px 18px;border-bottom:1px solid var(--ins-line-2)">
                    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                        <div>
                            <a href="{{ route('client.projects.comments', $p->id) }}" style="font-weight:700;color:var(--ins-ink)">{{ $p->name }}</a>
                            <div style="font-size:12.5px;color:var(--ins-muted)">{{ $p->type->name ?? 'Project' }} · {{ $p->location }}</div>
                        </div>
                        <span class="ins-pill {{ $statusTone[$p->projectStatus->name ?? ''] ?? '' }}">{{ $p->projectStatus->name ?? '-' }}</span>
                    </div>
                    <div class="ins-bar" style="margin-top:10px">
                        <div class="ins-bar-track" style="height:9px"><div class="ins-bar-fill {{ $p->progress >= 100 ? 'is-pos' : '' }}" style="width:{{ $p->progress }}%"></div></div>
                        <span class="ins-bar-val" style="font-weight:700;color:var(--ins-ink)">{{ $p->progress }}%</span>
                    </div>
                    <div style="font-size:12px;color:var(--ins-muted);margin-top:6px">
                        @if($p->start_date)Started {{ \Carbon\Carbon::parse($p->start_date)->format('d M Y') }}@endif
                        @if($p->estimated_end_date) · Target {{ \Carbon\Carbon::parse($p->estimated_end_date)->format('d M Y') }}@endif
                        @if($late)<span class="ins-warn"> · running past target date</span>@endif
                    </div>
                </div>
            @empty
                <div class="ins-empty"><i class="fa-regular fa-folder-open" style="color:var(--ins-muted)"></i><strong>No projects yet</strong>Your projects will appear here once they're set up.</div>
            @endforelse
        </x-ins.panel>

        <div style="display:grid;gap:16px;align-content:start;min-width:0">
            <x-ins.panel title="Latest updates" sub="From our team on your projects" flush>
                <ul class="ins-list">
                    @forelse($updates as $u)
                        <li>
                            <span class="avatar">{{ mb_substr($u->author, 0, 1) }}</span>
                            <div class="main">
                                <a href="{{ route('client.projects.comments', $u->project_id) }}"><strong>{{ \Illuminate\Support\Str::limit($u->comment, 70) }}</strong></a>
                                <small>{{ $u->author }} · {{ $u->project }} · {{ \Carbon\Carbon::parse($u->created_at)->diffForHumans() }}</small>
                            </div>
                        </li>
                    @empty
                        <li><div class="main"><small>No updates yet.</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>

            <x-ins.panel title="Open invoices" :link="route('client.invoices')" flush>
                <ul class="ins-list">
                    @forelse($bills->where('due', '>', 0)->take(4) as $b)
                        <li>
                            <span class="avatar"><i class="fa-solid fa-file-invoice"></i></span>
                            <div class="main"><strong>{{ $b->no }}</strong><small>{{ \Carbon\Carbon::parse($b->date)->format('d M Y') }} · {{ $b->type === 'service' ? 'Design & services' : 'Materials' }}</small></div>
                            <div class="end"><strong>{{ inr($b->due) }}</strong><small>due</small></div>
                        </li>
                    @empty
                        <li><div class="main"><strong class="ins-pos"><i class="fa-solid fa-circle-check"></i> You're all paid up</strong><small>Thank you!</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection
