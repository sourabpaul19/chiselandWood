@extends('layouts.admin')
@section('title', 'Material indents')

@section('content')
@php $tone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'info', 'rejected' => 'neg', 'partially_ordered' => 'brand', 'ordered' => 'pos', 'closed' => 'muted', 'cancelled' => 'muted']; @endphp
<x-ins.page title="Material indents" eyebrow="Procurement" :printable="false" export="ind-table"
            subtitle="Site and store requests for material - checked against the project budget, approved, then quoted and ordered.">
    <x-slot:actions>
        <a href="{{ route('admin.rfqs.index') }}" class="ins-btn"><i class="fa-solid fa-scale-balanced"></i> RFQs</a>
        @if(auth()->user()->hasPermission('indents.create'))<a href="{{ route('admin.indents.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> New indent</a>@endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-5">
        <x-ins.kpi label="Awaiting approval" :value="$stats['pending']" icon="fa-stamp" tone="hero" :href="route('admin.indents.index', ['status' => 'pending'])" />
        <x-ins.kpi label="Approved, to order" :value="$stats['to_order']" icon="fa-cart-shopping" tone="info" :href="route('admin.indents.index', ['status' => 'open'])" />
        <x-ins.kpi label="Over budget" :value="$stats['over']" icon="fa-triangle-exclamation" :tone="$stats['over'] ? 'neg' : 'pos'"><span>open indents</span></x-ins.kpi>
        <x-ins.kpi label="Urgent" :value="$stats['urgent']" icon="fa-bolt" :tone="$stats['urgent'] ? 'warn' : null" />
        <x-ins.kpi label="Past required date" :value="$stats['late']" icon="fa-clock" :tone="$stats['late'] ? 'neg' : null"><span>not yet fully ordered</span></x-ins.kpi>
    </div>

    <nav class="os-tabs">
        <a href="{{ route('admin.indents.index') }}" class="{{ !request('status') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(['pending', 'approved', 'partially_ordered', 'ordered', 'draft', 'rejected'] as $s)
            <a href="{{ route('admin.indents.index', ['status' => $s]) }}" class="{{ request('status') === $s ? 'is-on' : '' }}">{{ \App\Models\MaterialIndent::STATUSES[$s] }} <b>{{ $counts[$s] ?? 0 }}</b></a>
        @endforeach
    </nav>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
                <select name="project" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All projects</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->name }}</option>@endforeach</select>
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Indent no.">
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="ind-table">
                <thead><tr><th>Indent</th><th>Project</th><th>Lines</th><th class="text-end">Est. value</th><th>Needed by</th><th>Raised by</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($indents as $i)
                    <tr>
                        <td><a href="{{ route('admin.indents.show', $i) }}" class="fw-semibold">{{ $i->indent_no }}</a>
                            @if($i->priority === 'urgent')<span class="os-pill is-neg ms-1">Urgent</span>@endif
                            @if($i->has_over_budget)<span class="os-pill is-warn ms-1" title="Some lines exceed the project budget">Over budget</span>@endif</td>
                        <td>{{ $i->project?->name ?? 'Stock / overhead' }}</td>
                        <td>{{ $i->items->count() }}</td>
                        <td class="text-end">{{ inr($i->estimated_value) }}</td>
                        <td class="{{ $i->required_by?->isPast() && in_array($i->status, ['approved', 'partially_ordered', 'pending']) ? 'ins-neg' : '' }}">{{ $i->required_by?->format('d M Y') ?? '—' }}</td>
                        <td>{{ $i->requester?->name }}</td>
                        <td><span class="os-pill is-{{ $tone[$i->status] }}">{{ \App\Models\MaterialIndent::STATUSES[$i->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="ins-empty">No indents yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $indents->links() }}</div>
</x-ins.page>
@endsection
