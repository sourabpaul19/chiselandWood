@extends(\App\Support\SiteAccess::layout())
@section('title', 'QA/QC · ' . $project->name)

@section('content')
@php $rTone = ['pass' => 'pos', 'conditional' => 'warn', 'fail' => 'neg']; @endphp
<x-ins.page title="QA/QC inspections" :eyebrow="$project->name" :printable="true" subtitle="Inspect work against the checklist library. Failed points can raise snags straight away.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('site._nav', ['active' => 'inspections'])

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Inspections" :value="$inspections->count()" icon="fa-list-check" tone="hero" />
        <x-ins.kpi label="First-time pass rate" :value="$inspections->count() ? round($inspections->where('result', 'pass')->count() / $inspections->count() * 100) . '%' : '—'" icon="fa-circle-check" tone="pos" />
        <x-ins.kpi label="Open" :value="$inspections->where('status', 'open')->count()" icon="fa-folder-open" :tone="$inspections->where('status', 'open')->count() ? 'warn' : null"><span>awaiting rectification</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:12px;min-width:0">
            @forelse($inspections as $i)
                <x-ins.panel :title="$i->inspection_no . ' · ' . $i->checklist->name" :sub="$i->inspection_date->format('d M Y') . ' · ' . ($i->location ?: 'no location') . ' · ' . ($i->inspector?->name ?? '') . ($i->wbs ? ' · ' . $i->wbs->code : '')">
                    <x-slot:head><div class="d-flex gap-2"><span class="os-pill is-{{ $rTone[$i->result] }}">{{ ucfirst($i->result) }}</span><span class="os-pill is-{{ $i->status === 'open' ? 'warn' : 'muted' }}">{{ ucfirst($i->status) }}</span></div></x-slot:head>
                    <ul class="mb-2 ps-3" style="font-size:13px">
                        @foreach($i->results as $r)
                            <li class="{{ $r['result'] === 'fail' ? 'ins-neg fw-semibold' : ($r['result'] === 'na' ? 'os-muted' : '') }}">{{ $r['result'] === 'ok' ? '✓' : ($r['result'] === 'fail' ? '✗' : '–') }} {{ $r['point'] }}{{ !empty($r['remark']) ? ' - ' . $r['remark'] : '' }}</li>
                        @endforeach
                    </ul>
                    @if($i->rectification)<div class="os-step-comment">Rectify: {{ $i->rectification }}</div>@endif
                    @if($i->snags->isNotEmpty())<div class="os-muted mt-1">Snags: @foreach($i->snags as $s)<span class="os-pill is-{{ $s->status === 'closed' ? 'pos' : 'warn' }} ms-1">{{ $s->snag_no }} {{ $s->status }}</span>@endforeach</div>@endif
                    @if($i->status === 'open' && $canClose)
                        <form method="POST" action="{{ route('site.inspections.close', [$project, $i]) }}" class="d-flex gap-2 mt-2">@csrf
                            <input name="closure_note" class="form-control form-control-sm" placeholder="Re-inspected and accepted…"><button class="ins-btn">Close inspection</button></form>
                    @elseif($i->closure_note)<div class="os-muted mt-1">Closed: {{ $i->closure_note }}</div>@endif
                </x-ins.panel>
            @empty
                <div class="ins-empty">No inspections yet.</div>
            @endforelse
        </div>
        @if(\App\Support\SiteAccess::can(auth()->user(), $project, 'quality.create'))
            <x-ins.panel title="New inspection">
                <form method="POST" action="{{ route('site.inspections.store', $project) }}" class="d-grid gap-2" id="insp-form">@csrf
                    <select name="qa_checklist_id" class="form-select" id="cl-pick">@foreach($checklists as $c)<option value="{{ $c->id }}" data-points="{{ json_encode($c->points) }}">{{ $c->name }}</option>@endforeach</select>
                    <div class="d-flex gap-2"><input name="location" class="form-control" placeholder="Location"><input type="date" name="inspection_date" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                    <select name="wbs_id" class="form-select"><option value="">WBS line…</option>@foreach($project->wbs as $w)<option value="{{ $w->id }}">{{ $w->code }} · {{ $w->name }}</option>@endforeach</select>
                    <div id="cl-points"></div>
                    <textarea name="rectification" rows="2" class="form-control" placeholder="What must be rectified (if anything failed)"></textarea>
                    <label class="form-check"><input type="checkbox" name="raise_snags" value="1" class="form-check-input" checked> Raise a snag for each failed point</label>
                    <button class="ins-btn ins-btn-primary">Save inspection</button>
                </form>
            </x-ins.panel>
        @endif
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var pick = document.getElementById('cl-pick'), box = document.getElementById('cl-points'); if (!pick) return;
    function render() {
        var pts = JSON.parse(pick.selectedOptions[0].dataset.points || '[]'); box.innerHTML = '';
        pts.forEach(function (p, i) {
            var d = document.createElement('div'); d.className = 'py-2'; d.style.borderBottom = '1px solid var(--ins-line)';
            d.innerHTML = '<div style="font-size:13px" class="mb-1"></div><div class="d-flex gap-2 align-items-center"><select name="point[' + i + ']" class="form-select form-select-sm" style="max-width:110px"><option value="ok">OK</option><option value="fail">Fail</option><option value="na">N/A</option></select><input name="remark[' + i + ']" class="form-control form-control-sm" placeholder="Remark"></div>';
            d.firstChild.textContent = (i + 1) + '. ' + p; box.appendChild(d);
        });
    }
    pick.addEventListener('change', render); render();
})();
</script>
@endpush
