@extends('layouts.admin')
@section('title', $v->variation_no . ' · ' . $v->title)

@section('content')
@php
    $u = auth()->user();
    $tone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'withdrawn' => 'muted'];
    $c = $v->contract;
@endphp
<x-ins.page :title="$v->title" eyebrow="Variations" :printable="true"
            :subtitle="$v->variation_no . ' · ' . $c->contract_no . ' ' . $c->title . ($v->project ? ' · ' . $v->project->project_id : '')">
    <x-slot:actions>
        <a href="{{ route('admin.contracts.show', $c) }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Contract</a>
        @if(in_array($v->status, ['draft', 'rejected'], true) && $u->hasPermission('variations.edit'))<a href="{{ route('admin.variations.edit', $v) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Variation" :value="((float) $v->amount < 0 ? '−' : '+') . inr_short(abs($v->amount))" icon="fa-code-branch" tone="hero"><span>excl. GST</span></x-ins.kpi>
        <x-ins.kpi label="Contract value" :value="inr_short($c->revisedValue() + ($v->status === 'approved' ? 0 : (float) $v->amount))" icon="fa-file-signature" tone="info">
            <span>{{ $v->status === 'approved' ? 'includes this variation' : 'if approved (now ' . inr_short($c->revisedValue()) . ')' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Margin" :value="$v->marginPct() === null ? '–' : $v->marginPct() . '%'" icon="fa-percent" :tone="$v->marginPct() === null ? null : ($v->marginPct() < 10 ? 'neg' : 'pos')">
            <span>{{ $v->cost_estimate !== null ? 'cost ' . inr($v->cost_estimate) : 'cost not estimated' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Time impact" :value="$v->time_impact_days ? sprintf('%+d days', $v->time_impact_days) : 'None'" icon="fa-calendar-plus"><span>{{ $c->revisedCompletion()?->format('d M Y') ? 'completion ' . $c->revisedCompletion()->format('d M Y') : '' }}</span></x-ins.kpi>
    </div>

    @if(!$v->mayExecute() && in_array($v->status, ['draft', 'pending', 'rejected'], true))
        <div class="ins-note mb-3" style="border-left:4px solid var(--ins-neg)"><i class="fa-solid fa-hand"></i> <b>No work on this variation yet.</b> It is not approved{{ $c->allow_variation_before_approval ? ' and early start was not permitted' : ', and the contract does not allow work before approval' }}.</div>
    @elseif($v->status === 'pending' && $v->execution_allowed)
        <div class="ins-note mb-3" style="border-left:4px solid var(--ins-warn)"><i class="fa-solid fa-triangle-exclamation"></i> Work has been allowed to start before approval - the value is at risk until approved.</div>
    @endif

    @include('partials.approval-box', [
        'approval' => $approval,
        'canDecide' => $canDecide,
        'submitRoute' => in_array($v->status, ['draft', 'rejected'], true) && $u->hasPermission('variations.edit') ? route('admin.variations.submit', $v) : null,
        'submitLabel' => $v->status === 'rejected' ? 'Send for approval again' : 'Send for approval',
    ])

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Details">
            <dl class="os-kv">
                <dt>Status</dt><dd><span class="os-pill is-{{ $tone[$v->status] }}">{{ ucfirst($v->status) }}</span>{{ $v->approved_at ? ' · ' . $v->approved_at->timezone('Asia/Kolkata')->format('d M Y') : '' }}</dd>
                <dt>Reason</dt><dd>{{ \App\Models\Variation::REASONS[$v->reason] }}</dd>
                <dt>Asked by</dt><dd>{{ $v->requested_by_name ?: '—' }}{{ $v->requested_on ? ' · ' . $v->requested_on->format('d M Y') : '' }}</dd>
                <dt>WBS</dt><dd>{{ $v->wbs?->label() ?? '—' }}</dd>
                <dt>Client agreed</dt><dd>{{ $v->client_approved ? 'Yes' : 'Not yet' }}{{ $v->client_approval_ref ? ' · ' . $v->client_approval_ref : '' }}</dd>
                <dt>Raised by</dt><dd>{{ $v->creator?->name }} · {{ $v->created_at->format('d M Y') }}</dd>
            </dl>
            @if($v->description)<div class="mt-3" style="white-space:pre-line">{{ $v->description }}</div>@endif
        </x-ins.panel>
        <div style="display:grid;gap:16px">
            @if($c->variation_rules)<div class="ins-note" style="white-space:pre-line"><b>Contract variation rules:</b> {{ $c->variation_rules }}</div>@endif
            @if(in_array($v->status, ['draft', 'pending', 'rejected'], true) && $u->hasPermission('variations.edit'))
                <form method="POST" action="{{ route('admin.variations.withdraw', $v) }}" onsubmit="return confirm('Withdraw {{ $v->variation_no }}?')">@csrf
                    <button class="ins-btn os-btn-danger"><i class="fa-solid fa-ban"></i> Withdraw</button></form>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection
