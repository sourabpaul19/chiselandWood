@extends('layouts.admin')
@section('title', 'Collections')

@section('content')
@php
    $u = auth()->user();
    $bTone = ['Not due' => 'pos', '1-30 days' => 'info', '31-60 days' => 'warn', '61-90 days' => 'neg', '90+ days' => 'neg'];
@endphp
<x-ins.page title="Collections" eyebrow="Receivables" :printable="true" export="ar-table"
            subtitle="What clients owe, how late it is, and what is coming in. Retention is shown separately - it is not due until released.">
    <x-slot:actions><a href="{{ route('admin.client-ra-bills.index') }}" class="ins-btn"><i class="fa-solid fa-file-invoice"></i> RA bills</a></x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Receivable now" :value="inr_short($ar)" icon="fa-hand-holding-dollar" tone="hero"><span>{{ $open->count() }} open invoices</span></x-ins.kpi>
        <x-ins.kpi label="Overdue" :value="inr_short($overdue)" icon="fa-clock" :tone="$overdue ? 'neg' : 'pos'"><span>{{ $ar ? round($overdue / $ar * 100) : 0 }}% of receivables</span></x-ins.kpi>
        <x-ins.kpi label="Days sales outstanding" :value="$dso !== null ? $dso . ' days' : '—'" icon="fa-gauge" :tone="$dso !== null && $dso > 45 ? 'warn' : 'pos'"><span>receivables ÷ last 90 days billing</span></x-ins.kpi>
        <x-ins.kpi label="Retention & TDS with clients" :value="inr_short($retention + $tds_receivable)" icon="fa-vault" tone="info"><span>retention {{ inr_short($retention) }} · TDS {{ inr_short($tds_receivable) }}</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Billed vs collected" sub="Last 6 months, from the ledger">
            <div style="height:240px"><canvas id="bc-chart"></canvas></div>
        </x-ins.panel>
        <x-ins.panel title="Ageing" sub="By days past the due date">
            @foreach($buckets as $k => $v)
                <div class="d-flex justify-content-between align-items-center py-1">
                    <span class="os-pill is-{{ $bTone[$k] }}">{{ $k }}</span><b>{{ inr($v) }}</b>
                </div>
                <div class="progress mb-2" style="height:6px"><div class="progress-bar bg-{{ ['pos' => 'success', 'info' => 'info', 'warn' => 'warning', 'neg' => 'danger'][$bTone[$k]] }}" style="width:{{ $ar ? round($v / $ar * 100) : 0 }}%"></div></div>
            @endforeach
            <div class="os-muted mt-1">Due by {{ today()->addDays(30)->format('d M') }} (incl. overdue): <b>{{ inr($due_30) }}</b></div>
        </x-ins.panel>
    </div>

    <x-ins.panel title="By client" :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table">
                <thead><tr><th>Client</th>@foreach(\App\Services\FinanceControls::BUCKETS as $bk)<th class="text-end">{{ $bk }}</th>@endforeach<th class="text-end">Total</th><th class="text-end">Oldest</th><th></th></tr></thead>
                <tbody>
                @forelse($by_client as $c)
                    <tr><td class="fw-semibold">{{ $c->client }}</td>
                        @foreach($c->buckets as $bk => $v)<td class="text-end {{ $v && $bk !== 'Not due' ? ($bk === '1-30 days' ? '' : 'ins-neg') : 'os-muted' }}">{{ $v ? inr($v) : '—' }}</td>@endforeach
                        <td class="text-end fw-semibold">{{ inr($c->due) }}</td><td class="text-end">{{ $c->oldest > 0 ? $c->oldest . 'd late' : 'not due' }}</td>
                        @php
                            // numeric = project client; "p12" = dealer / architect (partner 12); "pr34" = walk-in retail customer (order 34)
                            $cid = (string) $c->client_id;
                            $stmt = is_numeric($cid) ? ['party_type' => 'client', 'party_id' => $cid]
                                : (str_starts_with($cid, 'pr') ? null : ['party_type' => 'partner', 'party_id' => substr($cid, 1)]);
                        @endphp
                        <td class="text-end">@if($stmt)<a href="{{ route('admin.ledger.index', $stmt + ['account' => \App\Models\Account::key('debtors')->id, 'from' => '2026-04-01']) }}" class="ins-btn">Statement</a>
                            @else<a href="{{ route('admin.retail.orders.show', substr($cid, 2)) }}" class="ins-btn">Order</a>@endif</td></tr>
                @empty
                    <tr><td colspan="9"><div class="ins-empty">Nothing outstanding.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>

    <x-ins.panel title="Open invoices" sub="Oldest first" :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="ar-table">
                <thead><tr><th>Invoice</th><th>Client · project</th><th>Date</th><th>Due</th><th class="text-end">Due now</th><th class="text-end">Retention</th><th>Age</th><th></th></tr></thead>
                <tbody>
                @forelse($open as $r)
                    <tr>
                        <td><a href="{{ $r->url }}" class="fw-semibold">{{ $r->invoice->invoice_no }}</a></td>
                        <td>{{ $r->client }}<div class="os-muted">{{ $r->project ?? '—' }}</div></td>
                        <td>{{ $r->date->format('d M Y') }}</td><td>{{ $r->due_date->format('d M Y') }}</td>
                        <td class="text-end fw-semibold">{{ inr($r->due) }}</td>
                        <td class="text-end os-muted">{{ $r->retention ? inr($r->retention) : '—' }}</td>
                        <td><span class="os-pill is-{{ $bTone[$r->bucket] }}">{{ $r->days > 0 ? $r->days . 'd overdue' : 'not due' }}</span></td>
                        <td class="text-end">@if($r->kind === 'service' && $u->hasPermission('client_billing.create'))<button class="ins-btn" data-bs-toggle="collapse" data-bs-target="#rc{{ $r->invoice->id }}">Receive</button>@endif</td>
                    </tr>
                    @if($r->kind === 'service' && $u->hasPermission('client_billing.create'))
                        <tr class="collapse" id="rc{{ $r->invoice->id }}"><td colspan="8"><div style="max-width:520px">@include('admin.client-billing._receipt-form', ['inv' => $r->invoice, 'banks' => $banks, 'tds' => (float) ($r->invoice->raBill?->tds_amount ?? 0)])</div></td></tr>
                    @endif
                @empty
                    <tr><td colspan="8"><div class="ins-empty">No open invoices.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Coming up to bill" sub="RA bills with the client and milestones due in 30 days" :flush="true">
            <table class="ins-table"><tbody>
            @foreach($pipeline as $b)
                <tr><td><a href="{{ route('admin.client-ra-bills.show', $b) }}" class="fw-semibold">{{ $b->ra_no }}</a><div class="os-muted">{{ $b->project?->name }}</div></td>
                    <td><span class="os-pill is-{{ \App\Models\ClientRaBill::TONES[$b->status] }}">{{ \App\Models\ClientRaBill::STATUSES[$b->status] }}</span></td><td class="text-end">{{ inr($b->net_receivable) }}</td></tr>
            @endforeach
            @foreach($milestones as $m)
                <tr><td>{{ $m->milestone }}<div class="os-muted">{{ $m->project_name }}</div></td>
                    <td><span class="os-pill is-{{ \Carbon\Carbon::parse($m->due_date)->isPast() ? 'neg' : 'muted' }}">{{ \Carbon\Carbon::parse($m->due_date)->isPast() ? 'due ' . \Carbon\Carbon::parse($m->due_date)->format('d M') . ' - not billed' : 'due ' . \Carbon\Carbon::parse($m->due_date)->format('d M') }}</span></td>
                    <td class="text-end">{{ inr($m->amount) }}</td></tr>
            @endforeach
            @if($pipeline->isEmpty() && $milestones->isEmpty())<tr><td><div class="ins-empty">Nothing in the pipeline.</div></td></tr>@endif
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Retention held by clients" sub="Release at the end of the defects liability period" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($retentionContracts as $r)
                <tr><td><b>{{ $r->contract->contract_no }}</b> · {{ $r->contract->project?->name }}<div class="os-muted">release due {{ $r->due_on?->format('d M Y') ?? 'after handover' }}</div></td>
                    <td class="text-end fw-semibold">{{ inr($r->held) }}</td>
                    <td class="text-end">@if($u->hasPermission('client_billing.approve'))
                        <form method="POST" action="{{ route('admin.client-ra-bills.release-retention', $r->contract) }}" class="d-flex gap-1 justify-content-end" onsubmit="return confirm('Release this retention? It becomes due from the client.')">@csrf
                            <input type="number" step="0.01" min="1" max="{{ $r->held }}" name="amount" value="{{ $r->held }}" class="form-control form-control-sm" style="width:110px">
                            <input type="hidden" name="release_date" value="{{ today()->toDateString() }}"><button class="ins-btn">Release</button></form>@endif</td></tr>
            @empty
                <tr><td><div class="ins-empty">No retention held.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var m = @json($months);
    Insights.chart('bc-chart', m.map(function (x) { return x.label; }), [
        { label: 'Billed', data: m.map(function (x) { return x.billed; }), color: Insights.colors.brand },
        { label: 'Collected', data: m.map(function (x) { return x.collected; }), color: Insights.colors.teal }
    ]);
})();
</script>
@endpush
