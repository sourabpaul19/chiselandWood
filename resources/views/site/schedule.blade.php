@extends(\App\Support\SiteAccess::layout())
@section('title', 'Schedule · ' . $project->name)

@section('content')
@php
    $rows = $an['rows'];
    $acts = $rows->pluck('activity');
    $start = $acts->min('start_date');
    $end = collect([$acts->max('end_date'), $an['finish'], $acts->max('actual_finish')])->filter()->max();
    $span = $start ? max(1, (int) $start->diffInDays($end) + 1) : 1;
    $pos = fn ($d) => $start ? round($start->diffInDays($d) / $span * 100, 2) : 0;
    $todayPos = $start ? $pos(today()) : null;
    $months = [];
    if ($start) { for ($m = $start->copy()->startOfMonth(); $m->lte($end); $m->addMonth()) { $months[] = $m->copy(); } }
@endphp
<x-ins.page title="Schedule" :eyebrow="$project->name" :printable="true" export="sched-table"
            :subtitle="$rows->count() . ' activities · ' . count($an['critical']) . ' on the critical path' . ($an['finish'] ? ' · forecast finish ' . $an['finish']->format('d M Y') . ($project->dueDate() && $an['finish']->gt($project->dueDate()) ? ' (after the ' . $project->dueDate()->format('d M') . ' deadline)' : '') : '')">
    <x-slot:actions>
        @if($canEdit && $rows->isEmpty() && $project->wbs->isNotEmpty())
            <form method="POST" action="{{ route('site.schedule.generate', $project) }}" class="m-0">@csrf<button class="ins-btn"><i class="fa-solid fa-wand-magic-sparkles"></i> Build from WBS</button></form>
        @endif
        @if($canEdit)<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#actModal" data-mode="create"><i class="fa-solid fa-plus"></i> Activity</button>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('site._nav', ['active' => 'schedule'])

    @if($rows->isEmpty())
        <div class="ins-empty">No schedule yet.{{ $canEdit ? ' Build it from the WBS or add activities.' : ' The project manager sets it up.' }}</div>
    @else
        <x-ins.panel title="Gantt" sub="Bar = planned · fill = actual % · red outline = critical path · line = today" :flush="true">
            <div class="ins-table-wrap">
                <div class="gantt" style="min-width:900px">
                    <div class="g-row g-head"><div class="g-name"></div><div class="g-track">
                        @foreach($months as $m)<span class="g-month" style="left:{{ max(0, $pos($m)) }}%">{{ $m->format('M y') }}</span>@endforeach
                    </div></div>
                    @foreach($rows as $r)
                        @php $a = $r->activity; $d = $a->delayDays(); $pct = $a->actualPct(); @endphp
                        <div class="g-row">
                            <div class="g-name"><b>{{ $a->code }}</b> {{ \Illuminate\Support\Str::limit($a->name, 26) }}</div>
                            <div class="g-track">
                                @if($todayPos !== null && $todayPos >= 0 && $todayPos <= 100)<span class="g-today" style="left:{{ $todayPos }}%"></span>@endif
                                <span class="g-bar {{ $r->critical ? 'is-crit' : '' }} {{ $d ? 'is-late' : '' }}" title="{{ $a->name }}: {{ $a->start_date->format('d M') }} → {{ $a->end_date->format('d M') }} · {{ $pct }}% done{{ $d ? ' · ' . $d . ' days late' : '' }}"
                                      style="left:{{ $pos($a->start_date) }}%;width:{{ max(0.8, round($a->durationDays() / $span * 100, 2)) }}%"><i style="width:{{ $pct }}%"></i></span>
                                @if(!$r->ef->eq($a->end_date))<span class="g-fc" title="Forecast finish {{ $r->ef->format('d M') }}" style="left:{{ $pos($r->ef) }}%"></span>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </x-ins.panel>

        <x-ins.panel :flush="true">
            <div class="ins-table-wrap">
                <table class="ins-table" id="sched-table">
                    <thead><tr><th>Activity</th><th>WBS</th><th>Start</th><th>Finish</th><th>Depends on</th><th>Responsible</th><th class="text-end">Planned %</th><th class="text-end">Actual %</th><th class="text-end">Delay</th><th class="text-end">Float</th>@if($canEdit)<th></th>@endif</tr></thead>
                    <tbody>
                    @foreach($rows as $r)
                        @php $a = $r->activity; $d = $a->delayDays(); @endphp
                        <tr class="{{ $r->critical ? 'table-crit' : '' }}">
                            <td><b>{{ $a->code }}</b> {{ $a->name }}@if($r->critical) <span class="os-pill is-neg">critical</span>@endif
                                <div class="os-muted">{{ rtrim(rtrim(number_format($a->completed_qty, 2), '0'), '.') }} / {{ rtrim(rtrim(number_format($a->planned_qty, 2), '0'), '.') }} {{ $a->uom }}</div></td>
                            <td class="os-muted">{{ $a->wbs?->code }}</td>
                            <td>{{ $a->start_date->format('d M') }}@if($a->actual_start)<div class="os-muted">actual {{ $a->actual_start->format('d M') }}</div>@endif</td>
                            <td>{{ $a->end_date->format('d M') }}@if($a->actual_finish)<div class="ins-pos">done {{ $a->actual_finish->format('d M') }}</div>@endif</td>
                            <td class="os-muted">{{ collect($a->predecessors ?? [])->map(fn ($p) => $acts->firstWhere('id', $p)?->code)->filter()->implode(', ') ?: '—' }}</td>
                            <td>{{ $a->responsible?->name ?? '—' }}</td>
                            <td class="text-end">{{ $a->plannedPct() }}%</td>
                            <td class="text-end fw-semibold {{ $a->actualPct() + 10 < $a->plannedPct() ? 'ins-neg' : '' }}">{{ $a->actualPct() }}%</td>
                            <td class="text-end {{ $d ? 'ins-neg fw-semibold' : '' }}">{{ $d ? $d . 'd' : '—' }}</td>
                            <td class="text-end os-muted">{{ $r->float }}d</td>
                            @if($canEdit)
                                <td class="text-end text-nowrap">
                                    <button class="os-icon-btn" data-bs-toggle="modal" data-bs-target="#actModal" data-mode="edit"
                                            data-record="{{ json_encode($a->only(['id', 'code', 'name', 'wbs_id', 'uom', 'planned_qty', 'responsible_user_id']) + ['start_date' => $a->start_date->format('Y-m-d'), 'end_date' => $a->end_date->format('Y-m-d'), 'predecessors' => $a->predecessors ?? []]) }}"><i class="fa-solid fa-pen"></i></button>
                                    <form method="POST" action="{{ route('site.schedule.delete', [$project, $a]) }}" class="d-inline" onsubmit="return confirm('Remove {{ $a->code }}?')">@csrf @method('DELETE')<button class="os-icon-btn"><i class="fa-regular fa-trash-can"></i></button></form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
        <p class="ins-foot-note">Critical path: activities with no float - a day lost on any of them moves the finish date. Float = how many days an activity can slip without delaying the project.</p>
    @endif
