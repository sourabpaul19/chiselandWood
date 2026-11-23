@extends(\App\Support\SiteAccess::layout())
@section('title', 'Site · ' . $project->name)

@section('content')
@php
    $rows = $analysis['rows'];
    $late = $rows->filter(fn ($r) => $r->activity->delayDays() > 0);
    $crit = $rows->where('critical', true);
    $incidents = $safety30->whereIn('type', ['incident', 'near_miss'])->count();
@endphp
<x-ins.page :title="$project->name" eyebrow="Site" :printable="false"
            :subtitle="$project->project_id . ' · PM ' . ($project->projectManager?->name ?? '—') . ' · ' . $project->progress . '% complete' . ($analysis['finish'] ? ' · forecast finish ' . $analysis['finish']->format('d M Y') : '')">
    <x-slot:actions>
        @if(auth()->user()->role === 'admin')<a href="{{ route('admin.projects.show', $project) }}" class="ins-btn"><i class="fa-solid fa-diagram-project"></i> Project</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @include('site._nav', ['active' => 'hub'])

    <div class="os-approval {{ $mine?->check_out_at ? 'is-approved' : ($mine ? 'is-pending' : 'is-none') }} mb-3">
        <div class="os-approval-head">
            <div>
                <div class="os-approval-kicker"><i class="fa-solid fa-location-dot"></i> My attendance today</div>
                <div class="os-approval-state">
                    @if(!$mine) Not checked in
                    @elseif(!$mine->check_out_at) On site since {{ $mine->check_in_at->timezone('Asia/Kolkata')->format('h:i A') }}
                    @else {{ $mine->check_in_at->timezone('Asia/Kolkata')->format('h:i A') }} - {{ $mine->check_out_at->timezone('Asia/Kolkata')->format('h:i A') }} · {{ $mine->hours() }} h @endif
                </div>
                <div class="os-muted" id="geo-note">Your location is recorded with the check-in.</div>
            </div>
            @if(!$mine?->check_out_at)
                <form method="POST" action="{{ route('site.check-in', $project) }}" id="checkin-form" class="m-0">
                    @csrf
                    <input type="hidden" name="action" value="{{ $mine ? 'out' : 'in' }}">
                    <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="accuracy">
                    <button class="ins-btn ins-btn-primary" style="padding:12px 22px"><i class="fa-solid fa-{{ $mine ? 'right-from-bracket' : 'right-to-bracket' }}"></i> {{ $mine ? 'Check out' : 'Check in at site' }}</button>
                </form>
            @endif
        </div>
    </div>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Today's report" :value="$today ? ucfirst($today->status) : 'Not started'" icon="fa-clipboard-list" :tone="$today && $today->status !== 'draft' ? 'pos' : 'warn'"
                   :href="route('site.dpr.edit', $project)"><span>tap to {{ $today ? 'open' : 'start' }}</span></x-ins.kpi>
        <x-ins.kpi label="On site today" :value="$attendance->count()" icon="fa-user-check" tone="info" :href="route('site.attendance', $project)"><span>{{ $attendance->pluck('user.name')->take(3)->implode(', ') }}</span></x-ins.kpi>
        <x-ins.kpi label="Late activities" :value="$late->count()" icon="fa-hourglass-end" :tone="$late->count() ? 'neg' : 'pos'" :href="route('site.schedule', $project)"><span>{{ $crit->count() }} on the critical path</span></x-ins.kpi>
        <x-ins.kpi label="Open snags" :value="($snagCounts['open'] ?? 0) + ($snagCounts['rectified'] ?? 0) + ($snagCounts['verified'] ?? 0)" icon="fa-screwdriver-wrench" :href="route('site.snags', $project)"
                   :tone="($snagCounts['open'] ?? 0) ? 'warn' : 'pos'"><span>{{ $snagCounts['closed'] ?? 0 }} closed</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Recent daily reports" :link="route('site.dpr.index', $project)" link-text="All" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($recent as $r)
                <tr><td><a href="{{ route('site.dpr.show', [$project, $r]) }}" class="fw-semibold">{{ $r->report_date->format('D d M') }}</a><div class="os-muted">{{ $r->creator?->name }} · {{ $r->weather }}</div></td>
                    <td class="text-end">{{ number_format($r->manDays(), 1) }} man-days<div class="os-muted">{{ ucfirst($r->status) }}</div></td></tr>
            @empty
                <tr><td><div class="ins-empty">No reports yet.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <div style="display:grid;gap:16px">
            <x-ins.panel title="Behind schedule" :link="route('site.schedule', $project)" link-text="Gantt">
                @forelse($late->take(5) as $r)
                    <div class="d-flex justify-content-between py-1"><span>{{ $r->activity->code }} {{ $r->activity->name }} @if($r->critical)<span class="os-pill is-neg">critical</span>@endif</span>
                        <b class="ins-neg">{{ $r->activity->delayDays() }}d late</b></div>
                @empty
                    <p class="os-muted mb-0">{{ $rows->isEmpty() ? 'No schedule yet.' : 'Everything is on time.' }}</p>
                @endforelse
            </x-ins.panel>
            <x-ins.panel title="Last 30 days">
                <dl class="os-kv mb-0">
                    <dt>Man-days</dt><dd>{{ number_format($manDays30, 1) }}</dd>
                    <dt>Safety</dt><dd>{{ $safety30->where('type', 'toolbox_talk')->count() }} toolbox talks · {{ $incidents ? $incidents . ' incidents / near misses' : 'no incidents' }}</dd>
                    <dt>Open snags</dt><dd>@foreach($snags as $s)<div>{{ $s->snag_no }} · {{ \Illuminate\Support\Str::limit($s->issue, 40) }}</div>@endforeach @if($snags->isEmpty()) none @endif</dd>
                </dl>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var f = document.getElementById('checkin-form');
    if (!f) return;
    f.addEventListener('submit', function (e) {
        if (f.dataset.ready) return;
        e.preventDefault();
        var note = document.getElementById('geo-note');
        if (!navigator.geolocation) { f.dataset.ready = 1; f.submit(); return; }
        note.textContent = 'Getting your location…';
        navigator.geolocation.getCurrentPosition(function (p) {
            f.lat.value = p.coords.latitude; f.lng.value = p.coords.longitude; f.accuracy.value = Math.round(p.coords.accuracy);
            f.dataset.ready = 1; f.submit();
        }, function () { note.textContent = 'Location not available - checking in without it.'; f.dataset.ready = 1; f.submit(); }, {enableHighAccuracy: true, timeout: 8000});
    });
})();
</script>
@endpush
