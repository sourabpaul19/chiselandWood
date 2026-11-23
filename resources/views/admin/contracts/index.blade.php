@extends('layouts.admin')
@section('title', 'Contracts')

@section('content')
@php
    $tone = ['draft' => 'muted', 'active' => 'pos', 'completed' => 'info', 'closed' => 'muted', 'terminated' => 'neg'];
    $alertTone = ['red' => 'neg', 'amber' => 'warn', 'info' => 'info'];
    $alertIcon = ['payment' => 'fa-indian-rupee-sign', 'completion' => 'fa-flag-checkered', 'insurance' => 'fa-shield-halved', 'guarantee' => 'fa-building-columns', 'warranty' => 'fa-screwdriver-wrench', 'retention' => 'fa-vault'];
@endphp
<x-ins.page title="Contracts" eyebrow="Projects" :printable="false" export="contracts-table"
            subtitle="Every LOI, work order and agreement - value, variations, retention, guarantees and the dates that matter.">
    <x-slot:actions>
        @if(auth()->user()->hasPermission('contracts.create'))<a href="{{ route('admin.contracts.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> New contract</a>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Active contract value" :value="inr_short($stats['value'])" icon="fa-file-signature" tone="hero"><span>{{ $stats['active'] }} active, incl. variations</span></x-ins.kpi>
        <x-ins.kpi label="Approved variations" :value="inr_short($stats['variations'])" icon="fa-code-branch" tone="info" :href="route('admin.variations.index')" />
        <x-ins.kpi label="Retention held" :value="inr_short($stats['retention'])" icon="fa-vault"><span>on active contracts</span></x-ins.kpi>
        <x-ins.kpi label="Alerts this week" :value="$stats['urgent']" icon="fa-bell" :tone="$stats['urgent'] ? 'neg' : 'pos'"><span>{{ $alerts->count() }} in the next 30 days</span></x-ins.kpi>
    </div>

    @if($awaiting->isNotEmpty() && auth()->user()->hasPermission('contracts.create'))
        <div class="ins-note mb-3"><i class="fa-solid fa-handshake"></i> <b>Accepted quotations without a contract:</b>
            @foreach($awaiting as $q)
                <a href="{{ route('admin.contracts.create', ['quotation' => $q->id]) }}" class="os-pill is-brand ms-1 text-decoration-none">{{ $q->quotation_no }} · {{ \Illuminate\Support\Str::limit($q->estimate?->title, 30) }} · {{ inr_short($q->subtotal) }} → create contract</a>
            @endforeach
        </div>
    @endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div>
            <nav class="os-tabs" style="margin-top:0">
                <a href="{{ route('admin.contracts.index') }}" class="{{ !request('status') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
                @foreach(\App\Models\Contract::STATUSES as $k => $label)
                    <a href="{{ route('admin.contracts.index', ['status' => $k]) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ $label }} <b>{{ $counts[$k] ?? 0 }}</b></a>
                @endforeach
            </nav>
            <x-ins.panel :flush="true">
                <div class="ins-table-wrap">
                    <table class="ins-table" id="contracts-table">
                        <thead><tr><th>Contract</th><th>Client</th><th class="text-end">Value</th><th>Completion</th><th>Project</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($contracts as $c)
                            @php $varSum = $c->variations->where('status', 'approved')->sum('amount'); $end = $c->revisedCompletion(); @endphp
                            <tr>
                                <td><a href="{{ route('admin.contracts.show', $c) }}" class="fw-semibold">{{ $c->title }}</a>
                                    <div class="os-muted">{{ $c->contract_no }} · {{ \App\Models\Contract::TYPES[$c->contract_type] }}{{ $c->client_reference ? ' · ' . $c->client_reference : '' }}</div></td>
                                <td>{{ $c->client?->company_name ?: $c->client?->user?->name }}</td>
                                <td class="text-end fw-semibold">{{ inr($c->contract_value + $varSum) }}@if($varSum)<div class="os-muted">incl. {{ inr($varSum) }} VO</div>@endif</td>
                                <td class="{{ $c->status === 'active' && $end?->isPast() ? 'ins-neg' : '' }}">{{ $end?->format('d M Y') ?? '—' }}</td>
                                <td>@if($c->project)<a href="{{ route('admin.projects.show', $c->project) }}">{{ $c->project->project_id }}</a>@else <span class="os-muted">—</span>@endif</td>
                                <td><span class="os-pill is-{{ $tone[$c->status] }}">{{ \App\Models\Contract::STATUSES[$c->status] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="ins-empty">No contracts yet. Contracts start from an accepted quotation.</div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ins.panel>
            <div class="mt-3">{{ $contracts->links() }}</div>
        </div>

        <x-ins.panel title="Alerts" sub="Next 30 days and anything overdue">
            @forelse($alerts as $a)
                <a href="{{ $a['url'] }}" class="d-flex gap-2 py-2 text-decoration-none" style="border-bottom:1px solid var(--ins-line);color:var(--ins-ink)">
                    <span class="os-pill is-{{ $alertTone[$a['level']] }}" style="width:30px;height:30px;padding:0;justify-content:center;flex:none"><i class="fa-solid {{ $alertIcon[$a['type']] ?? 'fa-bell' }}" style="margin:0"></i></span>
                    <span><span class="fw-semibold d-block" style="font-size:13.5px">{{ $a['title'] }}</span>
                        <span class="os-muted d-block">{{ $a['contract'] }}</span><span style="font-size:12.5px">{{ $a['detail'] }}</span></span>
                </a>
            @empty
                <p class="os-muted mb-0"><i class="fa-regular fa-circle-check" style="color:var(--ins-pos)"></i> Nothing due in the next 30 days.</p>
            @endforelse
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection
