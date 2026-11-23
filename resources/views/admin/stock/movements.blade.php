@extends('layouts.admin')
@section('title', 'Stock movements')

@section('content')
@php $tone = ['issue' => 'warn', 'return' => 'pos', 'transfer' => 'info', 'wastage' => 'neg', 'adjustment' => 'muted']; @endphp
<x-ins.page title="Stock movements" eyebrow="Inventory" :printable="false" export="mv-table"
            subtitle="Site issues, returns, transfers between locations, wastage write-offs and stock-count adjustments.">
    <x-slot:actions>
        <a href="{{ route('admin.stock.index') }}" class="ins-btn"><i class="fa-solid fa-boxes-stacked"></i> Stock</a>
        @if(auth()->user()->hasPermission('inventory.create'))
            <div class="dropdown"><button class="ins-btn ins-btn-primary" data-bs-toggle="dropdown"><i class="fa-solid fa-plus"></i> New</button>
                <div class="dropdown-menu dropdown-menu-end">@foreach(\App\Models\MaterialMovement::TYPES as $k => $label)<a class="dropdown-item" href="{{ route('admin.stock.create', ['type' => $k]) }}">{{ $label }}</a>@endforeach</div></div>
        @endif
    </x-slot:actions>

    <nav class="os-tabs">
        <a href="{{ route('admin.stock.movements') }}" class="{{ !request('type') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(\App\Models\MaterialMovement::TYPES as $k => $label)<a href="{{ route('admin.stock.movements', ['type' => $k]) }}" class="{{ request('type') === $k ? 'is-on' : '' }}">{{ $label }} <b>{{ $counts[$k] ?? 0 }}</b></a>@endforeach
    </nav>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">@if(request('type'))<input type="hidden" name="type" value="{{ request('type') }}">@endif
                <select name="project" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All projects</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(request('project') == $p->id)>{{ $p->name }}</option>@endforeach</select></form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="mv-table">
                <thead><tr><th>No.</th><th>Date</th><th>Type</th><th>From → to</th><th>Project</th><th>Lines</th><th class="text-end">Value</th><th>By</th></tr></thead>
                <tbody>
                @forelse($movements as $m)
                    <tr>
                        <td><a href="{{ route('admin.stock.movement', $m) }}" class="fw-semibold">{{ $m->movement_no }}</a></td>
                        <td>{{ $m->movement_date->format('d M Y') }}</td>
                        <td><span class="os-pill is-{{ $tone[$m->type] }}">{{ \App\Models\MaterialMovement::TYPES[$m->type] }}</span></td>
                        <td>{{ $m->fromWarehouse?->code ?? ($m->type === 'issue' ? '' : '—') }}{{ $m->toWarehouse ? ' → ' . $m->toWarehouse->code : ($m->type === 'issue' ? ' → site use' : '') }}</td>
                        <td>@if($m->project)<a href="{{ route('admin.stock.project', $m->project) }}">{{ $m->project->name }}</a>@endif</td>
                        <td>{{ $m->items->count() }}</td>
                        <td class="text-end">{{ inr($m->total_value) }}</td>
                        <td class="os-muted">{{ $m->creator?->name }}{{ $m->received_by ? ' → ' . $m->received_by : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="ins-empty">No movements yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $movements->links() }}</div>
</x-ins.page>
@endsection
