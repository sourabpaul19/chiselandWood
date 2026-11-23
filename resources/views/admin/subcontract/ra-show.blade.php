@extends('layouts.admin')
@section('title', $b->ra_no)

@section('content')
@php
    $wo = $b->workOrder;
    $u = auth()->user();
    $tone = ['draft' => 'muted', 'submitted' => 'warn', 'site_verified' => 'warn', 'certified' => 'warn', 'pm_approved' => 'info', 'accounts_verified' => 'info', 'partially_paid' => 'info', 'paid' => 'pos', 'rejected' => 'neg'];
    $stages = [
        ['submitted', 'Claimed', $b->creator, $b->created_at],
        ['site_verified', 'Site verified', $b->verifier, $b->verified_at],
        ['certified', 'Engineer certified', $b->certifier, $b->certified_at],
        ['pm_approved', 'PM approved', $b->approver, $b->approved_at],
        ['accounts_verified', 'Accounts verified', $b->accountant, $b->accounts_at],
        ['paid', 'Paid', null, $b->payments->first()?->payment_date],
    ];
    $order = array_column($stages, 0);
    $reached = $b->status === 'partially_paid' ? 4 : array_search($b->status, $order, true);
    $canAct = $next && $u->hasPermission($next[2]);
    $certifying = $b->status === 'site_verified' && $canAct;
