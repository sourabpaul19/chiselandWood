@extends('layouts.staff')
@section('title', 'My tasks')

@section('content')
@php
    $today = now()->toDateString();
    $prioTone = ['Urgent' => 'is-neg', 'High' => 'is-warn', 'Medium' => 'is-info', 'Low' => ''];
@endphp
<x-ins.page title="My tasks" eyebrow="Work" :printable="false" export="staff-tasks"
            subtitle="Everything assigned to you. Change a task's status as you work - marking it Done records today as the completion date.">

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-chips" style="margin-bottom:16px">
        @foreach(['open' => 'Open', 'done' => 'Completed', 'all' => 'All'] as $k => $label)
            <a href="{{ route('staff.tasks', ['show' => $k]) }}" class="ins-chip {{ $show === $k ? 'is-active' : '' }}">{{ $label }} ({{ $counts[$k] }})</a>
        @endforeach
    </div>

    <x-ins.panel flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="staff-tasks" data-export="my-tasks">
                <thead><tr><th>Task</th><th>Project</th><th>Priority</th><th>Due</th><th class="no-export" style="min-width:170px">Status</th></tr></thead>
                <tbody>
                    @forelse($tasks as $t)
                        @php $late = !$t->actual_due_date && $t->due_date && $t->due_date < $today; @endphp
                        <tr>
                            <td class="name">
                                <a href="{{ route('tasks.show', $t->id) }}" style="font-weight:700;color:var(--ins-ink)">{{ $t->title }}</a>@if(!empty($unread[$t->id]))<span class="portal-badge" style="margin-left:6px" title="New messages">{{ $unread[$t->id] }}</span>@endif
                                <small>{{ $t->task_id }}{{ $t->description ? ' · ' . \Illuminate\Support\Str::limit($t->description, 80) : '' }}</small>
                            </td>
                            <td>@if($t->project_id)<a href="{{ route('staff.project', $t->project_id) }}">{{ $t->project }}</a>@else<span class="muted">General</span>@endif</td>
                            <td>@if($t->priority)<span class="ins-pill {{ $prioTone[$t->priority] ?? '' }}">{{ $t->priority }}</span>@endif</td>
                            <td class="{{ $late ? 'ins-neg' : 'muted' }}" style="white-space:nowrap">
                                {{ $t->due_date ? \Carbon\Carbon::parse($t->due_date)->format('d M Y') : '-' }}
                                @if($late)<br><small style="font-weight:700">Overdue</small>@endif
                                @if($t->actual_due_date)<br><small class="ins-pos">Done {{ \Carbon\Carbon::parse($t->actual_due_date)->format('d M') }}</small>@endif
                            </td>
                            <td>
                                <form method="POST" action="{{ route('staff.tasks.status', $t->id) }}">
                                    @csrf
                                    <select name="status_id" class="select" onchange="this.form.submit()" aria-label="Status for {{ $t->title }}">
                                        @foreach($statuses as $s)
                                            <option value="{{ $s->id }}" {{ (int) $t->status_id === (int) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                                        @endforeach
                                    </select>
                                    <noscript><button class="btn btn-sm">Save</button></noscript>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>{{ $show === 'open' ? 'All caught up' : 'Nothing here yet' }}</strong></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
