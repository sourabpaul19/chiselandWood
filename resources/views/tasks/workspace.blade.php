@extends(auth()->user()->role === 'admin' ? 'layouts.admin' : 'layouts.portal')
@section('title', $task->task_id . ' · ' . $task->title)

@section('content')
@php
    $me = auth()->user();
    $role = $me->role;
    $statusName = $task->statusInfo->name ?? 'To Do';
    $statusTone = ['To Do' => '', 'In Progress' => 'is-brand', 'Review' => 'is-info', 'Done' => 'is-pos'][$statusName] ?? '';
    $prioTone = ['Urgent' => 'is-neg', 'High' => 'is-warn', 'Medium' => 'is-info', 'Low' => ''][$task->priority->name ?? ''] ?? '';
    $people = $task->people();
    $initials = fn ($n) => \Illuminate\Support\Str::of($n ?: '?')->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('');
    $roleLabel = ['admin' => 'ChiselWood', 'staff' => 'ChiselWood', 'client' => 'Client', 'vendor' => 'Contractor'];
    $roleTone  = ['admin' => 'is-brand', 'staff' => 'is-brand', 'client' => 'is-info', 'vendor' => 'is-warn'];
    $projectUrl = $task->project ? match ($role) {
        'admin' => route('admin.projects.show', $task->project_id),
        'staff' => route('staff.project', $task->project_id),
        'client' => route('client.projects.comments', $task->project_id),
        'vendor' => route('vendor.project.comments', $task->project_id),
        default => null,
    } : null;
    $done = $task->checklist->where('is_done', true)->count();
    $activityIcon = ['created' => 'fa-plus', 'status' => 'fa-arrows-rotate', 'priority' => 'fa-flag', 'due_date' => 'fa-calendar',
        'progress' => 'fa-gauge-high', 'checklist' => 'fa-list-check', 'visibility' => 'fa-eye', 'file' => 'fa-paperclip',
        'title' => 'fa-pen', 'assignees' => 'fa-user-group'];
    $newShown = false;
@endphp

