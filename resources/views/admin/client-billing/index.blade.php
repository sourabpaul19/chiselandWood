@extends('layouts.admin')
@section('title', 'Client RA bills')

@section('content')
<x-ins.page title="Client RA bills" eyebrow="Billing" export="cra-table"
            subtitle="Running bills on the client: work done this period, less advance recovered and retention held. Certified bills become GST tax invoices.">
    <x-slot:actions>
        <a href="{{ route('admin.collections.index') }}" class="ins-btn"><i class="fa-solid fa-hand-holding-dollar"></i> Collections</a>
        @if(auth()->user()->hasPermission('client_billing.create') && $contracts->isNotEmpty())
            <div class="dropdown">
                <button class="ins-btn ins-btn-primary dropdown-toggle" data-bs-toggle="dropdown"><i class="fa-solid fa-plus"></i> New RA bill</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @foreach($contracts as $c)<li><a class="dropdown-item" href="{{ route('admin.client-ra-bills.create', $c) }}"><b>{{ $c->contract_no }}</b> · {{ $c->project?->name }}</a></li>@endforeach
                </ul>
            </div>
        @endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Certified work billed" :value="inr_short($stats['billed'])" icon="fa-file-invoice" tone="hero"><span>gross, before GST</span></x-ins.kpi>
        <x-ins.kpi label="With client" :value="inr_short($stats['with_client'])" icon="fa-hourglass-half" :tone="$stats['with_client'] ? 'warn' : null"><span>awaiting certification · net</span></x-ins.kpi>
        <x-ins.kpi label="Certified, not invoiced" :value="inr_short($stats['to_invoice'])" icon="fa-stamp" :tone="$stats['to_invoice'] ? 'info' : null"><span>raise the tax invoice</span></x-ins.kpi>
        <x-ins.kpi label="Retention held by clients" :value="inr_short($stats['retention'])" icon="fa-vault" tone="pos"><span>released after defects period</span></x-ins.kpi>
    </div>

    <nav class="os-tabs">
        <a href="{{ route('admin.client-ra-bills.index') }}" class="{{ !request('status') ? 'is-on' : '' }}">All <b>{{ $counts->sum() }}</b></a>
        @foreach(\App\Models\ClientRaBill::STATUSES as $k => $l)@if(($counts[$k] ?? 0) || in_array($k, ['submitted', 'certified'], true))<a href="{{ route('admin.client-ra-bills.index', ['status' => $k]) }}" class="{{ request('status') === $k ? 'is-on' : '' }}">{{ $l }} <b>{{ $counts[$k] ?? 0 }}</b></a>@endif @endforeach
    </nav>

    <x-ins.panel :flush="true">
        <div class="ins-table-wrap">
            <table class="ins-table" id="cra-table">
                <thead><tr><th>RA bill</th><th>Project · client</th><th>Period to</th><th class="text-end">Work this bill</th><th class="text-end">Advance</th><th class="text-end">Retention</th><th class="text-end">Net receivable</th><th>Invoice</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($bills as $b)
                    <tr>
                        <td><a href="{{ route('admin.client-ra-bills.show', $b) }}" class="fw-semibold">{{ $b->ra_no }}</a>@if($b->is_final) <span class="os-pill is-info">final</span>@endif</td>
                        <td>{{ $b->project?->name }}<div class="os-muted">{{ $b->client?->user?->name }}</div></td>
                        <td>{{ $b->period_to->format('d M Y') }}</td>
                        <td class="text-end">{{ inr($b->gross_amount) }}</td>
                        <td class="text-end os-muted">{{ (float) $b->advance_recovery ? '−' . inr($b->advance_recovery) : '—' }}</td>
                        <td class="text-end os-muted">{{ (float) $b->retention_amount ? '−' . inr($b->retention_amount) : '—' }}</td>
                        <td class="text-end fw-semibold">{{ inr($b->net_receivable) }}</td>
                        <td>@if($b->invoice)<a href="{{ route('admin.service-invoices.show', $b->invoice) }}">{{ $b->invoice->invoice_no }}</a>@else<span class="os-muted">—</span>@endif</td>
                        <td><span class="os-pill is-{{ \App\Models\ClientRaBill::TONES[$b->status] }}">{{ \App\Models\ClientRaBill::STATUSES[$b->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="ins-empty">No RA bills yet. Start one from an active contract.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    {{ $bills->links() }}
</x-ins.page>
@endsection
