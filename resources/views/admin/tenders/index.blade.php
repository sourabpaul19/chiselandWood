@extends('layouts.admin')
@section('title', 'Tenders')

@section('content')
@php
    $decTone = ['pending' => 'warn', 'go' => 'pos', 'no_go' => 'neg'];
    $statusTone = ['open' => 'info', 'submitted' => 'brand', 'won' => 'pos', 'lost' => 'neg', 'dropped' => 'muted'];
@endphp
<x-ins.page title="Tenders" eyebrow="Pre-sales" :printable="false" export="tenders-table"
            subtitle="Every tender from notice to result - deadlines, EMD, risk and the GO / NO-GO decision that has to be made before anyone estimates.">
    <x-slot:actions>
        @if(auth()->user()->hasPermission('tenders.create'))
            <a href="{{ route('admin.tenders.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Register tender</a>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-5">
        <x-ins.kpi label="Open tenders" :value="$stats['open']" icon="fa-file-contract" tone="hero"><span>{{ inr_short($stats['open_value']) }} in play</span></x-ins.kpi>
        <x-ins.kpi label="Awaiting GO / NO-GO" :value="$stats['awaiting']" icon="fa-scale-unbalanced" :tone="$stats['awaiting'] ? 'warn' : 'pos'" :href="route('admin.tenders.index', ['decision' => 'pending', 'status' => 'open'])" />
        <x-ins.kpi label="Due in 7 days" :value="$stats['due_week']" icon="fa-hourglass-half" :tone="$stats['due_week'] ? 'neg' : null"><span>GO tenders to submit</span></x-ins.kpi>
        <x-ins.kpi label="EMD locked up" :value="inr_short($stats['emd_locked'])" icon="fa-vault" tone="info"><span>paid, not yet refunded</span></x-ins.kpi>
        <x-ins.kpi label="Win rate" :value="$stats['win_rate'] === null ? '–' : $stats['win_rate'] . '%'" icon="fa-trophy" tone="pos"><span>won vs lost</span></x-ins.kpi>
    </div>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Title, number, client">
                <select name="decision" class="form-select form-select-sm"><option value="">Any decision</option>
                    @foreach(['pending' => 'Awaiting decision', 'go' => 'GO', 'no_go' => 'NO-GO'] as $k => $v)<option value="{{ $k }}" @selected(request('decision') === $k)>{{ $v }}</option>@endforeach</select>
                <select name="status" class="form-select form-select-sm"><option value="">Any status</option>
                    @foreach(['open', 'submitted', 'won', 'lost', 'dropped'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
                <button class="ins-btn"><i class="fa-solid fa-filter"></i> Filter</button>
                @if(request()->hasAny(['q', 'decision', 'status']))<a href="{{ route('admin.tenders.index') }}" class="ins-btn">Clear</a>@endif
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="tenders-table">
                <thead><tr><th>Tender</th><th>Client</th><th class="text-end">Value</th><th>Deadline</th><th>EMD</th><th>Risk</th><th>Decision</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($tenders as $t)
                    @php $days = $t->daysLeft(); @endphp
                    <tr>
                        <td><a href="{{ route('admin.tenders.show', $t) }}" class="fw-semibold">{{ $t->title }}</a>
                            <div class="os-muted">{{ $t->tender_no }}{{ $t->reference_no ? ' · ' . $t->reference_no : '' }}{{ $t->owner ? ' · ' . $t->owner->name : '' }}</div></td>
                        <td>{{ $t->clientLabel() }}@if($t->location)<div class="os-muted">{{ $t->location }}</div>@endif</td>
                        <td class="text-end fw-semibold">{{ $t->tender_value ? inr($t->tender_value) : '—' }}</td>
                        <td class="text-nowrap">
                            @if($t->submission_deadline)
                                {{ $t->submission_deadline->format('d M Y') }}
                                @if($t->status === 'open')<div class="{{ $days < 0 ? 'ins-neg' : ($days <= 3 ? 'ins-warn' : 'os-muted') }}" style="font-size:12px">{{ $days < 0 ? abs($days) . ' days ago' : ($days === 0 ? 'today' : 'in ' . $days . ' days') }}</div>@endif
                            @else — @endif
                        </td>
                        <td>{{ $t->emd_amount ? inr($t->emd_amount) : '—' }}@if($t->emd_amount)<div class="os-muted">{{ str_replace('_', ' ', $t->emd_status) }}</div>@endif</td>
                        <td>@if($t->risk_level)<span class="os-pill is-{{ ['low' => 'pos', 'medium' => 'warn', 'high' => 'neg'][$t->risk_level] }}">{{ ucfirst($t->risk_level) }}</span>@else — @endif</td>
                        <td><span class="os-pill is-{{ $decTone[$t->decision] }}">{{ ['pending' => 'Awaiting', 'go' => 'GO', 'no_go' => 'NO-GO'][$t->decision] }}</span></td>
                        <td><span class="os-pill is-{{ $statusTone[$t->status] ?? 'muted' }}">{{ ucfirst($t->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="ins-empty">No tenders yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $tenders->links() }}</div>
</x-ins.page>
@endsection
