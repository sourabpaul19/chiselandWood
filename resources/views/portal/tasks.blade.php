@extends('layouts.portal')
@section('title', 'Tasks')

@section('content')
@php
    $today = now()->toDateString();
    $statusTone = ['To Do' => '', 'In Progress' => 'is-brand', 'Review' => 'is-info', 'Done' => 'is-pos'];
    $open = $tasks->whereNull('actual_due_date')->where('status', '!=', 'Done');
    $isClient = auth()->user()->role === 'client';
@endphp
<x-ins.page title="Tasks" eyebrow="Work in progress" :printable="false"
            :subtitle="$isClient ? 'Work items the team has shared with you - follow progress, answer questions and approve.' : 'Work items the site team has shared with you - post updates, photos and questions.'">

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Open" :value="$open->count()" icon="fa-list-check" tone="hero">
            <span>{{ $tasks->count() - $open->count() }} completed</span>
        </x-ins.kpi>
        <x-ins.kpi label="New messages" :value="array_sum($unread)" icon="fa-comments" :tone="array_sum($unread) ? 'warn' : 'info'">
            <span>{{ count($unread) }} {{ \Illuminate\Support\Str::plural('task', count($unread)) }} with replies for you</span>
        </x-ins.kpi>
        <x-ins.kpi label="Due this week" :value="$open->filter(fn ($t) => $t->due_date && $t->due_date >= $today && $t->due_date <= now()->addDays(7)->toDateString())->count()" icon="fa-calendar" />
    </div>

    <x-ins.panel flush>
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Task</th><th>Project</th><th>Status</th><th style="min-width:140px">Progress</th><th>Due</th><th class="num">Messages</th></tr></thead>
                <tbody>
                    @forelse($tasks as $t)
                        @php $done = $t->actual_due_date || $t->status === 'Done'; $late = !$done && $t->due_date && $t->due_date < $today; @endphp
                        <tr>
                            <td class="name">
                                <a href="{{ route('tasks.show', $t->id) }}">{{ $t->title }}</a>
                                @if(!empty($unread[$t->id]))<span class="portal-badge" style="margin-left:6px">{{ $unread[$t->id] }} new</span>@endif
                                <small>{{ $t->task_id }}{{ $t->priority ? ' · ' . $t->priority . ' priority' : '' }}</small>
                            </td>
                            <td>{{ $t->project }}</td>
                            <td><span class="ins-pill {{ $statusTone[$t->status] ?? '' }}">{{ $t->status ?: 'To Do' }}</span></td>
                            <td><div class="ins-bar"><div class="ins-bar-track"><div class="ins-bar-fill {{ $t->progress >= 100 ? 'is-pos' : '' }}" style="width:{{ $t->progress }}%"></div></div><span class="ins-bar-val">{{ $t->progress }}%</span></div></td>
                            <td class="{{ $late ? 'ins-neg' : 'muted' }}" style="white-space:nowrap">
                                {{ $done && $t->actual_due_date ? 'Done ' . \Carbon\Carbon::parse($t->actual_due_date)->format('d M') : ($t->due_date ? \Carbon\Carbon::parse($t->due_date)->format('d M Y') : '-') }}
                            </td>
                            <td class="num"><a href="{{ route('tasks.show', $t->id) }}" class="ins-btn" style="height:30px"><i class="fa-regular fa-comments"></i> {{ $messages[$t->id] ?? 0 }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="ins-empty"><i class="fa-regular fa-clipboard" style="color:var(--ins-muted)"></i><strong>No shared tasks yet</strong>When the team shares a task with you, it will appear here.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection
