@extends('layouts.staff')
@section('title', 'My day · ' . setting('company_name'))

@section('content')
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $first = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');
    $today = now()->toDateString();
    $prioTone = ['Urgent' => 'is-neg', 'High' => 'is-warn', 'Medium' => 'is-info', 'Low' => ''];
    $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos'];
@endphp
<x-ins.page :title="$greeting . ', ' . $first"
            :eyebrow="trim(($staff->designation ?: 'Team member') . ' · ' . ($staff->department->name ?? ''), ' ·')" :printable="false"
            subtitle="Your tasks, projects and follow-ups for today.">

    @if($overdue->count())
        <div class="ins-note is-warn"><i class="fa-solid fa-clock"></i>
            <div><strong>{{ $overdue->count() }} {{ \Illuminate\Support\Str::plural('task', $overdue->count()) }} overdue.</strong>
                <a href="{{ route('staff.tasks') }}">Update their status</a> or let your manager know about the new date.</div>
        </div>
    @endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Open tasks" :value="$open->count()" icon="fa-list-check" tone="hero" :href="route('staff.tasks')">
            <span>{{ $dueSoon->count() }} due in the next 7 days</span>
        </x-ins.kpi>
        <x-ins.kpi label="Overdue" :value="$overdue->count()" icon="fa-clock" :tone="$overdue->count() ? 'neg' : 'pos'" :href="route('staff.tasks')">
            <span>{{ $overdue->count() ? 'Needs attention' : 'Nothing overdue' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Done this month" :value="$doneThisMonth" icon="fa-circle-check" tone="pos" />
        <x-ins.kpi label="My projects" :value="$projects->count()" icon="fa-compass-drafting" tone="info" :href="route('staff.projects')">
            <span>{{ $projects->filter(fn ($p) => ($p->projectStatus->name ?? '') !== 'Completed')->count() }} active</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="My open tasks" sub="Soonest first" :link="route('staff.tasks')" flush>
            <ul class="ins-list">
                @forelse($open->take(7) as $t)
                    @php $late = $t->due_date && $t->due_date < $today; @endphp
                    <li>
                        <span class="avatar" style="{{ $late ? 'background:var(--ins-neg-bg);color:var(--ins-neg)' : '' }}"><i class="fa-solid {{ $late ? 'fa-clock' : 'fa-list-check' }}"></i></span>
                        <div class="main">
                            <a href="{{ route('tasks.show', $t->id) }}"><strong>{{ $t->title }}</strong></a>
                            <small>{{ $t->project ?: 'General' }} · {{ $t->status_name ?: 'To Do' }}</small>
                        </div>
                        <div class="end">
                            <small class="{{ $late ? 'ins-neg' : '' }}" style="font-weight:650">
                                {{ $t->due_date ? ($late ? 'Overdue · ' : (\Carbon\Carbon::parse($t->due_date)->isToday() ? 'Today · ' : '')) . \Carbon\Carbon::parse($t->due_date)->format('d M') : 'No date' }}
                            </small>
                            @if($t->priority)<br><span class="ins-pill {{ $prioTone[$t->priority] ?? '' }}" style="margin-top:3px">{{ $t->priority }}</span>@endif
                        </div>
                    </li>
                @empty
                    <li><div class="main"><strong class="ins-pos"><i class="fa-solid fa-circle-check"></i> All caught up</strong><small>No open tasks right now.</small></div></li>
                @endforelse
            </ul>
        </x-ins.panel>

        <div style="display:grid;gap:16px;align-content:start;min-width:0">
            <x-ins.panel title="Lead follow-ups" sub="Due in the next 7 days" :link="route('staff.leads')" flush>
                <ul class="ins-list">
                    @forelse($followUps as $f)
                        @php $fd = \Carbon\Carbon::parse($f->follow_up_date); @endphp
                        <li>
                            <span class="avatar">{{ mb_substr($f->name, 0, 1) }}</span>
                            <div class="main"><a href="{{ route('leads.show', $f->id) }}"><strong>{{ $f->name }}</strong></a><small>{{ $f->lead_type ?: 'Lead' }} · {{ $f->status ?: 'New' }}</small></div>
                            <div class="end">
                                <small class="{{ $fd->isPast() && !$fd->isToday() ? 'ins-neg' : '' }}" style="font-weight:650">{{ $fd->isToday() ? 'Today' : $fd->format('D d M') }}</small>
                                @if($f->phone)<br><a href="tel:{{ $f->phone }}" style="font-size:12px"><i class="fa-solid fa-phone"></i> Call</a>@endif
                            </div>
                        </li>
                    @empty
                        <li><div class="main"><small>No follow-ups this week.</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>

            <x-ins.panel title="Project messages" flush>
                <ul class="ins-list">
                    @forelse($updates as $u)
                        <li>
                            <span class="avatar">{{ mb_substr($u->author, 0, 1) }}</span>
                            <div class="main">
                                <a href="{{ route('staff.project', $u->project_id) }}"><strong>{{ \Illuminate\Support\Str::limit($u->comment, 60) }}</strong></a>
                                <small>{{ $u->author }} ({{ $u->user_type }}) · {{ \Carbon\Carbon::parse($u->created_at)->diffForHumans() }}</small>
                            </div>
                        </li>
                    @empty
                        <li><div class="main"><small>No messages yet.</small></div></li>
                    @endforelse
                </ul>
            </x-ins.panel>
        </div>
    </div>

    <x-ins.panel title="My projects" :link="route('staff.projects')" flush>
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Project</th><th>Client</th><th>Status</th><th style="min-width:160px">Progress</th><th>Target</th></tr></thead>
                <tbody>
                    @forelse($projects->take(6) as $p)
                        <tr>
                            <td class="name"><a href="{{ route('staff.project', $p->id) }}">{{ $p->name }}</a><small>{{ $p->location }}</small></td>
                            <td>{{ $p->client->company_name ?: ($p->client->user->name ?? '-') }}</td>
                            <td><span class="ins-pill {{ $statusTone[$p->projectStatus->name ?? ''] ?? '' }}">{{ $p->projectStatus->name ?? '-' }}</span></td>
                            <td><div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill" style="width:{{ $p->progress }}%"></div></div><span class="ins-bar-val">{{ $p->progress }}%</span></div></td>
                            <td class="muted">{{ $p->estimated_end_date ? \Carbon\Carbon::parse($p->estimated_end_date)->format('d M Y') : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="ins-empty"><strong>No projects assigned yet</strong></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
