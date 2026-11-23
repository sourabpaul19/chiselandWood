@extends('layouts.admin')
@section('title', $q->quotation_no)

@section('content')
@php
    $u = auth()->user();
    $tone = ['draft' => 'muted', 'sent' => 'info', 'accepted' => 'pos', 'rejected' => 'neg', 'expired' => 'warn'];
    $cost = (float) $q->version->total_cost;
    $margin = (float) $q->subtotal > 0 ? round(((float) $q->subtotal - $cost) / (float) $q->subtotal * 100, 1) : null;
@endphp
<x-ins.page :title="$q->quotation_no" eyebrow="Quotations" :printable="false"
            :subtitle="$q->subject . ' · ' . $q->to_name . ($q->to_company ? ', ' . $q->to_company : '')">
    <x-slot:actions>
        <a href="{{ route('admin.quotations.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Quotations</a>
        <a href="{{ route('admin.estimates.show', [$q->estimate_id, 'v' => $q->version->version_no]) }}" class="ins-btn"><i class="fa-solid fa-calculator"></i> Estimate</a>
        @if($q->status === 'draft' && $u->hasPermission('quotations.edit'))<a href="{{ route('admin.quotations.edit', $q) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
        <a href="{{ route('admin.quotations.pdf', $q) }}" class="ins-btn {{ $q->status === 'accepted' ? '' : 'ins-btn-primary' }}"><i class="fa-solid fa-file-pdf"></i> Download PDF</a>
        @if($q->status === 'accepted')
            @php $contract = \App\Models\Contract::where('quotation_id', $q->id)->first(); @endphp
            @if($contract)
                <a href="{{ route('admin.contracts.show', $contract) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-file-signature"></i> Contract {{ $contract->contract_no }}</a>
            @elseif($u->hasPermission('contracts.create'))
                <a href="{{ route('admin.contracts.create', ['quotation' => $q->id]) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-file-signature"></i> Create contract & project</a>
            @endif
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Grand total" :value="inr_short($q->grand_total)" icon="fa-indian-rupee-sign" tone="hero"><span>incl. GST {{ (float) $q->gst_rate }}%</span></x-ins.kpi>
        <x-ins.kpi label="Before tax" :value="inr_short($q->subtotal)" icon="fa-receipt" tone="info"><span>{{ (float) $q->discount_amount ? 'after ' . inr($q->discount_amount) . ' discount' : 'no discount' }}</span></x-ins.kpi>
        <x-ins.kpi label="Margin" :value="$margin === null ? '–' : $margin . '%'" icon="fa-percent" :tone="$margin === null ? null : ($margin < 10 ? 'neg' : ($margin < 18 ? 'warn' : 'pos'))"><span>internal - not on the document</span></x-ins.kpi>
        <x-ins.kpi label="Valid until" :value="$q->valid_until->format('d M')" icon="fa-calendar" :tone="$q->isExpired() ? 'neg' : null">
            <span>{{ $q->isExpired() ? 'expired' : $q->valid_until->diffForHumans() }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div class="qd-paper">@include('admin.quotations._document', ['q' => $q, 'groups' => $groups])</div>

        <div style="display:grid;gap:16px">
            <x-ins.panel title="Status">
                <div class="mb-2"><span class="os-pill is-{{ $q->isExpired() ? 'warn' : ($tone[$q->status] ?? 'muted') }}">{{ $q->isExpired() ? 'Expired' : ucfirst($q->status) }}</span></div>
                <dl class="os-kv">
                    <dt>Drafted</dt><dd>{{ $q->created_at->timezone('Asia/Kolkata')->format('d M Y') }} · {{ $q->creator?->name }}</dd>
                    @if($q->sent_at)<dt>Sent</dt><dd>{{ $q->sent_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</dd>@endif
                    @if($q->responded_at)<dt>Response</dt><dd>{{ $q->responded_at->timezone('Asia/Kolkata')->format('d M Y') }}</dd>@endif
                    @if($q->response_note)<dt>Note</dt><dd>{{ $q->response_note }}</dd>@endif
                    @if($q->estimate->lead)<dt>Lead</dt><dd><a href="{{ route('leads.show', $q->estimate->lead) }}">{{ $q->estimate->lead->lead_id }} · {{ $q->estimate->lead->name }}</a></dd>@endif
                </dl>
                @if($u->hasPermission('quotations.edit'))
                    @if($q->status === 'draft')
                        <form method="POST" action="{{ route('admin.quotations.status', $q) }}" class="mt-3">@csrf
                            <input type="hidden" name="status" value="sent">
                            <button class="ins-btn ins-btn-primary w-100"><i class="fa-solid fa-paper-plane"></i> Mark as sent to client</button>
                        </form>
                    @elseif($q->status === 'sent')
                        <form method="POST" action="{{ route('admin.quotations.status', $q) }}" class="mt-3 d-grid gap-2">@csrf
                            <input name="response_note" class="form-control" maxlength="500" placeholder="Client's response / reason">
                            <div class="d-flex gap-2">
                                <button name="status" value="rejected" class="ins-btn os-btn-danger flex-fill"><i class="fa-solid fa-xmark"></i> Rejected</button>
                                <button name="status" value="accepted" class="ins-btn ins-btn-primary flex-fill"><i class="fa-solid fa-check"></i> Accepted</button>
                            </div>
                        </form>
                    @endif
                @endif
            </x-ins.panel>
            @if($q->status === 'draft' && $u->hasPermission('quotations.delete'))
                <form method="POST" action="{{ route('admin.quotations.destroy', $q) }}" onsubmit="return confirm('Delete draft {{ $q->quotation_no }}?')">@csrf @method('DELETE')
                    <button class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i> Delete draft</button></form>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection

@push('styles')
<style>
@include('admin.quotations._document-css')
.qd-paper { background: #fff; border: 1px solid var(--ins-line); border-radius: var(--ins-radius); box-shadow: var(--ins-shadow); padding: 36px 40px; min-width: 0; overflow-x: auto; }
@media (max-width: 767px) { .qd-paper { padding: 18px 16px; } }
</style>
@endpush
