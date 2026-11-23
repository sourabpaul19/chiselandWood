@extends('layouts.admin')
@section('title', $tender->tender_no . ' · ' . $tender->title)

@section('content')
@php
    $u = auth()->user();
    $days = $tender->daysLeft();
    $decTone = ['pending' => 'warn', 'go' => 'pos', 'no_go' => 'neg'];
@endphp
<x-ins.page :title="$tender->title" eyebrow="Tenders" :printable="true"
            :subtitle="$tender->tender_no . ($tender->reference_no ? ' · ref ' . $tender->reference_no : '') . ' · ' . $tender->clientLabel()">
    <x-slot:actions>
        <a href="{{ route('admin.tenders.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Tenders</a>
        @if($u->hasPermission('tenders.edit'))<a href="{{ route('admin.tenders.edit', $tender) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
        @if($tender->decision === 'go' && $tender->status === 'open' && $u->hasPermission('estimates.create'))
            <a href="{{ route('admin.estimates.create', ['tender' => $tender->id]) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-calculator"></i> Start estimate</a>
        @endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Tender value" :value="$tender->tender_value ? inr_short($tender->tender_value) : '—'" icon="fa-indian-rupee-sign" tone="hero">
            <span>{{ $tender->expected_margin_pct !== null ? 'target margin ' . (float) $tender->expected_margin_pct . '%' : 'margin not set' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Submission" :value="$tender->submission_deadline ? $tender->submission_deadline->format('d M') : '—'" icon="fa-hourglass-half"
                   :tone="$tender->status === 'open' && $days !== null ? ($days < 0 ? 'neg' : ($days <= 3 ? 'warn' : 'info')) : null">
            <span>{{ $tender->submission_deadline ? $tender->submission_deadline->format('h:i A') . ($tender->status === 'open' ? ' · ' . ($days < 0 ? 'passed' : ($days === 0 ? 'today' : $days . ' days left')) : '') : 'no deadline' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="EMD" :value="$tender->emd_amount ? inr_short($tender->emd_amount) : '—'" icon="fa-vault">
            <span>{{ $tender->emd_mode ? $tender->emd_mode . ' · ' : '' }}{{ str_replace('_', ' ', $tender->emd_status) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Win probability" :value="$tender->probability !== null ? $tender->probability . '%' : '—'" icon="fa-bullseye"
                   :tone="$tender->risk_level === 'high' ? 'neg' : null"><span>{{ $tender->risk_level ? ucfirst($tender->risk_level) . ' risk' : 'risk not rated' }}</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:16px;min-width:0">
            {{-- GO / NO-GO --}}
            <div class="os-approval {{ $tender->decision === 'go' ? 'is-approved' : ($tender->decision === 'no_go' ? 'is-rejected' : 'is-pending') }}">
                <div class="os-approval-head">
                    <div>
                        <div class="os-approval-kicker"><i class="fa-solid fa-scale-balanced"></i> GO / NO-GO</div>
                        <div class="os-approval-state">
                            @if($tender->decision === 'pending') Decision pending - estimation is blocked until GO
                            @else <span class="os-pill is-{{ $decTone[$tender->decision] }}">{{ $tender->decision === 'go' ? 'GO' : 'NO-GO' }}</span>
                                <span class="os-muted">by {{ $tender->decider?->name ?? '—' }} · {{ $tender->decided_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                            @endif
                        </div>
                        @if($tender->decision_reason)<div class="os-step-comment mt-1">“{{ $tender->decision_reason }}”</div>@endif
                    </div>
                    <span class="os-pill is-{{ ['open' => 'info', 'submitted' => 'brand', 'won' => 'pos', 'lost' => 'neg', 'dropped' => 'muted'][$tender->status] }}">{{ ucfirst($tender->status) }}</span>
                </div>
                @if($u->hasPermission('tenders.approve') && in_array($tender->status, ['open'], true))
                    <form method="POST" action="{{ route('admin.tenders.decide', $tender) }}" class="os-decide">
                        @csrf
                        <textarea name="decision_reason" rows="2" class="form-control" required minlength="10" placeholder="Why? e.g. Strong fit, margin above 18%, client pays on time - or: LD clause too harsh, 6-week timeline not achievable">{{ old('decision_reason') }}</textarea>
                        <div class="d-flex gap-2 justify-content-end">
                            <button name="decision" value="no_go" class="ins-btn os-btn-danger"><i class="fa-solid fa-ban"></i> NO-GO</button>
                            <button name="decision" value="go" class="ins-btn ins-btn-primary"><i class="fa-solid fa-check"></i> GO</button>
                        </div>
                    </form>
                @elseif($tender->decision === 'pending')
                    <p class="os-muted mt-2 mb-0">Waiting for someone with tender approval rights (Director) to decide.</p>
                @endif
            </div>

            <x-ins.panel title="Terms & risk">
                <dl class="os-kv">
                    <dt>Client</dt><dd>{{ $tender->clientLabel() }}@if($tender->client) · <a href="{{ route('admin.clients.show', $tender->client->user_id) }}">open client</a>@endif</dd>
                    <dt>Location</dt><dd>{{ $tender->location ?: '—' }}</dd>
                    <dt>Pre-bid</dt><dd>{{ $tender->pre_bid_date?->format('d M Y') ?? '—' }}</dd>
                    <dt>Security</dt><dd>{{ $tender->security_deposit_pct !== null ? (float) $tender->security_deposit_pct . '%' : '—' }}</dd>
                    <dt>Validity</dt><dd>{{ $tender->validity_days ? $tender->validity_days . ' days' : '—' }}</dd>
                    <dt>Payment terms</dt><dd>{{ $tender->payment_terms ?: '—' }}</dd>
                    <dt>Competition</dt><dd>{{ $tender->competition ?: '—' }}</dd>
                    <dt>Owner</dt><dd>{{ $tender->owner?->name ?? '—' }}</dd>
                    @if($tender->lead)<dt>Lead</dt><dd><a href="{{ route('leads.show', $tender->lead) }}">{{ $tender->lead->lead_id }} · {{ $tender->lead->name }}</a> <span class="os-muted">{{ $tender->lead->leadStatus?->name }}</span></dd>@endif
                </dl>
                @if($tender->risk_notes)<div class="ins-note mt-3"><b>Risks:</b> <span style="white-space:pre-line">{{ $tender->risk_notes }}</span></div>@endif
            </x-ins.panel>

            <x-ins.panel title="Documents" sub="BOQ, drawings, specifications, corrigenda and our submission" id="documents" :flush="true">
                <div class="ins-table-wrap">
                    <table class="ins-table">
                        <tbody>
                        @forelse($tender->documents as $d)
                            <tr>
                                <td><span class="os-pill is-muted">{{ \App\Models\Tender::DOC_TYPES[$d->type] ?? $d->type }}</span></td>
                                <td><a href="{{ route('admin.tenders.documents.download', $d) }}" class="fw-semibold">{{ $d->title }}</a><div class="os-muted">{{ $d->original_name }} · {{ number_format($d->size / 1024, 0) }} KB</div></td>
                                <td class="os-muted">{{ $d->uploader?->name }} · {{ $d->created_at->format('d M Y') }}</td>
                                <td class="text-end">@if($u->hasPermission('tenders.edit'))
                                    <form method="POST" action="{{ route('admin.tenders.documents.delete', $d) }}" class="d-inline" onsubmit="return confirm('Delete {{ $d->original_name }}?')">@csrf @method('DELETE')<button class="os-icon-btn"><i class="fa-regular fa-trash-can"></i></button></form>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><div class="ins-empty">No documents uploaded.</div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($u->hasPermission('tenders.edit'))
                    <form method="POST" action="{{ route('admin.tenders.documents.upload', $tender) }}" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap p-3 align-items-end no-print">
                        @csrf
                        <div><label class="form-label small mb-1">Type</label><select name="type" class="form-select form-select-sm">@foreach(\App\Models\Tender::DOC_TYPES as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
                        <div class="flex-grow-1"><label class="form-label small mb-1">Title (optional)</label><input name="title" class="form-control form-control-sm"></div>
                        <div><label class="form-label small mb-1">Files</label><input type="file" name="files[]" multiple required class="form-control form-control-sm"></div>
                        <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-upload"></i> Upload</button>
                    </form>
                @endif
            </x-ins.panel>
        </div>

        <div style="display:grid;gap:16px;min-width:0">
            <x-ins.panel title="Estimates">
                @forelse($tender->estimates as $e)
                    <a href="{{ route('admin.estimates.show', $e) }}" class="d-flex justify-content-between py-2 text-decoration-none" style="border-bottom:1px solid var(--ins-line);color:var(--ins-ink)">
                        <span><b>{{ $e->estimate_no }}</b> <span class="os-muted">V{{ $e->currentVersion?->version_no }}</span></span>
                        <span>{{ inr($e->currentVersion?->selling_value ?? 0) }}</span>
                    </a>
                @empty
                    <p class="os-muted mb-0">{{ $tender->decision === 'go' ? 'No estimate yet - start one from the button above.' : 'Estimation opens after a GO decision.' }}</p>
                @endforelse
            </x-ins.panel>

            @if($tender->decision === 'go' && $u->hasPermission('tenders.edit'))
                <x-ins.panel title="Result">
                    <form method="POST" action="{{ route('admin.tenders.result', $tender) }}" class="d-grid gap-2">
                        @csrf
                        <select name="status" class="form-select">@foreach(['submitted' => 'Bid submitted', 'won' => 'Won', 'lost' => 'Lost'] as $k => $t)<option value="{{ $k }}" @selected($tender->status === $k)>{{ $t }}</option>@endforeach</select>
                        <input type="number" min="0" step="1" name="quoted_value" class="form-control" placeholder="Our quoted value (₹)" value="{{ $tender->quoted_value ? (float) $tender->quoted_value : '' }}">
                        <select name="emd_status" class="form-select">@foreach(['pending' => 'EMD to be paid', 'paid' => 'EMD paid', 'refunded' => 'EMD refunded', 'forfeited' => 'EMD forfeited', 'not_required' => 'No EMD'] as $k => $t)<option value="{{ $k }}" @selected($tender->emd_status === $k)>{{ $t }}</option>@endforeach</select>
                        <input name="result_notes" class="form-control" maxlength="500" placeholder="Notes - e.g. L1 was 6% lower" value="{{ $tender->result_notes }}">
                        <button class="ins-btn ins-btn-primary">Save result</button>
                    </form>
                </x-ins.panel>
            @endif

            @if($u->hasPermission('tenders.delete'))
                <form method="POST" action="{{ route('admin.tenders.destroy', $tender) }}" onsubmit="return confirm('Move {{ $tender->tender_no }} to trash?')" class="no-print">
                    @csrf @method('DELETE')<button class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i> Move to trash</button>
                </form>
            @endif
        </div>
    </div>
</x-ins.page>
@endsection
