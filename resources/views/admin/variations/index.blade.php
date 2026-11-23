@extends('layouts.admin')
@section('title', 'Variations')

@section('content')
@php $tone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'withdrawn' => 'muted']; @endphp
<x-ins.page title="Variations" eyebrow="Projects" :printable="false" export="var-table"
            subtitle="Extra work, design changes and omissions. A variation changes the contract value only once it is approved.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Approved" :value="inr_short($stats['approved'])" icon="fa-circle-check" tone="hero"><span>added to contract values</span></x-ins.kpi>
        <x-ins.kpi label="Awaiting approval" :value="inr_short($stats['pending'])" icon="fa-hourglass-half" :tone="$stats['pending_n'] ? 'warn' : null"
                   :href="route('admin.variations.index', ['status' => 'pending'])"><span>{{ $stats['pending_n'] }} {{ \Illuminate\Support\Str::plural('variation', $stats['pending_n']) }}</span></x-ins.kpi>
        <x-ins.kpi label="Work before approval" :value="$stats['unapproved_work']" icon="fa-person-digging" :tone="$stats['unapproved_work'] ? 'neg' : 'pos'"><span>at commercial risk</span></x-ins.kpi>
        <x-ins.kpi label="Time added" :value="$stats['days'] . ' days'" icon="fa-calendar-plus" tone="info"><span>by approved variations</span></x-ins.kpi>
    </div>

    <nav class="os-tabs">
        <a href="{{ route('admin.variations.index') }}" class="{{ !request('status') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(['pending', 'draft', 'approved', 'rejected', 'withdrawn'] as $s)
            <a href="{{ route('admin.variations.index', ['status' => $s]) }}" class="{{ request('status') === $s ? 'is-on' : '' }}">{{ ucfirst($s) }} <b>{{ $counts[$s] ?? 0 }}</b></a>
        @endforeach
    </nav>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Number or title">
                <button class="ins-btn"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="var-table">
                <thead><tr><th>Variation</th><th>Contract / project</th><th>Reason</th><th class="text-end">Amount</th><th class="text-end">Time</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($variations as $v)
                    <tr>
                        <td><a href="{{ route('admin.variations.show', $v) }}" class="fw-semibold">{{ $v->title }}</a><div class="os-muted">{{ $v->variation_no }} · {{ $v->created_at->format('d M Y') }}</div></td>
                        <td><a href="{{ route('admin.contracts.show', $v->contract_id) }}">{{ $v->contract?->contract_no }}</a> {{ \Illuminate\Support\Str::limit($v->contract?->title, 30) }}
                            @if($v->project)<div class="os-muted">{{ $v->project->project_id }}</div>@endif</td>
                        <td>{{ \App\Models\Variation::REASONS[$v->reason] }}</td>
                        <td class="text-end fw-semibold {{ (float) $v->amount < 0 ? 'ins-neg' : '' }}">{{ (float) $v->amount < 0 ? '−' : '+' }}{{ inr(abs($v->amount)) }}</td>
                        <td class="text-end">{{ $v->time_impact_days ? sprintf('%+d', $v->time_impact_days) . 'd' : '—' }}</td>
                        <td><span class="os-pill is-{{ $tone[$v->status] }}">{{ ucfirst($v->status) }}</span>@if($v->execution_allowed && $v->status === 'pending')<div class="os-muted">work allowed</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="ins-empty">No variations. Raise one from an active contract.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $variations->links() }}</div>
</x-ins.page>
@endsection
