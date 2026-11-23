@extends('layouts.admin')
@section('title', 'Task board')

@section('content')
@php
    $colors = ['To Do' => '#6f6a64', 'In Progress' => '#9d4f1e', 'Review' => '#2b6cb0', 'Done' => '#1a7f5a'];
    $hints  = ['To Do' => 'Not started', 'In Progress' => 'Being worked on', 'Review' => 'Waiting for approval or check', 'Done' => 'Completed'];
    $prioTone = ['Urgent' => 'urgent', 'High' => 'high', 'Medium' => 'medium', 'Low' => 'low'];
    $initials = fn ($n) => \Illuminate\Support\Str::of($n ?: '?')->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('');
    $q = request()->query();
    $chip = fn ($key, $val) => request()->fullUrlWithQuery([$key => (($q[$key] ?? null) === $val) ? null : $val]);
@endphp

<x-ins.page title="Task board" eyebrow="Tasks" :printable="false"
            subtitle="Drag a card between columns to change its status. Click a card to open the task.">
    <x-slot:actions>
        <a href="{{ route('admin.tasks.index') }}" class="ins-btn"><i class="fa-solid fa-list"></i> List</a>
        <a href="{{ route('admin.tasks.calendar') }}" class="ins-btn"><i class="fa-regular fa-calendar"></i> Calendar</a>
        <a href="{{ route('admin.tasks.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> New task</a>
    </x-slot:actions>

    {{-- Summary chips (click to filter) --}}
    <div class="kb-stats">
        <a class="kb-stat" href="{{ route('admin.tasks.kanban') }}"><strong>{{ $stats['open'] }}</strong><span>Open</span></a>
        <a class="kb-stat is-neg {{ ($q['due'] ?? '') === 'overdue' ? 'is-on' : '' }}" href="{{ $chip('due', 'overdue') }}"><strong>{{ $stats['overdue'] }}</strong><span>Overdue</span></a>
        <a class="kb-stat is-warn {{ ($q['due'] ?? '') === 'week' ? 'is-on' : '' }}" href="{{ $chip('due', 'week') }}"><strong>{{ $stats['week'] }}</strong><span>Due in 7 days</span></a>
        <a class="kb-stat {{ ($q['assignee'] ?? '') === 'none' ? 'is-on' : '' }}" href="{{ $chip('assignee', 'none') }}"><strong>{{ $stats['unassigned'] }}</strong><span>Unassigned</span></a>
        <span class="kb-stat is-pos"><strong>{{ $stats['done30'] }}</strong><span>Done (30 days)</span></span>
    </div>

    {{-- Filters --}}
    <form method="GET" class="kb-filters" id="kb-filters">
        <div class="kb-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search tasks…" aria-label="Search tasks" id="kb-q">
        </div>
        <select name="project_id" class="select" onchange="this.form.submit()" aria-label="Project">
            <option value="">All projects</option>
            @foreach($projects as $p)<option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>@endforeach
        </select>
        <select name="assignee" class="select" onchange="this.form.submit()" aria-label="Assignee">
            <option value="">Everyone</option>
            <option value="none" {{ request('assignee') === 'none' ? 'selected' : '' }}>Unassigned</option>
            @foreach($staffs as $s)<option value="{{ $s->id }}" {{ request('assignee') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
        </select>
        <select name="priority_id" class="select" onchange="this.form.submit()" aria-label="Priority">
            <option value="">Any priority</option>
            @foreach($priorities as $pr)<option value="{{ $pr->id }}" {{ request('priority_id') == $pr->id ? 'selected' : '' }}>{{ $pr->name }}</option>@endforeach
        </select>
        <select name="due" class="select" onchange="this.form.submit()" aria-label="Due date">
            <option value="">Any due date</option>
            <option value="overdue" {{ request('due') === 'overdue' ? 'selected' : '' }}>Overdue</option>
            <option value="week" {{ request('due') === 'week' ? 'selected' : '' }}>Due in 7 days</option>
            <option value="none" {{ request('due') === 'none' ? 'selected' : '' }}>No due date</option>
        </select>
        <select name="shared" class="select" onchange="this.form.submit()" aria-label="Sharing">
            <option value="">Shared or internal</option>
            <option value="yes" {{ request('shared') === 'yes' ? 'selected' : '' }}>Shared with client/vendor</option>
        </select>
        @if(request('all_done'))<input type="hidden" name="all_done" value="1">@endif
        @if($filtered)<a href="{{ route('admin.tasks.kanban') }}" class="ins-btn" style="height:34px"><i class="fa-solid fa-xmark"></i> Clear</a>@endif
    </form>

    {{-- Board --}}
    <div class="kb-board" id="kb-board">
        @foreach($statuses as $status)
            @php
                $col = $tasks[$status->id] ?? collect();
                $color = $colors[$status->name] ?? '#6f6a64';
                $late = $col->filter(fn ($t) => $t->isOverdue())->count();
            @endphp
            <section class="kb-col" style="--kb-color: {{ $color }}" aria-label="{{ $status->name }}">
                <header class="kb-col-head">
                    <span class="kb-dot"></span>
                    <h2>{{ $status->name }}</h2>
                    <span class="kb-count" data-count>{{ $col->count() }}</span>
                    @if($late)<span class="kb-late" title="Overdue in this column"><i class="fa-solid fa-clock"></i> {{ $late }}</span>@endif
                    <small class="kb-hint">{{ $hints[$status->name] ?? '' }}</small>
                </header>

                <div class="kb-list" data-status-id="{{ $status->id }}" data-status-name="{{ $status->name }}">
                    @foreach($col as $task)
                        @php
                            $people = $task->people();
                            $done = $task->isDone();
                            $over = $task->isOverdue();
                            $soon = !$done && !$over && $task->due_date && $task->due_date->lte(today()->addDays(2));
                            $tone = $prioTone[$task->priority->name ?? ''] ?? 'none';
                            $pct = $done ? 100 : (int) $task->progress;
                        @endphp
                        <article class="kb-card prio-{{ $tone }} {{ $done ? 'is-done' : '' }} {{ $over ? 'is-over' : '' }}"
                                 data-task-id="{{ $task->id }}" data-url="{{ route('tasks.show', $task->id) }}"
                                 data-search="{{ \Illuminate\Support\Str::lower($task->task_id . ' ' . $task->title . ' ' . ($task->project->name ?? '') . ' ' . $people->pluck('name')->join(' ')) }}"
                                 tabindex="0" aria-label="{{ $task->title }}">
                            <div class="kb-card-top">
                                <span class="kb-id">{{ $task->task_id }}</span>
                                @if($task->priority)<span class="kb-prio">{{ $task->priority->name }}</span>@endif
                                @if(!empty($unread[$task->id]))<span class="kb-unread" title="{{ $unread[$task->id] }} new messages"><i class="fa-solid fa-comment-dots"></i> {{ $unread[$task->id] }}</span>@endif
                            </div>

                            <a class="kb-title" href="{{ route('tasks.show', $task->id) }}">{{ $task->title }}</a>
                            @if($task->project)<div class="kb-project"><i class="fa-solid fa-compass-drafting"></i> {{ $task->project->name }}</div>@endif

                            <div class="kb-meta">
                                @if($done && $task->actual_due_date)
                                    <span class="kb-due is-done" data-due><i class="fa-solid fa-check"></i> {{ $task->actual_due_date->format('d M') }}</span>
                                @elseif($task->due_date)
                                    <span class="kb-due {{ $over ? 'is-over' : ($soon ? 'is-soon' : '') }}" data-due title="Due {{ $task->due_date->format('d M Y') }}">
                                        <i class="fa-regular fa-calendar"></i>
                                        {{ $over ? $task->due_date->diffInDays(today()) . 'd late' : ($task->due_date->isToday() ? 'Today' : $task->due_date->format('d M')) }}
                                    </span>
                                @endif
                                @if($task->checklist_count)
                                    <span title="Checklist"><i class="fa-regular fa-square-check"></i> {{ $task->checklist_done_count }}/{{ $task->checklist_count }}</span>
                                @endif
                                @if($task->comments_count)<span title="Messages"><i class="fa-regular fa-comment"></i> {{ $task->comments_count }}</span>@endif
                                @if($task->attachments_count)<span title="Files"><i class="fa-solid fa-paperclip"></i> {{ $task->attachments_count }}</span>@endif
                                @if($task->client_visible)<span class="kb-shared" title="Shared with client"><i class="fa-solid fa-user"></i></span>@endif
                                @if($task->vendor_visible)<span class="kb-shared" title="Shared with vendors"><i class="fa-solid fa-helmet-safety"></i></span>@endif
                            </div>

                            <div class="kb-card-foot">
                                <div class="kb-progress" title="{{ $pct }}% complete">
                                    <div class="kb-progress-track"><div class="kb-progress-fill" data-progress style="width: {{ $pct }}%"></div></div>
                                    <span data-progress-label>{{ $pct }}%</span>
                                </div>
                                <div class="kb-people" title="{{ $people->pluck('name')->join(', ') ?: 'Unassigned' }}">
                                    @forelse($people->take(3) as $p)
                                        <span class="kb-avatar">{{ $initials($p->name) }}</span>
                                    @empty
                                        <span class="kb-avatar is-empty" aria-label="Unassigned"><i class="fa-solid fa-user-plus"></i></span>
                                    @endforelse
                                    @if($people->count() > 3)<span class="kb-avatar is-more">+{{ $people->count() - 3 }}</span>@endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                    <div class="kb-empty" @if($col->count()) hidden @endif>Drop tasks here</div>
                </div>

                @if($status->id == $doneId && $hiddenDone && !request('all_done'))
                    <a class="kb-more" href="{{ request()->fullUrlWithQuery(['all_done' => 1]) }}">Show {{ $hiddenDone }} older completed {{ \Illuminate\Support\Str::plural('task', $hiddenDone) }}</a>
                @endif
            </section>
        @endforeach
    </div>

    <p class="ins-foot-note"><i class="fa-solid fa-keyboard"></i> Tip: press <kbd>/</kbd> to search. Moving a card to <strong>Done</strong> records today as the completion date; every move is saved in the task's activity history.</p>
</x-ins.page>

<div class="kb-toast" id="kb-toast" role="status" aria-live="polite"></div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
(function () {
    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var toast = document.getElementById('kb-toast'), toastTimer;

    function showToast(msg, isError) {
        toast.textContent = msg;
        toast.className = 'kb-toast is-on' + (isError ? ' is-error' : '');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toast.className = 'kb-toast'; }, 3200);
    }

    function refreshCounts() {
        document.querySelectorAll('.kb-col').forEach(function (col) {
            var n = col.querySelectorAll('.kb-card:not([hidden])').length;
            col.querySelector('[data-count]').textContent = n;
            col.querySelector('.kb-empty').hidden = col.querySelectorAll('.kb-card').length > 0;
        });
    }

    // Open a card with click / Enter (but not when dragging or clicking a link)
    document.querySelectorAll('.kb-card').forEach(function (card) {
        card.addEventListener('click', function (e) {
            if (e.target.closest('a') || card.classList.contains('kb-dragging')) return;
            location.href = card.dataset.url;
        });
        card.addEventListener('keydown', function (e) { if (e.key === 'Enter') location.href = card.dataset.url; });
    });

    // Instant search (also submits to the server on Enter so filters can be shared as a link)
    var q = document.getElementById('kb-q');
    q.addEventListener('input', function () {
        var term = q.value.trim().toLowerCase();
        document.querySelectorAll('.kb-card').forEach(function (c) { c.hidden = term && c.dataset.search.indexOf(term) === -1; });
        refreshCounts();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === '/' && !/input|textarea|select/i.test(document.activeElement.tagName)) { e.preventDefault(); q.focus(); }
    });

    if (!window.Sortable) { showToast('Drag and drop could not load - use the task page to change status.', true); return; }

    document.querySelectorAll('.kb-list').forEach(function (list) {
        new Sortable(list, {
            group: 'tasks',
            animation: 160,
            draggable: '.kb-card',
            ghostClass: 'kb-ghost',
            chosenClass: 'kb-chosen',
            dragClass: 'kb-drag',
            delay: 120, delayOnTouchOnly: true,
            onStart: function (evt) { evt.item.classList.add('kb-dragging'); document.getElementById('kb-board').classList.add('is-dragging'); },
            onEnd: function (evt) {
                var card = evt.item;
                document.getElementById('kb-board').classList.remove('is-dragging');
                setTimeout(function () { card.classList.remove('kb-dragging'); }, 50);
                refreshCounts();
                if (evt.from === evt.to) return; // reordering inside a column is not saved

                var from = evt.from, oldIndex = evt.oldIndex;
                card.classList.add('is-saving');

                fetch('{{ url('admin/tasks') }}/' + card.dataset.taskId + '/update-status', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ status_id: evt.to.dataset.statusId })
                })
                .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                .then(function (data) {
                    card.classList.remove('is-saving');
                    card.classList.toggle('is-done', data.done);
                    card.classList.toggle('is-over', data.overdue);
                    card.querySelector('[data-progress]').style.width = data.progress + '%';
                    card.querySelector('[data-progress-label]').textContent = data.progress + '%';
                    var due = card.querySelector('[data-due]');
                    if (due && data.done && data.completed_on) {
                        due.className = 'kb-due is-done'; due.innerHTML = '<i class="fa-solid fa-check"></i> ' + data.completed_on;
                    }
                    showToast(data.message);
                })
                .catch(function () {
                    // Put the card back where it was so the board never shows an unsaved state.
                    card.classList.remove('is-saving');
                    from.insertBefore(card, from.children[oldIndex] || from.querySelector('.kb-empty'));
                    refreshCounts();
                    showToast('Could not move the task - please try again.', true);
                });
            }
        });
    });
})();
</script>
@endpush