<x-ins.page :title="$task->title" :eyebrow="$task->task_id . ($task->project ? ' · ' . $task->project->name : '')" :printable="false">
    <x-slot:actions>
        <a href="{{ $backUrl }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Tasks</a>
        @if($canManage)
            <a href="{{ route('admin.tasks.edit', $task->id) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit task</a>
        @endif
    </x-slot:actions>

    {{-- Summary strip --}}
    <div class="tw-strip">
        <span class="ins-pill {{ $statusTone }}">{{ $statusName }}</span>
        @if($task->priority)<span class="ins-pill {{ $prioTone }}"><i class="fa-solid fa-flag" style="font-size:9px"></i> {{ $task->priority->name }}</span>@endif
        <span class="tw-meta {{ $task->isOverdue() ? 'ins-neg' : '' }}">
            <i class="fa-regular fa-calendar"></i>
            @if($task->actual_due_date) Completed {{ $task->actual_due_date->format('d M Y') }}
            @elseif($task->due_date) Due {{ $task->due_date->format('d M Y') }}{{ $task->isOverdue() ? ' · overdue by ' . $task->due_date->diffInDays(today()) . ' days' : ($task->due_date->isToday() ? ' · today' : '') }}
            @else No due date @endif
        </span>
        <span class="tw-meta"><i class="fa-regular fa-comments"></i> {{ $stats['comments'] }}</span>
        <span class="tw-meta"><i class="fa-solid fa-paperclip"></i> {{ $stats['files'] }}</span>
        <span class="tw-people" title="{{ $people->pluck('name')->join(', ') }}">
            @foreach($people->take(4) as $p)<span class="tw-avatar">{{ $initials($p->name) }}</span>@endforeach
            @if($people->isEmpty())<span class="tw-meta">Unassigned</span>@endif
        </span>
    </div>

    @if(session('task_status'))<div class="alert alert-success">{{ session('task_status') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        {{-- ================= LEFT ================= --}}
        <div style="display:grid;gap:16px;min-width:0">

            <x-ins.panel title="Overview">
                <div class="d-flex justify-content-between align-items-baseline mb-1">
                    <small class="text-muted" style="font-weight:650">Progress</small>
                    <strong style="font-size:18px">{{ $task->progress }}%</strong>
                </div>
                <div class="ins-bar-track" style="height:10px"><div class="ins-bar-fill {{ $task->progress >= 100 ? 'is-pos' : '' }}" style="width:{{ $task->progress }}%"></div></div>
                <div class="tw-desc">
                    @if($task->description){!! nl2br(e($task->description)) !!}@else<span class="text-muted">No description.</span>@endif
                </div>
            </x-ins.panel>

            <x-ins.panel title="Checklist" :sub="$task->checklist->count() ? $done . ' of ' . $task->checklist->count() . ' done' : null">
                @if($task->checklist->isEmpty() && !$canWork)
                    <p class="text-muted mb-0" style="font-size:13px">No checklist for this task.</p>
                @endif
                <ul class="tw-checklist">
                    @foreach($task->checklist as $item)
                        <li class="{{ $item->is_done ? 'is-done' : '' }}">
                            @if($canWork)
                                <form method="POST" action="{{ route('tasks.checklist.toggle', $item->id) }}">@csrf
                                    <button type="submit" class="tw-check" aria-label="{{ $item->is_done ? 'Mark not done' : 'Mark done' }}: {{ $item->title }}"><i class="fa-{{ $item->is_done ? 'solid fa-square-check' : 'regular fa-square' }}"></i></button>
                                </form>
                            @else
                                <span class="tw-check" aria-hidden="true"><i class="fa-{{ $item->is_done ? 'solid fa-square-check' : 'regular fa-square' }}"></i></span>
                            @endif
                            <span class="tw-check-title">{{ $item->title }}</span>
                            @if($item->is_done && $item->doneBy)<small class="text-muted">{{ $item->doneBy->name }} · {{ $item->done_at->format('d M') }}</small>@endif
                            @if($canWork)
                                <form method="POST" action="{{ route('tasks.checklist.delete', $item->id) }}" class="ms-auto" onsubmit="return confirm('Remove this checklist item?')">@csrf @method('DELETE')
                                    <button type="submit" class="tw-x" aria-label="Remove {{ $item->title }}"><i class="fa-solid fa-xmark"></i></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if($canWork)
                    <form method="POST" action="{{ route('tasks.checklist.add', $task->id) }}" class="d-flex gap-2 mt-2">@csrf
                        <input type="text" name="title" class="textbox flex-grow-1" placeholder="Add a step, e.g. “Confirm laminate shade with client”" required maxlength="255" aria-label="New checklist item">
                        <button class="btn" type="submit"><i class="fa-solid fa-plus" style="font-size:11px"></i> Add</button>
                    </form>
                    @if($task->checklist->count())<small class="text-muted d-block mt-2">Progress follows the checklist automatically.</small>@endif
                @endif
            </x-ins.panel>

            <x-ins.panel title="Activity & discussion" flush>
                <x-slot:head>
                    <div class="ins-chips tw-filter" role="tablist" aria-label="Filter activity">
                        <button type="button" class="ins-chip is-active" data-filter="all">All</button>
                        <button type="button" class="ins-chip" data-filter="comment">Messages</button>
                        <button type="button" class="ins-chip" data-filter="activity">Updates</button>
                    </div>
                </x-slot:head>

                <ol class="tw-timeline" id="timeline">
                    @forelse($timeline as $e)
                        @php $it = $e['item']; $isNew = $lastRead && $e['at']->gt($lastRead) && (int) $it->user_id !== (int) $me->id; @endphp
                        @if($isNew && !$newShown)
                            @php $newShown = true; @endphp
                            <li class="tw-new" data-kind="all"><span>New since your last visit</span></li>
                        @endif

                        @if($e['kind'] === 'activity')
                            <li class="tw-act" data-kind="activity">
                                <span class="tw-act-ico"><i class="fa-solid {{ $activityIcon[$it->type] ?? 'fa-circle' }}"></i></span>
                                <span><strong>{{ (int) $it->user_id === (int) $me->id ? 'You' : ($it->user->name ?? 'System') }}</strong> {{ $it->summary }}
                                    @if($it->is_internal)<span class="ins-pill" style="font-size:10px;padding:1px 7px">internal</span>@endif
                                    <time title="{{ $it->created_at->format('d M Y, h:i A') }}">· {{ $it->created_at->diffForHumans() }}</time></span>
                            </li>
                        @else
                            @php $mine = (int) $it->user_id === (int) $me->id; @endphp
                            <li class="tw-msg {{ $it->is_internal ? 'is-internal' : '' }} {{ $mine ? 'is-mine' : '' }}" data-kind="comment" id="c{{ $it->id }}">
                                <span class="tw-avatar">{{ $initials($it->user->name ?? '?') }}</span>
                                <div class="tw-bubble">
                                    <div class="tw-bubble-head">
                                        <strong>{{ $mine ? 'You' : ($it->user->name ?? 'Former user') }}</strong>
                                        <span class="ins-pill {{ $roleTone[$it->user_type] ?? '' }}">{{ $roleLabel[$it->user_type] ?? ucfirst($it->user_type) }}</span>
                                        @if($it->is_internal)<span class="ins-pill is-warn"><i class="fa-solid fa-lock" style="font-size:9px"></i> Internal note</span>@endif
                                        <time title="{{ $it->created_at->format('d M Y, h:i A') }}">{{ $it->created_at->diffForHumans() }}{{ $it->edited_at ? ' · edited' : '' }}</time>
                                    </div>
                                    @if($it->body !== '')<p class="tw-body">{{ $it->body }}</p>@endif
                                    @if($it->attachments->count())
                                        <div class="tw-files-inline">
                                            @foreach($it->attachments as $a)
                                                @if($a->isImage())
                                                    <a href="{{ route('tasks.files.download', [$a->id, 'inline' => 1]) }}" target="_blank" class="tw-thumb"><img src="{{ route('tasks.files.download', [$a->id, 'inline' => 1]) }}" alt="{{ $a->original_name }}" loading="lazy"></a>
                                                @else
                                                    <a href="{{ route('tasks.files.download', $a->id) }}" class="tw-file-chip"><i class="fa-solid {{ $a->icon() }}"></i> {{ \Illuminate\Support\Str::limit($a->original_name, 28) }} <small>{{ $a->humanSize() }}</small></a>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                    @if($mine || $role === 'admin')
                                        <div class="tw-msg-actions">
                                            @if($mine)
                                                <details>
                                                    <summary>Edit</summary>
                                                    <form method="POST" action="{{ route('tasks.comment.update', $it->id) }}" class="mt-2">@csrf @method('PUT')
                                                        <textarea name="body" class="textbox w-100" rows="3" required aria-label="Edit message">{{ $it->body }}</textarea>
                                                        <button class="btn btn-sm btn-theme mt-2" type="submit">Save</button>
                                                    </form>
                                                </details>
                                            @endif
                                            <form method="POST" action="{{ route('tasks.comment.delete', $it->id) }}" onsubmit="return confirm('Delete this message and its files?')">@csrf @method('DELETE')
                                                <button type="submit">Delete</button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            </li>
                        @endif
                    @empty
                        <li class="tw-act" data-kind="all"><span class="text-muted">Nothing here yet.</span></li>
                    @endforelse
                </ol>

                {{-- Composer --}}
                <form method="POST" action="{{ route('tasks.comment', $task->id) }}" enctype="multipart/form-data" class="tw-composer" id="composer">
                    @csrf
                    <label for="tw-body" class="visually-hidden">Message</label>
                    <textarea id="tw-body" name="body" class="textbox w-100" rows="3" maxlength="5000"
                              placeholder="{{ in_array($role, ['client', 'vendor']) ? 'Ask a question, approve, or share an update with the team…' : 'Write an update, @mention a decision, or ask a question…' }}">{{ old('body') }}</textarea>
                    <div class="tw-composer-bar">
                        <label class="tw-attach"><i class="fa-solid fa-paperclip"></i> Attach
                            <input type="file" name="files[]" multiple hidden accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.csv,.dwg,.dxf,.skp,.zip"
                                   onchange="document.getElementById('tw-picked').textContent = this.files.length ? this.files.length + ' file(s) selected' : ''">
                        </label>
                        <small id="tw-picked" class="text-muted"></small>
                        @if($internal)
                            <label class="tw-internal"><input type="checkbox" name="is_internal" value="1" class="form-check-input"> Internal note <small class="text-muted">(hidden from client & contractors)</small></label>
                        @endif
                        <button type="submit" class="btn btn-theme ms-auto"><i class="fa-solid fa-paper-plane" style="font-size:11px"></i> Send</button>
                    </div>
                    @unless($internal)
                        <small class="text-muted d-block mt-2"><i class="fa-solid fa-circle-info"></i> Your message is visible to the ChiselWood team working on this task.</small>
                    @endunless
                </form>
            </x-ins.panel>
        </div>

        {{-- ================= RIGHT ================= --}}
        <div style="display:grid;gap:16px;min-width:0">
            @if($canWork)
                <x-ins.panel title="Update">
                    <form method="POST" action="{{ route('tasks.work', $task->id) }}">@csrf
                        <label class="form-label" for="tw-status">Status</label>
                        <div class="tw-status-row" role="radiogroup" aria-label="Status">
                            @foreach($statuses as $s)
                                <label class="tw-status-opt {{ (int) $task->status_id === (int) $s->id ? 'is-on' : '' }}">
                                    <input type="radio" name="status_id" value="{{ $s->id }}" {{ (int) $task->status_id === (int) $s->id ? 'checked' : '' }} onchange="this.form.submit()">
                                    {{ $s->name }}
                                </label>
                            @endforeach
                        </div>
                    </form>
                    <form method="POST" action="{{ route('tasks.work', $task->id) }}" class="mt-3">@csrf
                        <label class="form-label d-flex justify-content-between" for="tw-progress"><span>Progress</span> <output id="tw-progress-out">{{ $task->progress }}%</output></label>
                        <input type="range" id="tw-progress" name="progress" min="0" max="100" step="5" value="{{ $task->progress }}" class="form-range"
                               oninput="document.getElementById('tw-progress-out').textContent = this.value + '%'" {{ $task->checklist->count() ? 'disabled' : '' }}>
                        @if($task->checklist->count())
                            <small class="text-muted">Set by the checklist ({{ $done }}/{{ $task->checklist->count() }}).</small>
                        @else
                            <button class="btn btn-sm mt-1" type="submit">Save progress</button>
                        @endif
                    </form>
                </x-ins.panel>
            @endif

            <x-ins.panel title="Details">
                <dl class="tw-dl">
                    <dt>Project</dt><dd>@if($projectUrl)<a href="{{ $projectUrl }}">{{ $task->project->name }}</a>@else General @endif</dd>
                    @if($task->project && in_array($role, ['admin', 'staff', 'vendor']))
                        <dt>Client</dt><dd>{{ $task->project->client->company_name ?: ($task->project->client->user->name ?? '-') }}</dd>
                    @endif
                    <dt>Assigned to</dt>
                    <dd>@forelse($people as $p)<span class="tw-person"><span class="tw-avatar sm">{{ $initials($p->name) }}</span>{{ $p->name }}</span>@empty Unassigned @endforelse</dd>
                    <dt>Start</dt><dd>{{ $task->start_date?->format('d M Y') ?? '-' }}</dd>
                    <dt>Due</dt><dd class="{{ $task->isOverdue() ? 'ins-neg' : '' }}">{{ $task->due_date?->format('d M Y') ?? '-' }}</dd>
                    @if($task->actual_due_date)<dt>Completed</dt><dd class="ins-pos">{{ $task->actual_due_date->format('d M Y') }}</dd>@endif
                    <dt>Created</dt><dd>{{ $task->created_at?->format('d M Y') }}</dd>
                </dl>
            </x-ins.panel>

            @if($internal)
                <x-ins.panel title="Sharing" sub="Who outside the team can see this task">
                    @if($canManage)
                        <form method="POST" action="{{ route('tasks.visibility', $task->id) }}">@csrf
                            <label class="tw-toggle"><input type="checkbox" name="client_visible" value="1" class="form-check-input" {{ $task->client_visible ? 'checked' : '' }} {{ $task->project_id ? '' : 'disabled' }} onchange="this.form.submit()"> Client can see and comment</label>
                            <label class="tw-toggle"><input type="checkbox" name="vendor_visible" value="1" class="form-check-input" {{ $task->vendor_visible ? 'checked' : '' }} {{ $task->project_id ? '' : 'disabled' }} onchange="this.form.submit()"> Project contractors can see and comment</label>
                        </form>
                        @unless($task->project_id)<small class="text-muted">Link this task to a project to share it.</small>@endunless
                    @else
                        <p class="mb-0" style="font-size:13px">
                            @if($task->client_visible || $task->vendor_visible)
                                Shared with {{ implode(' and ', array_keys(array_filter(['the client' => $task->client_visible, 'vendors' => $task->vendor_visible]))) }}.
                            @else Internal - only the team can see it. @endif
                        </p>
                    @endif
                    <small class="text-muted d-block mt-2"><i class="fa-solid fa-lock"></i> Internal notes and internal files are never shown to clients or contractors.</small>
                </x-ins.panel>
            @endif

            <x-ins.panel title="Files" :sub="$files->count() ? $files->count() . ' ' . \Illuminate\Support\Str::plural('file', $files->count()) : null" flush>
                <ul class="ins-list">
                    @foreach($files as $a)
                        <li>
                            <span class="avatar"><i class="fa-solid {{ $a->icon() }}"></i></span>
                            <div class="main">
                                <a href="{{ route('tasks.files.download', $a->id) }}"><strong>{{ $a->original_name }}</strong></a>
                                <small>{{ $a->humanSize() }} · {{ $a->user->name ?? '' }} · {{ $a->created_at->format('d M') }}{{ $a->is_internal ? ' · internal' : '' }}</small>
                            </div>
                            @if((int) $a->user_id === (int) $me->id || $role === 'admin')
                                <div class="end">
                                    <form method="POST" action="{{ route('tasks.files.delete', $a->id) }}" onsubmit="return confirm('Remove this file?')">@csrf @method('DELETE')
                                        <button class="tw-x" type="submit" aria-label="Remove {{ $a->original_name }}"><i class="fa-solid fa-trash-can"></i></button>
                                    </form>
                                </div>
                            @endif
                        </li>
                    @endforeach
                    @if($internal)
                        @foreach($task->documents ?? [] as $doc)
                            <li>
                                <span class="avatar"><i class="fa-solid fa-file"></i></span>
                                <div class="main"><a href="{{ secure_file_url($doc) }}" target="_blank"><strong>{{ \Illuminate\Support\Str::after(basename($doc), '_') }}</strong></a><small>Attached when the task was created</small></div>
                            </li>
                        @endforeach
                    @endif
                    @if($files->isEmpty() && !($internal && $task->documents))
                        <li><div class="main"><small>No files yet.</small></div></li>
                    @endif
                </ul>
                <form method="POST" action="{{ route('tasks.files.upload', $task->id) }}" enctype="multipart/form-data" class="tw-upload">@csrf
                    <label class="tw-drop">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <span><strong>Choose files</strong> to upload<br><small>PDF, images, Office, CAD · up to 10 MB each</small></span>
                        <input type="file" name="files[]" multiple required hidden accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.csv,.dwg,.dxf,.skp,.zip" onchange="this.form.submit()">
                    </label>
                    @if($internal)
                        <label class="tw-toggle mt-2" style="font-size:12.5px"><input type="checkbox" name="is_internal" value="1" class="form-check-input"> Upload as internal</label>
                    @endif
                </form>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var chips = document.querySelectorAll('.tw-filter [data-filter]');
    chips.forEach(function (c) {
        c.addEventListener('click', function () {
            chips.forEach(function (x) { x.classList.toggle('is-active', x === c); });
            var f = c.dataset.filter;
            document.querySelectorAll('#timeline > li').forEach(function (li) {
                li.style.display = (f === 'all' || li.dataset.kind === f || li.dataset.kind === 'all') ? '' : 'none';
            });
        });
    });
    // Jump to the "new" marker, or a linked message, otherwise keep the page at the top.
    var target = location.hash ? document.querySelector(location.hash) : document.querySelector('.tw-new');
    if (target) { target.scrollIntoView({ block: 'center' }); target.classList.add('tw-flash'); }
    // Ctrl/Cmd + Enter sends
    var body = document.getElementById('tw-body');
    if (body) body.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') document.getElementById('composer').submit(); });
})();
</script>
@endpush