@endphp
<x-ins.page :title="$b->ra_no" :eyebrow="$wo->wo_no . ' · ' . $wo->vendor?->displayName()" :printable="true"
            :subtitle="($wo->project?->name ?? '') . ' · period ' . ($b->period_from ? $b->period_from->format('d M') . ' - ' : 'to ') . $b->period_to?->format('d M Y')">
    <x-slot:actions>
        <span class="os-pill is-{{ $tone[$b->status] }}">{{ \App\Models\RaBill::STATUSES[$b->status] }}</span>
        <a href="{{ route('admin.work-orders.show', $wo) }}" class="ins-btn">Work order</a>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($b->status === 'rejected')<div class="alert alert-danger"><b>Rejected:</b> {{ $b->rejection_reason }}</div>@endif

    <x-ins.panel title="Path to payment">
        <div class="ra-steps">
            @foreach($stages as $i => [$key, $label, $who, $at])
                @php $done = $b->status !== 'rejected' && $reached !== false && $i <= $reached; $cur = $b->status !== 'rejected' && $reached !== false && $i === $reached + 1; @endphp
                <div class="ra-step {{ $done ? 'is-done' : ($cur ? 'is-cur' : '') }}">
                    <span class="ra-dot">@if($done)<i class="fa-solid fa-check"></i>@else{{ $i + 1 }}@endif</span>
                    <div><b>{{ $label }}</b>
                        <div class="os-muted">@if($done && $at){{ $who?->name ? $who->name . ' · ' : '' }}{{ \Carbon\Carbon::parse($at)->timezone('Asia/Kolkata')->format('d M, h:i A') }}@elseif($cur)waiting @endif</div></div>
                </div>
            @endforeach
        </div>
    </x-ins.panel>

    <form method="POST" action="{{ route('admin.ra-bills.advance', $b) }}" id="adv-form">@csrf
    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Measurement" :sub="$certifying ? 'Reduce any quantity that is not accepted at site' : null" :flush="true">
            <table class="ins-table">
                <thead><tr><th>Item</th><th class="text-end">Previous</th><th class="text-end">Claimed</th><th class="text-end">Certified</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                @foreach($b->items as $it)
                    <tr class="{{ (float) $it->certified_qty < (float) $it->claimed_qty ? 'table-warning' : '' }}">
                        <td>{{ $it->woItem?->description }}</td>
                        <td class="text-end os-muted">{{ (float) $it->previous_qty }}</td>
                        <td class="text-end">{{ (float) $it->claimed_qty }} {{ $it->woItem?->uom }}</td>
                        <td class="text-end" style="width:140px">@if($certifying)<input type="number" step="0.001" min="0" max="{{ (float) $it->claimed_qty }}" name="cert[{{ $it->id }}]" value="{{ (float) $it->certified_qty }}" class="form-control form-control-sm text-end">@else<b>{{ (float) $it->certified_qty }}</b>@endif</td>
                        <td class="text-end">{{ inr($it->rate) }}</td>
                        <td class="text-end">{{ inr($it->amount) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-ins.panel>
        <x-ins.panel title="Bill">
            <table class="table table-sm mb-0">
                <tr><td>Gross (certified work)</td><td class="text-end fw-semibold">{{ inr($b->gross_amount) }}</td></tr>
                <tr><td>+ GST {{ (float) $wo->gst_rate }}%</td><td class="text-end">{{ inr($b->gst_amount) }}</td></tr>
                <tr><td>− Advance recovery</td><td class="text-end ins-neg">{{ inr($b->advance_recovery) }}</td></tr>
                <tr><td>− Retention {{ (float) $wo->retention_pct }}%</td><td class="text-end ins-neg">{{ inr($b->retention_amount) }}</td></tr>
                <tr><td>− TDS {{ (float) $wo->tds_rate }}%</td><td class="text-end ins-neg">{{ inr($b->tds_amount) }}</td></tr>
                @if((float) $b->other_deductions)<tr><td>− Other: {{ $b->deduction_note }}</td><td class="text-end ins-neg">{{ inr($b->other_deductions) }}</td></tr>@endif
                <tr class="fw-bold"><td>Net payable</td><td class="text-end">{{ inr($b->net_payable) }}</td></tr>
                @if((float) $b->paid_amount)<tr><td>Paid</td><td class="text-end ins-pos">{{ inr($b->paid_amount) }}</td></tr><tr class="fw-bold"><td>Balance</td><td class="text-end">{{ inr($b->balance()) }}</td></tr>@endif
            </table>

            @if($canAct)
                <hr>
                @if($b->status === 'pm_approved')
                    <label class="form-label">Other deductions (optional)</label>
                    <div class="d-flex gap-2 mb-2"><input type="number" step="0.01" min="0" name="other_deductions" class="form-control" placeholder="₹" style="max-width:120px"><input name="deduction_note" class="form-control" placeholder="e.g. material issued, damage"></div>
                @endif
                <button class="ins-btn ins-btn-primary w-100"><i class="fa-solid fa-check"></i> {{ $next[1] }}</button>
                <button type="button" class="ins-btn os-btn-danger w-100 mt-2" data-bs-toggle="collapse" data-bs-target="#rej">Reject</button>
            @elseif($next)
                <div class="os-muted mt-2">Waiting for: {{ $next[1] }}</div>
            @endif
        </x-ins.panel>
    </div>
    </form>

    @if($canAct)
        <div class="collapse" id="rej"><x-ins.panel title="Reject this bill">
            <form method="POST" action="{{ route('admin.ra-bills.reject', $b) }}" class="d-flex gap-2">@csrf
                <input name="rejection_reason" class="form-control" required maxlength="500" placeholder="Reason the contractor will see"><button class="ins-btn os-btn-danger">Reject</button></form>
        </x-ins.panel></div>
    @endif

    @if($b->payments->isNotEmpty() || ($b->isPayable() && $u->hasPermission('payables.create')))
        <div class="ins-grid ins-g-main" style="align-items:start">
            <x-ins.panel title="Payments" :flush="true">
                <table class="ins-table"><thead><tr><th>Date</th><th>Mode</th><th>Reference</th><th class="text-end">Amount</th><th>By</th></tr></thead><tbody>
                @forelse($b->payments as $p)
                    <tr><td>{{ $p->payment_date->format('d M Y') }}</td><td>{{ $p->mode }}</td><td>{{ $p->reference }}</td><td class="text-end">{{ inr($p->amount) }}</td><td class="os-muted">{{ $p->creator?->name }}</td></tr>
                @empty
                    <tr><td colspan="5"><div class="ins-empty">No payments yet.</div></td></tr>
                @endforelse
                </tbody></table>
            </x-ins.panel>
            @if($b->isPayable() && $u->hasPermission('payables.create'))
                <x-ins.panel title="Record payment">
                    <form method="POST" action="{{ route('admin.ra-bills.pay', $b) }}" class="d-grid gap-2">@csrf
                        <input type="date" name="payment_date" class="form-control" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}">
                        <input type="number" step="0.01" min="1" max="{{ $b->balance() }}" name="amount" class="form-control" value="{{ $b->balance() }}">
                        <select name="mode" class="form-select">@foreach(['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Cash'] as $m)<option>{{ $m }}</option>@endforeach</select>
                        <input name="reference" class="form-control" placeholder="UTR / cheque no.">
                        <button class="ins-btn ins-btn-primary">Record payment</button>
                    </form>
                </x-ins.panel>
            @endif
        </div>
    @endif
</x-ins.page>
@endsection

@push('styles')
<style>
.ra-steps { display: grid; grid-template-columns: repeat(6, 1fr); gap: 8px; }
.ra-step { display: flex; gap: 8px; align-items: flex-start; font-size: 12.5px; opacity: .55; }
.ra-step.is-done, .ra-step.is-cur { opacity: 1; }
.ra-dot { flex: none; width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; font-size: 12px; background: var(--ins-canvas); border: 1px solid var(--ins-line-2); }
.ra-step.is-done .ra-dot { background: var(--ins-pos); border-color: var(--ins-pos); color: #fff; }
.ra-step.is-cur .ra-dot { border: 2px solid var(--ins-warn); color: var(--ins-warn); font-weight: 700; }
@media (max-width: 900px) { .ra-steps { grid-template-columns: repeat(2, 1fr); } }
</style>
@endpush
