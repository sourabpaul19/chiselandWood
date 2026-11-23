@extends('layouts.admin')
@section('title', 'Control tower')

@section('content')
@php
    $cr = fn ($v) => abs($v) >= 10000000 ? '₹' . number_format($v / 10000000, 2) . ' Cr' : (abs($v) >= 100000 ? '₹' . number_format($v / 100000, 1) . ' L' : inr($v));
    $live = $projects->filter(fn ($p) => $p->contract > 0 && $p->margin !== null);
    $ragTone = ['red' => 'neg', 'amber' => 'warn', 'green' => 'pos'];
@endphp
<x-ins.page title="Control tower" eyebrow="Management" :printable="true" subtitle="Business, projects, cash, procurement and people - live from every module and the ledger.">
    <x-slot:actions><a href="{{ route('admin.control-tower.morning') }}" class="ins-btn"><i class="fa-solid fa-sun"></i> Morning screen</a></x-slot:actions>

    <h3 class="ct-h" id="business">Business</h3>
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Revenue this year" :value="$cr($b['revenue'])" icon="fa-arrow-trend-up" tone="hero"><span>net {{ $b['net_profit'] < 0 ? 'loss' : 'profit' }} {{ $cr(abs($b['net_profit'])) }}</span></x-ins.kpi>
        <x-ins.kpi label="Order book" :value="$cr($b['order_book'])" icon="fa-book" tone="info"><span>average project {{ $cr($b['avg_project']) }}</span></x-ins.kpi>
        <x-ins.kpi label="Pipeline (weighted)" :value="$cr($b['pipeline'])" icon="fa-filter" tone="warn"><span>{{ $cr($b['pipeline_gross']) }} unweighted · {{ $b['pipeline_count'] }} leads</span></x-ins.kpi>
        <x-ins.kpi label="Won / lost this year" :value="$b['won_count'] . ' / ' . $b['lost_count']" icon="fa-trophy" :tone="$b['won_count'] >= $b['lost_count'] ? 'pos' : 'neg'"><span>won {{ $cr($b['won_value']) }} · lost {{ $cr($b['lost_value']) }}</span></x-ins.kpi>
    </div>

    <h3 class="ct-h" id="projects">Projects</h3>
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Active projects" :value="$projects->count()" icon="fa-diagram-project" tone="hero"><span><span class="ins-pos">{{ $projects->where('rag', 'green')->count() }} green</span> · <span class="ins-warn">{{ $projects->where('rag', 'amber')->count() }} amber</span> · <span class="ins-neg">{{ $projects->where('rag', 'red')->count() }} red</span></span></x-ins.kpi>
        <x-ins.kpi label="Project revenue booked" :value="$cr($projects->sum('revenue'))" icon="fa-file-invoice" tone="info" />
        <x-ins.kpi label="Forecast profit" :value="$cr($live->sum('forecast_profit'))" icon="fa-sack-dollar" :tone="$live->sum('forecast_profit') >= 0 ? 'pos' : 'neg'"><span>margin {{ $live->sum('contract') ? round($live->sum('forecast_profit') / $live->sum('contract') * 100, 1) : 0 }}% on {{ $cr($live->sum('contract')) }}</span></x-ins.kpi>
        <x-ins.kpi label="Schedule variance" :value="($projects->whereNotNull('sv')->count() ? round($projects->whereNotNull('sv')->avg('sv')) : 0) . '%'" icon="fa-calendar-xmark" :tone="$projects->whereNotNull('sv')->avg('sv') < -5 ? 'warn' : 'pos'"><span>average actual vs planned progress</span></x-ins.kpi>
    </div>
    <x-ins.panel :flush="true">
        <table class="ins-table">
            <thead><tr><th>Project</th><th>RAG</th><th class="text-end">Contract</th><th class="text-end">Revenue</th><th class="text-end">Forecast profit</th><th class="text-end">Margin</th><th class="text-end">Progress / plan</th><th>Notes</th></tr></thead>
            <tbody>
            @foreach($projects as $p)
                <tr><td><a href="{{ route('admin.project-pl.show', $p->project) }}" class="fw-semibold">{{ $p->project->name }}</a></td>
                    <td><span class="os-pill is-{{ $ragTone[$p->rag] }}">{{ ucfirst($p->rag) }}</span></td>
                    <td class="text-end">{{ $p->contract ? $cr($p->contract) : '—' }}</td><td class="text-end">{{ $cr($p->revenue) }}</td>
                    <td class="text-end">{{ $p->margin !== null ? $cr($p->forecast_profit) : '—' }}</td>
                    <td class="text-end {{ $p->margin !== null && $p->margin < $p->expected ? 'ins-neg' : '' }}">{{ $p->margin !== null ? $p->margin . '%' : '—' }}</td>
                    <td class="text-end {{ $p->sv !== null && $p->sv < -5 ? 'ins-neg' : '' }}">{{ $p->progress }}% / {{ $p->planned ?? '—' }}%</td>
                    <td class="os-muted" style="font-size:12px">{{ implode(' · ', $p->why) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </x-ins.panel>

    <h3 class="ct-h" id="cash">Cash</h3>
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Bank & cash" :value="$cr($cash['bank'])" icon="fa-building-columns" tone="hero" />
        <x-ins.kpi label="Receivables" :value="$cr($cash['receivable'])" icon="fa-hand-holding-dollar" tone="info"><span>DSO {{ $cash['dso'] ?? '—' }} days · retention {{ $cr($cash['retention']) }}</span></x-ins.kpi>
        <x-ins.kpi label="Payables" :value="$cr($cash['payable'])" icon="fa-file-invoice-dollar" tone="warn"><span>+ {{ $cr($cash['statutory']) }} GST, TDS, PF, ESI, PT</span></x-ins.kpi>
        <x-ins.kpi label="Overdue from clients" :value="$cr($cash['overdue'])" icon="fa-clock" :tone="$cash['overdue'] ? 'neg' : 'pos'" />
    </div>
    <x-ins.panel title="Receivables ageing">
        <div class="d-flex gap-3 flex-wrap">
            @foreach($cash['buckets'] as $k => $v)<div style="min-width:130px"><div class="os-muted" style="font-size:12px">{{ $k }}</div><b>{{ $cr($v) }}</b><div class="progress mt-1" style="height:5px"><div class="progress-bar {{ str_contains($k, '90') || str_contains($k, '61') ? 'bg-danger' : (str_contains($k, '31') ? 'bg-warning' : '') }}" style="width:{{ $cash['receivable'] ? round($v / $cash['receivable'] * 100) : 0 }}%"></div></div></div>@endforeach
        </div>
    </x-ins.panel>

    <h3 class="ct-h">Procurement</h3>
    <div class="ins-grid ins-g-main" style="align-items:start">
        <div class="ins-grid ins-g-3" style="margin:0">
            <x-ins.kpi label="Open indents (PR)" :value="$proc['open_pr']" icon="fa-clipboard-list" tone="info"><span>{{ $cr($proc['open_pr_value']) }}</span></x-ins.kpi>
            <x-ins.kpi label="Open POs" :value="$proc['open_po']" icon="fa-file-contract" tone="hero"><span>{{ $cr($proc['open_po_value']) }}</span></x-ins.kpi>
            <x-ins.kpi label="Delayed POs" :value="$proc['delayed']->count()" icon="fa-truck-ramp-box" :tone="$proc['delayed']->count() ? 'neg' : 'pos'"><span>past the promised delivery date</span></x-ins.kpi>
        </div>
        <x-ins.panel title="Supplier on-time delivery" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($proc['vendors'] as $v)<tr><td>{{ $v->vendor }}</td><td class="text-end os-muted">{{ $v->receipts }} GRN</td><td class="text-end"><span class="os-pill is-{{ $v->on_time >= 90 ? 'pos' : ($v->on_time >= 70 ? 'warn' : 'neg') }}">{{ $v->on_time }}%</span></td></tr>
            @empty<tr><td><div class="ins-empty">No receipts yet.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
    </div>
    @if($proc['delayed']->isNotEmpty())
        <x-ins.panel :flush="true"><table class="ins-table"><tbody>
            @foreach($proc['delayed'] as $po)<tr><td><a href="{{ route('admin.purchase-orders.show', $po->id) }}">{{ $po->po_number }}</a></td><td>{{ $po->vendor }}</td><td>{{ $po->project ?? 'stock' }}</td><td class="ins-neg">due {{ \Carbon\Carbon::parse($po->expected_delivery_date)->format('d M') }} · {{ (int) \Carbon\Carbon::parse($po->expected_delivery_date)->diffInDays(today()) }} days late</td><td class="text-end">{{ inr($po->total_amount) }}</td></tr>@endforeach
        </tbody></table></x-ins.panel>
    @endif

    <h3 class="ct-h">People</h3>
    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Headcount" :value="$people['headcount']" icon="fa-users" tone="hero"><span>{{ $people['on_leave'] }} on leave today</span></x-ins.kpi>
        <x-ins.kpi label="Attendance this month" :value="$people['attendance'] !== null ? $people['attendance'] . '%' : '—'" icon="fa-calendar-check" :tone="$people['attendance'] >= 90 ? 'pos' : 'warn'" />
        <x-ins.kpi label="Revenue per head" :value="$cr($people['revenue_per_head'])" icon="fa-chart-line" tone="info"><span>annualised</span></x-ins.kpi>
    </div>
</x-ins.page>
@endsection

@push('styles')
<style>.ct-h { font-size: 13px; letter-spacing: .08em; text-transform: uppercase; color: var(--ins-muted); margin: 18px 0 8px; font-weight: 600; }</style>
@endpush