</x-ins.page>

@if($canEdit)
<div class="modal fade" id="actModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content" data-create="{{ route('site.schedule.store', $project) }}" data-update="{{ route('site.schedule.update', [$project, '__ID__']) }}">
            @csrf <input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h5 class="modal-title" data-title-create="Add activity" data-title-edit="Edit activity">Activity</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-3"><label class="form-label">Code *</label><input name="code" class="form-control" required maxlength="20"></div>
                    <div class="col-md-9"><label class="form-label">Activity *</label><input name="name" class="form-control" required></div>
                    <div class="col-md-6"><label class="form-label">WBS line</label><select name="wbs_id" class="form-select"><option value="">—</option>@foreach($project->wbs as $w)<option value="{{ $w->id }}">{{ $w->code }} · {{ $w->name }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Responsible</label><select name="responsible_user_id" class="form-select"><option value="">—</option>@foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Start *</label><input type="date" name="start_date" class="form-control" required></div>
                    <div class="col-md-3"><label class="form-label">Finish *</label><input type="date" name="end_date" class="form-control" required></div>
                    <div class="col-md-3"><label class="form-label">Planned qty</label><input type="number" step="0.01" min="0" name="planned_qty" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Unit</label><input name="uom" class="form-control" maxlength="20" placeholder="sq.ft / % / nos"></div>
                    <div class="col-12"><label class="form-label">Can start after (finish-to-start)</label>
                        <select name="predecessors[]" class="form-select" multiple size="5">@foreach($acts as $a)<option value="{{ $a->id }}">{{ $a->code }} · {{ $a->name }}</option>@endforeach</select>
                        <div class="form-text">Ctrl / Cmd-click to pick several.</div></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form>
    </div>
</div>
@endif
@endsection

@push('styles')
<style>
.gantt { font-size: 12.5px; }
.g-row { display: flex; align-items: center; border-bottom: 1px solid var(--ins-line); min-height: 30px; }
.g-head { min-height: 26px; background: var(--ins-canvas); }
.g-name { width: 230px; flex: none; padding: 4px 10px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.g-track { position: relative; flex: 1; height: 30px; }
.g-head .g-track { height: 26px; }
.g-month { position: absolute; top: 5px; font-size: 11px; color: var(--ins-muted); border-left: 1px solid var(--ins-line-2); padding-left: 4px; height: 100vh; }
.g-bar { position: absolute; top: 8px; height: 14px; border-radius: 4px; background: var(--ins-info-bg); border: 1px solid var(--ins-info); overflow: hidden; }
.g-bar i { display: block; height: 100%; background: var(--ins-info); }
.g-bar.is-late { background: var(--ins-warn-bg); border-color: var(--ins-warn); } .g-bar.is-late i { background: var(--ins-warn); }
.g-bar.is-crit { box-shadow: 0 0 0 2px var(--ins-neg); }
.g-today { position: absolute; top: 0; bottom: 0; border-left: 2px dashed var(--ins-neg); z-index: 2; }
.g-fc { position: absolute; top: 6px; width: 2px; height: 18px; background: var(--ins-neg); }
.table-crit td:first-child { border-left: 3px solid var(--ins-neg); }
</style>
@endpush

@push('scripts')
<script>
(function () {
    var modal = document.getElementById('actModal'); if (!modal) return;
    modal.addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget, form = modal.querySelector('form'), title = modal.querySelector('.modal-title');
        var edit = btn && btn.dataset.mode === 'edit', rec = edit ? JSON.parse(btn.dataset.record) : {};
        form.reset();
        form.action = edit ? form.dataset.update.replace('__ID__', rec.id) : form.dataset.create;
        form.querySelector('[name=_method]').value = edit ? 'PUT' : 'POST';
        title.textContent = edit ? title.dataset.titleEdit : title.dataset.titleCreate;
        Object.keys(rec).forEach(function (k) { if (form.elements[k] && k !== 'predecessors') form.elements[k].value = rec[k] === null ? '' : rec[k]; });
        var sel = form.querySelector('[name="predecessors[]"]');
        Array.prototype.forEach.call(sel.options, function (o) { o.selected = (rec.predecessors || []).map(String).indexOf(o.value) >= 0; o.disabled = edit && String(rec.id) === o.value; });
    });
})();
</script>
@endpush
