@extends('layouts.admin')
@section('title', 'Approvals')

@section('content')
@php
    $tabs = ['mine' => ['Waiting for me', 'fa-inbox'], 'mine_requested' => ['Raised by me', 'fa-paper-plane']];
    if ($seeAll) { $tabs['pending'] = ['All pending', 'fa-hourglass-half']; $tabs['decided'] = ['Decided', 'fa-check-double']; }
    $avg = $stats['avg_hours'];
    $avgLabel = $avg === null ? '–' : ($avg < 60 ? round($avg) . ' min' : ($avg < 2880 ? round($avg / 60, 1) . ' h' : round($avg / 1440, 1) . ' days'));
@endphp
<x-ins.page title="Approvals" eyebrow="Control" :printable="false"
            subtitle="Purchase orders and expenses waiting for sign-off, who has signed, and what is holding things up.">
    <x-slot:actions>
        @if(auth()->user()->hasPermission('approvals.view'))
            <a href="{{ route('admin.approval-rules.index') }}" class="ins-btn"><i class="fa-solid fa-sliders"></i> Approval rules</a>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Waiting for me" :value="$counts['mine']" icon="fa-inbox" :tone="$counts['mine'] ? 'hero' : 'pos'" :href="route('admin.approvals.index')">
            <span>{{ $counts['mine'] ? 'Your decision is needed' : 'Nothing waiting for you' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Value awaiting approval" :value="inr_short($stats['pending_value'])" icon="fa-indian-rupee-sign" tone="warn">
            <span>{{ $counts['pending'] }} open {{ \Illuminate\Support\Str::plural('request', $counts['pending']) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Average time to approve" :value="$avgLabel" icon="fa-stopwatch" tone="info">
            <span>{{ $stats['oldest'] ? 'oldest open: ' . \Carbon\Carbon::parse($stats['oldest'])->diffForHumans(null, true) : 'none open' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Last 30 days" :value="$stats['approved_30'] . ' / ' . $stats['rejected_30']" icon="fa-scale-balanced">
            <span>approved / rejected</span>
        </x-ins.kpi>
    </div>

    <nav class="os-tabs">
        @foreach($tabs as $k => [$label, $icon])
            <a href="{{ route('admin.approvals.index', ['tab' => $k] + request()->only('type')) }}" class="{{ $tab === $k ? 'is-on' : '' }}"><i class="fa-solid {{ $icon }}"></i> {{ $label }} <b>{{ $counts[$k] }}</b></a>
        @endforeach
    </nav>

    <x-ins.panel :flush="true">
        <x-slot:head>
            <form method="GET" class="os-filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All documents</option>
                    @foreach(\App\Models\ApprovalRule::DOCUMENT_TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}s</option>@endforeach
                </select>
            </form>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Document</th><th class="text-end">Amount</th><th>Raised by</th><th>Progress</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($requests as $r)
                    @php $step = $r->currentStep(); $canAct = $service->canAct($r, auth()->user()); @endphp
                    <tr>
                        <td>
                            <span class="os-pill is-muted">{{ $r->typeLabel() }}</span>
                            <a href="{{ route('admin.approvals.show', $r) }}" class="fw-semibold d-block mt-1">{{ $r->title }}</a>
                            <span class="os-muted">{{ $r->company?->code }} · raised {{ $r->created_at->diffForHumans() }}</span>
                        </td>
                        <td class="text-end fw-semibold">{{ inr($r->amount) }}</td>
                        <td>{{ $r->requester?->name ?? '—' }}</td>
                        <td>
                            <div class="d-flex gap-1 mb-1">
                                @foreach($r->steps as $s)
                                    @php
                                        $done = $r->actions->where('step', $s['sequence'])->where('action', 'approved')->isNotEmpty();
                                        $rej = $r->actions->where('step', $s['sequence'])->where('action', 'rejected')->isNotEmpty();
                                    @endphp
                                    <span title="{{ $s['label'] }}" style="height:6px;flex:1;min-width:24px;border-radius:9px;background:{{ $rej ? 'var(--ins-neg)' : ($done ? 'var(--ins-pos)' : ($r->status === 'pending' && $s['sequence'] == $r->current_step ? 'var(--ins-warn)' : 'var(--ins-line)')) }}"></span>
                                @endforeach
                            </div>
                            <span class="os-muted">{{ $r->status === 'pending' ? 'Step ' . $r->current_step . ' of ' . count($r->steps) . ': ' . ($step['label'] ?? '') : count($r->steps) . ' ' . \Illuminate\Support\Str::plural('step', count($r->steps)) }}</span>
                        </td>
                        <td><span class="os-pill is-{{ $r->status }}">{{ ucfirst($r->status) }}</span></td>
                        <td class="text-end">
                            <a href="{{ route('admin.approvals.show', $r) }}" class="ins-btn {{ $canAct ? 'ins-btn-primary' : '' }}">{{ $canAct ? 'Review' : 'Open' }} <i class="fa-solid fa-arrow-right"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="ins-empty"><i class="fa-regular fa-circle-check d-block mb-2" style="font-size:22px;color:var(--ins-pos)"></i>
                        {{ $tab === 'mine' ? 'Nothing is waiting for your approval.' : 'No requests here.' }}</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="mt-3">{{ $requests->links() }}</div>
</x-ins.page>
@endsection
