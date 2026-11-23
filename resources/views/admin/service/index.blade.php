@extends('layouts.admin')
@section('title', 'After-sales service')

@section('content')
@php $u = auth()->user(); $covTone = ['warranty' => 'pos', 'amc' => 'info', 'chargeable' => 'warn']; @endphp
<x-ins.page title="After-sales service" eyebrow="Service desk" :printable="true" export="svc-table"
            subtitle="Complaints and service requests from completed projects: who is on it, response time, parts, cost and the client's feedback.">
    <x-slot:actions>
        <a href="{{ route('admin.service.warranties') }}" class="ins-btn"><i class="fa-solid fa-shield-halved"></i> Warranties & AMC</a>
        @if($u->hasPermission('service.create'))<button class="ins-btn ins-btn-primary" data-bs-toggle="modal" data-bs-target="#tkModal"><i class="fa-solid fa-plus"></i> Request</button>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Open requests" :value="$stats['open']" icon="fa-headset" tone="hero"><span>{{ $stats['breached'] }} past response time</span></x-ins.kpi>
        <x-ins.kpi label="Resolved on time" :value="$stats['on_time'] !== null ? $stats['on_time'] . '%' : '—'" icon="fa-stopwatch" :tone="$stats['on_time'] !== null && $stats['on_time'] < 80 ? 'warn' : 'pos'"><span>within SLA (24h high · 72h medium · 7d low)</span></x-ins.kpi>
        <x-ins.kpi label="Client rating" :value="$stats['csat'] ? round($stats['csat'], 1) . ' / 5' : '—'" icon="fa-star" tone="info" />
        <x-ins.kpi label="Service cost / billed" :value="inr_short($stats['cost']) . ' / ' . inr_short($stats['billed'])" icon="fa-indian-rupee-sign" tone="warn"><span>labour + parts vs charged to clients</span></x-ins.kpi>
    </div>

    <nav class="os-tabs">
        <a href="{{ route('admin.service.index') }}" class="{{ request('status', 'open') === 'open' ? 'is-on' : '' }}">Not closed</a>
        @foreach(\App\Models\ServiceTicket::STATUSES as $k => $l)<a href="{{ route('admin.service.index', ['status' => $k]) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ \Illuminate\Support\Str::before($l, ' -') }} <b>{{ $counts[$k] ?? 0 }}</b></a>@endforeach
    </nav>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="svc-table">
                <thead><tr><th>Request</th><th>Client · project</th><th>Cover</th><th>Technician</th><th>Respond by</th><th class="text-end">Cost</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($tickets as $t)
                    <tr>
                        <td><a href="{{ route('admin.service.show', $t) }}" class="fw-semibold">{{ $t->ticket_no }}</a> <span class="os-pill is-{{ ['high' => 'neg', 'medium' => 'warn', 'low' => 'muted'][$t->priority] }}">{{ $t->priority }}</span><div>{{ $t->title }}</div><div class="os-muted">{{ \App\Models\ServiceTicket::CATEGORIES[$t->category] }} · via {{ $t->source }}</div></td>
                        <td>{{ $t->client?->user?->name }}<div class="os-muted">{{ $t->project?->name ?? '—' }}</div></td>
                        <td><span class="os-pill is-{{ $covTone[$t->coverage] }}">{{ $t->coverage }}</span></td>
                        <td>{{ $t->technician?->name() ?? '—' }}@if($t->scheduled_for)<div class="os-muted">visit {{ $t->scheduled_for->format('d M') }}</div>@endif</td>
                        <td class="{{ $t->slaBreached() ? 'ins-neg fw-semibold' : 'os-muted' }}">{{ $t->sla_due_at?->timezone('Asia/Kolkata')->format('d M, h:i A') }}{{ $t->slaBreached() ? ' · late' : '' }}</td>
                        <td class="text-end">{{ $t->totalCost() ? inr($t->totalCost()) : '—' }}</td>
                        <td><span class="os-pill is-{{ \App\Models\ServiceTicket::TONES[$t->status] }}">{{ \App\Models\ServiceTicket::STATUSES[$t->status] }}</span>@if($t->feedback_rating)<div class="ins-warn" style="font-size:12px">{{ str_repeat('★', $t->feedback_rating) }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No requests here.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>

@if($u->hasPermission('service.create'))
<div class="modal fade" id="tkModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('admin.service.store') }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title">Log a service request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="row g-2">
            <div class="col-md-6"><label class="form-label">Client *</label><select name="client_id" id="tk-client" class="form-select" required>@foreach($clients as $c)<option value="{{ $c->id }}">{{ $c->user?->name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Project</label><select name="project_id" id="tk-project" class="form-select"><option value="">—</option>@foreach($projects as $p)<option value="{{ $p->id }}" data-client="{{ $p->client_id }}">{{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Category *</label><select name="category" class="form-select">@foreach(\App\Models\ServiceTicket::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Priority *</label><select name="priority" class="form-select"><option value="medium">Medium (72h)</option><option value="high">High (24h)</option><option value="low">Low (7 days)</option></select></div>
            <div class="col-md-4"><label class="form-label">Came via</label><select name="source" class="form-select"><option value="phone">Phone</option><option value="visit">Site visit</option><option value="preventive">Preventive (AMC)</option></select></div>
            <div class="col-12"><label class="form-label">Title *</label><input name="title" class="form-control" required placeholder="e.g. Wardrobe shutter dropping"></div>
            <div class="col-12"><label class="form-label">Details *</label><textarea name="description" rows="3" class="form-control" required></textarea></div>
        </div><div class="form-text mt-2">Cover (warranty / AMC / chargeable) is worked out from the client's active AMC and project warranties.</div></div>
        <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Log request</button></div>
    </form></div></div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var c = document.getElementById('tk-client'), p = document.getElementById('tk-project'); if (!c) return;
    function f() { Array.prototype.forEach.call(p.options, function (o) { if (o.dataset.client) o.hidden = o.dataset.client !== c.value; }); if (p.selectedOptions[0] && p.selectedOptions[0].hidden) p.value = ''; }
    c.addEventListener('change', f); f();
})();
</script>
@endpush
