@extends(\App\Support\SiteAccess::layout())
@section('title', 'Safety · ' . $project->name)

@section('content')
@php
    $events = $records->whereIn('type', ['incident', 'near_miss']);
    $sevTone = ['low' => 'muted', 'medium' => 'warn', 'high' => 'neg', 'critical' => 'neg'];
@endphp
<x-ins.page title="Safety" :eyebrow="$project->name" :printable="true" export="safety-table" subtitle="PPE checks, toolbox talks, permits, inspections, incidents and near misses.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('site._nav', ['active' => 'safety'])

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Days without incident" :value="$daysSafe ?? '—'" icon="fa-shield-heart" :tone="$events->where('type', 'incident')->count() ? 'warn' : 'pos'" />
        <x-ins.kpi label="Toolbox talks" :value="$records->where('type', 'toolbox_talk')->count()" icon="fa-people-line" tone="info"><span>{{ $records->where('type', 'toolbox_talk')->sum('people_count') }} attendees in total</span></x-ins.kpi>
        <x-ins.kpi label="Incidents / near misses" :value="$events->where('type', 'incident')->count() . ' / ' . $events->where('type', 'near_miss')->count()" icon="fa-triangle-exclamation" :tone="$events->count() ? 'neg' : 'pos'">
            <span>{{ $records->sum('lost_hours') }} hours lost</span></x-ins.kpi>
        <x-ins.kpi label="Open actions" :value="$records->where('status', 'open')->count()" icon="fa-list-check" :tone="$records->where('status', 'open')->count() ? 'warn' : 'pos'" />
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel :flush="true">
            <table class="ins-table" id="safety-table">
                <thead><tr><th>Date</th><th>Type</th><th>What</th><th>Result</th><th>By</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($records as $r)
                    <tr>
                        <td class="text-nowrap">{{ $r->record_date->format('d M Y') }}</td>
                        <td><span class="os-pill is-{{ $r->isEvent() ? ($sevTone[$r->severity] ?? 'neg') : 'info' }}">{{ \App\Models\SafetyRecord::TYPES[$r->type] }}</span></td>
                        <td><b>{{ $r->title }}</b>@if($r->description)<div class="os-muted">{{ \Illuminate\Support\Str::limit($r->description, 100) }}</div>@endif
                            @if($r->corrective_action)<div class="os-step-comment">Action: {{ $r->corrective_action }}</div>@endif</td>
                        <td>@if($r->isEvent()){{ ucfirst($r->severity) }}{{ $r->injury ? ' · injury' : '' }}{{ (float) $r->lost_hours ? ' · ' . (float) $r->lost_hours . 'h lost' : '' }}
                            @elseif($r->compliant !== null)<span class="{{ $r->compliant ? 'ins-pos' : 'ins-neg' }}">{{ $r->compliant ? 'Compliant' : 'Not compliant' }}</span>
                            @elseif($r->people_count){{ $r->people_count }} people @endif</td>
                        <td class="os-muted">{{ $r->recorder?->name }}</td>
                        <td>@if($r->status === 'open')
                                @if($canClose)<form method="POST" action="{{ route('site.safety.close', [$project, $r]) }}" class="d-inline">@csrf<button class="ins-btn">Close</button></form>@else<span class="os-pill is-warn">Open</span>@endif
                            @else<span class="os-pill is-pos">Closed</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="ins-empty">Nothing recorded yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </x-ins.panel>
        @if(\App\Support\SiteAccess::can(auth()->user(), $project, 'quality.create'))
            <x-ins.panel title="Record">
                <form method="POST" action="{{ route('site.safety.store', $project) }}" enctype="multipart/form-data" class="d-grid gap-2" id="safety-form">@csrf
                    <select name="type" class="form-select" id="s-type">@foreach(\App\Models\SafetyRecord::TYPES as $k => $l)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $l }}</option>@endforeach</select>
                    <input type="date" name="record_date" class="form-control" value="{{ old('record_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}">
                    <input name="title" class="form-control" required maxlength="255" value="{{ old('title') }}" placeholder="Title - e.g. Toolbox: ladder safety">
                    <textarea name="description" rows="2" class="form-control" placeholder="Details">{{ old('description') }}</textarea>
                    <div class="s-f s-event"><select name="severity" class="form-select"><option value="">Severity…</option>@foreach(['low', 'medium', 'high', 'critical'] as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select></div>
                    <div class="s-f s-event d-flex gap-2"><label class="form-check mb-0 text-nowrap"><input type="checkbox" name="injury" value="1" class="form-check-input"> Injury</label><input type="number" step="0.5" min="0" name="lost_hours" class="form-control" placeholder="Hours lost"></div>
                    <div class="s-f s-check"><select name="compliant" class="form-select"><option value="">Result…</option><option value="1">Compliant</option><option value="0">Not compliant</option></select></div>
                    <div class="s-f s-talk"><input type="number" min="0" name="people_count" class="form-control" placeholder="People present"></div>
                    <textarea name="corrective_action" rows="2" class="form-control" placeholder="Corrective action (required for incidents / non-compliance)">{{ old('corrective_action') }}</textarea>
                    <input type="file" name="photo" accept="image/*" capture="environment" class="form-control">
                    <button class="ins-btn ins-btn-primary">Save</button>
                </form>
            </x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var t = document.getElementById('s-type'); if (!t) return;
    function sync() {
        var v = t.value, ev = v === 'incident' || v === 'near_miss', talk = v === 'toolbox_talk', check = !ev && !talk;
        document.querySelectorAll('.s-event').forEach(function (e) { e.style.display = ev ? '' : 'none'; });
        document.querySelectorAll('.s-talk').forEach(function (e) { e.style.display = talk ? '' : 'none'; });
        document.querySelectorAll('.s-check').forEach(function (e) { e.style.display = check ? '' : 'none'; });
    }
    t.addEventListener('change', sync); sync();
})();
</script>
@endpush
