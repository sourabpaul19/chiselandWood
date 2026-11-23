@extends('layouts.admin')
@section('title', $b->ra_no)

@section('content')
@php
    $u = auth()->user();
    $inv = $b->invoice;
    $steps = [['draft', 'Prepared', $b->creator, $b->created_at], ['submitted', 'Sent to client', $b->submitter, $b->submitted_at],
        ['certified', $b->status === 'disputed' ? 'Disputed' : 'Certified', $b->certifier, $b->certified_at], ['invoiced', 'Tax invoice', null, $inv?->invoice_date],
        ['paid', 'Paid', null, $inv?->payments->max('payment_date')]];
    $order = ['draft' => 0, 'submitted' => 1, 'disputed' => 2, 'certified' => 2, 'invoiced' => 3, 'partially_paid' => 3, 'paid' => 4, 'cancelled' => -1];
    $at = $order[$b->status];
@endphp
<x-ins.page :title="$b->ra_no" :eyebrow="$b->project?->name . ' · ' . $b->client?->user?->name" :printable="true"
            :subtitle="'Period ' . ($b->period_from ? $b->period_from->format('d M') . ' - ' : 'to ') . $b->period_to->format('d M Y') . ($b->is_final ? ' · final bill' : '') . ' · contract ' . $b->contract?->contract_no">
    <x-slot:actions>
        <span class="os-pill is-{{ \App\Models\ClientRaBill::TONES[$b->status] }}">{{ \App\Models\ClientRaBill::STATUSES[$b->status] }}</span>
        @if($b->isEditable() && $u->hasPermission('client_billing.edit'))<a href="{{ route('admin.client-ra-bills.edit', $b) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
        @if($b->status === 'draft' && $u->hasPermission('client_billing.edit'))
            <form method="POST" action="{{ route('admin.client-ra-bills.submit', $b) }}" class="m-0">@csrf<button class="ins-btn ins-btn-primary"><i class="fa-solid fa-paper-plane"></i> Send to client</button></form>
        @endif
        @if(in_array($b->status, ['draft', 'submitted', 'disputed', 'certified'], true) && $u->hasPermission('client_billing.approve'))
            <form method="POST" action="{{ route('admin.client-ra-bills.cancel', $b) }}" class="m-0" onsubmit="return confirm('Cancel {{ $b->ra_no }}?')">@csrf<button class="ins-btn">Cancel bill</button></form>
        @endif
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($b->status === 'disputed')<div class="alert alert-warning"><b>Client disputed this bill:</b> “{{ $b->client_comment }}” - edit the measurement and send it again.</div>@endif

    @if($b->status !== 'cancelled')
    <x-ins.panel title="Progress">
        <div class="cra-steps">
            @foreach($steps as $i => [$k, $label, $who, $when])
                <div class="cra-step {{ $i <= $at ? ($b->status === 'disputed' && $i === 2 ? 'is-bad' : 'is-done') : ($i === $at + 1 ? 'is-cur' : '') }}">
                    <span class="cra-dot">@if($i <= $at)<i class="fa-solid {{ $b->status === 'disputed' && $i === 2 ? 'fa-xmark' : 'fa-check' }}"></i>@else{{ $i + 1 }}@endif</span>
                    <div><b>{{ $label }}</b><div class="os-muted">@if($i <= $at && $when){{ $who?->name ? $who->name . ' · ' : '' }}{{ \Carbon\Carbon::parse($when)->timezone('Asia/Kolkata')->format('d M') }}@if($i === 2 && $b->certified_via) · {{ $b->certified_via === 'portal' ? 'on portal' : 'recorded by office' }}@endif @elseif($i === $at + 1)waiting @endif</div></div>
                </div>
            @endforeach
        </div>
        @if($b->client_comment && $b->status !== 'disputed')<div class="os-step-comment mt-2">Client: “{{ $b->client_comment }}”</div>@endif
    </x-ins.panel>
    @endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Measurement" :flush="true">
            <table class="ins-table">
                <thead><tr><th>Line</th><th class="text-end">Value</th><th class="text-end">Previous</th><th class="text-end">Cumulative</th><th class="text-end">This bill</th></tr></thead>
                <tbody>
                @foreach($b->items as $it)
                    <tr class="{{ abs($it->amount) < 0.01 ? 'os-muted' : '' }}"><td>{{ $it->description }}</td><td class="text-end">{{ inr($it->contract_amount) }}</td>
                        <td class="text-end">{{ (float) $it->previous_pct }}%</td><td class="text-end fw-semibold">{{ (float) $it->cumulative_pct }}%</td>
                        <td class="text-end">{{ abs($it->amount) >= 0.01 ? inr($it->amount) : '—' }}</td></tr>
                @endforeach
                </tbody>
                <tfoot><tr><th colspan="4" class="text-end">Work done this bill · cumulative {{ inr($b->cumulativeGross()) }}</th><th class="text-end">{{ inr($b->gross_amount) }}</th></tr></tfoot>
            </table>
        </x-ins.panel>
        <div style="display:grid;gap:12px">
            <x-ins.panel title="Bill">
                <table class="table table-sm mb-0">
                    <tr><td>Work done</td><td class="text-end fw-semibold">{{ inr($b->gross_amount) }}</td></tr>
                    <tr><td>+ GST {{ (float) $b->gst_rate }}%</td><td class="text-end">{{ inr($b->gst_amount) }}</td></tr>
                    <tr><td>− Advance recovered</td><td class="text-end ins-neg">{{ inr($b->advance_recovery) }}</td></tr>
                    <tr><td>− Retention {{ (float) $b->contract?->retention_pct }}%</td><td class="text-end ins-neg">{{ inr($b->retention_amount) }}</td></tr>
                    <tr class="fw-bold"><td>Net receivable</td><td class="text-end">{{ inr($b->net_receivable) }}</td></tr>
                    @if((float) $b->tds_amount)<tr><td class="os-muted">Expected TDS by client ({{ (float) $b->tds_rate }}%)</td><td class="text-end os-muted">{{ inr($b->tds_amount) }}</td></tr>@endif
                </table>
            </x-ins.panel>

            @if($b->status === 'submitted' && $u->hasPermission('client_billing.approve'))
                <x-ins.panel title="Client certified outside the portal?" sub="Record a signed copy or email - the note is kept">
                    <form method="POST" action="{{ route('admin.client-ra-bills.certify', $b) }}" class="d-grid gap-2">@csrf
                        <input name="note" class="form-control" required maxlength="500" placeholder="e.g. Signed measurement sheet received 14 Nov">
                        <button class="ins-btn">Mark certified</button></form>
                </x-ins.panel>
            @endif
            @if($b->status === 'certified' && $u->hasPermission('client_billing.approve'))
                <x-ins.panel title="Raise the tax invoice" sub="GST on the full work value; advance adjusted and retention held are shown on the invoice">
                    <form method="POST" action="{{ route('admin.client-ra-bills.invoice', $b) }}" class="d-grid gap-2">@csrf
                        <input type="date" name="invoice_date" class="form-control" value="{{ today()->toDateString() }}" min="{{ $b->period_to->toDateString() }}" max="{{ today()->toDateString() }}">
                        <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-file-invoice"></i> Raise invoice</button></form>
                </x-ins.panel>
            @endif
        </div>
    </div>

    @if($inv)
        <div class="ins-grid ins-g-main" style="align-items:start">
            <x-ins.panel :title="'Tax invoice ' . $inv->invoice_no" :sub="'Dated ' . \Carbon\Carbon::parse($inv->invoice_date)->format('d M Y') . ($inv->due_date ? ' · due ' . $inv->due_date->format('d M Y') : '') . ($inv->irn ? ' · IRN recorded' : '')" :flush="true">
                <x-slot:head><a href="{{ route('admin.service-invoices.show', $inv) }}" class="ins-btn">Open invoice</a></x-slot:head>
                <table class="ins-table">
                    <thead><tr><th>Receipt</th><th>Date</th><th>Mode</th><th>Into</th><th class="text-end">Received</th><th class="text-end">TDS</th></tr></thead>
                    <tbody>
                    @forelse($inv->payments as $p)
                        <tr><td>{{ $p->receipt_no }}</td><td>{{ \Carbon\Carbon::parse($p->payment_date)->format('d M Y') }}</td><td>{{ $p->payment_method }} {{ $p->reference }}</td>
                            <td class="os-muted">{{ $p->bank?->name }}</td><td class="text-end">{{ inr($p->amount) }}</td><td class="text-end">{{ (float) $p->tds_amount ? inr($p->tds_amount) : '—' }}</td></tr>
                    @empty
                        <tr><td colspan="6"><div class="ins-empty">Nothing received yet.</div></td></tr>
                    @endforelse
                    </tbody>
                    <tfoot><tr><th colspan="4" class="text-end">Balance due now (retention {{ inr($inv->retention_held) }} not yet due)</th><th colspan="2" class="text-end">{{ inr($inv->balanceDue()) }}</th></tr></tfoot>
                </table>
            </x-ins.panel>
            @if($inv->balanceDue() > 0 && $u->hasPermission('client_billing.create'))
                <x-ins.panel title="Record receipt">
                    @include('admin.client-billing._receipt-form', ['inv' => $inv, 'banks' => $banks, 'tds' => (float) $b->tds_amount])
                </x-ins.panel>
            @endif
        </div>
    @endif

    <x-ins.panel title="Bills on this contract" :flush="true">
        <table class="ins-table"><thead><tr><th>RA bill</th><th>Period to</th><th class="text-end">This bill</th><th class="text-end">Cumulative</th><th class="text-end">% of contract</th><th>Status</th></tr></thead><tbody>
        @php $cum = 0; @endphp
        @foreach($history as $h)
            @php $cum += (float) $h->gross_amount; @endphp
            <tr class="{{ $h->id === $b->id ? 'table-active' : '' }}"><td><a href="{{ route('admin.client-ra-bills.show', $h) }}">{{ $h->ra_no }}</a></td><td>{{ $h->period_to->format('d M Y') }}</td>
                <td class="text-end">{{ inr($h->gross_amount) }}</td><td class="text-end">{{ inr($cum) }}</td>
                <td class="text-end">{{ (float) $b->contract?->contract_value ? round($cum / $b->contract->revisedValue() * 100) : 0 }}%</td>
                <td><span class="os-pill is-{{ \App\Models\ClientRaBill::TONES[$h->status] }}">{{ \App\Models\ClientRaBill::STATUSES[$h->status] }}</span></td></tr>
        @endforeach
        </tbody></table>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('styles')
<style>
.cra-steps { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; }
.cra-step { display: flex; gap: 8px; align-items: flex-start; font-size: 12.5px; opacity: .55; }
.cra-step.is-done, .cra-step.is-cur, .cra-step.is-bad { opacity: 1; }
.cra-dot { flex: none; width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; font-size: 12px; background: var(--ins-canvas); border: 1px solid var(--ins-line-2); }
.cra-step.is-done .cra-dot { background: var(--ins-pos); border-color: var(--ins-pos); color: #fff; }
.cra-step.is-bad .cra-dot { background: var(--ins-neg); border-color: var(--ins-neg); color: #fff; }
.cra-step.is-cur .cra-dot { border: 2px solid var(--ins-warn); color: var(--ins-warn); font-weight: 700; }
@media (max-width: 900px) { .cra-steps { grid-template-columns: repeat(2, 1fr); } }
</style>
@endpush
