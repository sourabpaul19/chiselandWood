@extends('layouts.admin')
@section('title', $contract->contract_no . ' · ' . $contract->title)

@section('content')
@php
    $u = auth()->user();
    $c = $contract;
    $tone = ['draft' => 'muted', 'active' => 'pos', 'completed' => 'info', 'closed' => 'muted', 'terminated' => 'neg'];
    $msTone = ['planned' => 'muted', 'due' => 'warn', 'invoiced' => 'info', 'paid' => 'pos'];
    $vTone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'withdrawn' => 'muted'];
    $alertTone = ['red' => 'neg', 'amber' => 'warn', 'info' => 'info'];
    $approvedVar = $c->variations->where('status', 'approved')->sum('amount');
    $scheduled = $c->milestones->sum('amount');
    $revised = (float) $c->contract_value + $approvedVar;
@endphp
<x-ins.page :title="$c->title" eyebrow="Contracts" :printable="true"
            :subtitle="$c->contract_no . ' · ' . \App\Models\Contract::TYPES[$c->contract_type] . ($c->client_reference ? ' ' . $c->client_reference : '') . ' · ' . ($c->client?->company_name ?: $c->client?->user?->name)">
    <x-slot:actions>
        <a href="{{ route('admin.contracts.index') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Contracts</a>
        @if($u->hasPermission('contracts.edit'))<a href="{{ route('admin.contracts.edit', $c) }}" class="ins-btn"><i class="fa-solid fa-pen"></i> Edit</a>@endif
        @if($c->project)<a href="{{ route('admin.projects.show', $c->project) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-diagram-project"></i> Project {{ $c->project->project_id }}</a>@endif
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Contract value" :value="inr_short($revised)" icon="fa-file-signature" tone="hero">
            <span>{{ inr_short($c->contract_value) }} original{{ $approvedVar ? ' ' . ($approvedVar > 0 ? '+' : '−') . ' ' . inr_short(abs($approvedVar)) . ' variations' : '' }} · excl. GST</span>
        </x-ins.kpi>
        <x-ins.kpi label="Completion" :value="$c->revisedCompletion()?->format('d M Y') ?? '—'" icon="fa-flag-checkered" :tone="$c->status === 'active' && $c->revisedCompletion()?->isPast() ? 'neg' : 'info'">
            <span>{{ $c->revisedCompletion() && $c->completion_date && !$c->revisedCompletion()->eq($c->completion_date) ? 'was ' . $c->completion_date->format('d M Y') : ($c->start_date ? 'from ' . $c->start_date->format('d M Y') : '') }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Retention" :value="$c->retention_pct ? inr_short($c->retentionAmount()) : '—'" icon="fa-vault">
            <span>{{ $c->retention_pct ? (float) $c->retention_pct . '%' . ($c->retentionReleaseDate() ? ' · release ' . $c->retentionReleaseDate()->format('d M Y') : ($c->retention_release_days ? ' · ' . $c->retention_release_days . ' days after handover' : '')) : 'none' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="LD exposure (cap)" :value="$c->ldCapAmount() ? inr_short($c->ldCapAmount()) : '—'" icon="fa-gavel" :tone="$c->ld_pct_per_week ? 'warn' : null">
            <span>{{ $c->ld_pct_per_week ? (float) $c->ld_pct_per_week . '% per week, max ' . (float) $c->ld_cap_pct . '%' : 'no LD clause' }}</span>
        </x-ins.kpi>
    </div>

    @if($c->status === 'draft' && $u->hasPermission('contracts.approve'))
        <div class="os-approval is-pending mb-3">
            <div class="os-approval-head"><div><div class="os-approval-kicker"><i class="fa-solid fa-rocket"></i> Activate</div>
                <div class="os-approval-state">Signed? Activate the contract to create the project.</div></div></div>
            <form method="POST" action="{{ route('admin.contracts.activate', $c) }}" class="os-decide">
                @csrf
                <div class="row g-2">
                    <div class="col-md-3"><select name="project_type_id" class="form-select"><option value="">Project type…</option>@foreach($projectTypes as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
                    <div class="col-md-3"><select name="project_manager_id" class="form-select"><option value="">Project manager…</option>@foreach($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select></div>
                    <div class="col-md-3"><select name="project_director_id" class="form-select"><option value="">Project director…</option>@foreach($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select></div>
                    <div class="col-md-3"><select name="staff_ids[]" class="form-select" multiple size="2" title="Site team (Ctrl-click for several)">@foreach($staff as $s)<option value="{{ $s->id }}">{{ $s->user?->name }}</option>@endforeach</select></div>
                </div>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="os-muted">Creates project ID, WBS & budget from {{ $c->estimate ? $c->estimate->estimate_no . ' V' . ($c->estimateVersion?->version_no ?? '') : 'the default template' }}, billing schedule, procurement plan and team.</span>
                    <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-rocket"></i> Activate & create project</button>
                </div>
            </form>
        </div>
    @elseif($c->status === 'draft')
        <div class="ins-note mb-3">Draft - a Director activates it, which creates the project.</div>
    @endif

    @if($alerts->isNotEmpty())
        <div class="ins-note mb-3"><i class="fa-solid fa-bell"></i> @foreach($alerts as $a)<span class="os-pill is-{{ $alertTone[$a['level']] }} ms-1">{{ $a['title'] }} - {{ $a['detail'] }}</span>@endforeach</div>
    @endif

    <div class="ins-grid ins-g-main" style="align-items:start">
        <div style="display:grid;gap:16px;min-width:0">
            {{-- Billing schedule --}}
            <x-ins.panel title="Billing schedule" id="billing" :flush="true"
                         :sub="inr($scheduled) . ' scheduled of ' . inr($revised) . ($revised - $scheduled > 1 ? ' · ' . inr($revised - $scheduled) . ' not yet scheduled' : '')">
                <div class="ins-table-wrap">
                    <table class="ins-table">
                        <thead><tr><th>#</th><th>Milestone</th><th class="text-end">%</th><th class="text-end">Amount</th><th class="text-end">With GST</th><th>Due</th><th>Invoice</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @forelse($c->milestones as $ms)
                            @php $inv = $ms->invoice(); @endphp
                            <tr>
                                <td>{{ $ms->sequence }}</td>
                                <td class="fw-semibold">{{ $ms->milestone }}@if($ms->notes)<div class="os-muted">{{ $ms->notes }}</div>@endif</td>
                                <td class="text-end">{{ (float) $ms->percent }}%</td>
                                <td class="text-end">{{ inr($ms->amount) }}</td>
                                <td class="text-end os-muted">{{ inr($ms->amountWithGst()) }}</td>
                                <td class="{{ $ms->isOverdue() ? 'ins-neg' : '' }}">{{ $ms->due_date?->format('d M Y') ?? '—' }}</td>
                                <td>{{ $inv?->invoice_no ?? '—' }}</td>
                                <td><span class="os-pill is-{{ $ms->isOverdue() ? 'neg' : $msTone[$ms->status] }}">{{ $ms->isOverdue() ? 'Overdue' : ucfirst($ms->status) }}</span></td>
                                <td class="text-end text-nowrap no-print">@if($u->hasPermission('contracts.edit'))
                                    <button class="os-icon-btn" data-bs-toggle="modal" data-bs-target="#msModal" data-mode="edit"
                                            data-record="{{ json_encode($ms->only(['id', 'milestone', 'percent', 'amount', 'status', 'notes']) + ['due_date' => $ms->due_date?->format('Y-m-d'), 'invoice' => $ms->invoice_id ? $ms->invoice_type . ':' . $ms->invoice_id : '']) }}"><i class="fa-solid fa-pen"></i></button>
                                    @if(!$ms->invoice_id)<form method="POST" action="{{ route('admin.billing-milestones.destroy', $ms) }}" class="d-inline" onsubmit="return confirm('Remove this milestone?')">@csrf @method('DELETE')<button class="os-icon-btn"><i class="fa-regular fa-trash-can"></i></button></form>@endif
                                @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="9"><div class="ins-empty">No billing schedule yet{{ $c->status === 'draft' ? ' - it is created when the contract is activated' : '' }}.</div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($u->hasPermission('contracts.edit') && $c->status !== 'draft')
                    <div class="p-3 no-print"><button class="ins-btn" data-bs-toggle="modal" data-bs-target="#msModal" data-mode="create"><i class="fa-solid fa-plus"></i> Add milestone</button></div>
                @endif
            </x-ins.panel>

            {{-- Variations --}}
            <x-ins.panel title="Variations" :sub="'Approved ' . inr($approvedVar) . ' · pending ' . inr($c->variations->where('status', 'pending')->sum('amount'))" :flush="true">
                @if($c->status === 'active' && $u->hasPermission('variations.create'))
                    <x-slot:head><a href="{{ route('admin.variations.create', ['contract' => $c->id]) }}" class="ins-btn ins-btn-primary no-print"><i class="fa-solid fa-plus"></i> Raise variation</a></x-slot:head>
                @endif
                <div class="ins-table-wrap">
                    <table class="ins-table">
                        <tbody>
                        @forelse($c->variations as $v)
                            <tr>
                                <td><a href="{{ route('admin.variations.show', $v) }}" class="fw-semibold">{{ $v->variation_no }}</a> {{ $v->title }}
                                    <div class="os-muted">{{ \App\Models\Variation::REASONS[$v->reason] }} · {{ $v->creator?->name }} · {{ $v->created_at->format('d M Y') }}{{ $v->time_impact_days ? ' · ' . sprintf('%+d', $v->time_impact_days) . ' days' : '' }}</div></td>
                                <td class="text-end fw-semibold {{ (float) $v->amount < 0 ? 'ins-neg' : '' }}">{{ (float) $v->amount < 0 ? '−' : '+' }}{{ inr(abs($v->amount)) }}</td>
                                <td class="text-end"><span class="os-pill is-{{ $vTone[$v->status] }}">{{ ucfirst($v->status) }}</span>
                                    @if($v->execution_allowed && $v->status === 'pending')<div class="os-muted">work allowed</div>@endif</td>
                            </tr>
                        @empty
                            <tr><td><div class="ins-empty">No variations.</div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ins.panel>

            {{-- Documents --}}
            <x-ins.panel title="Documents" sub="LOI, work order, agreement, BOQ, drawings, specs, insurance, guarantees" id="documents" :flush="true">
                <div class="ins-table-wrap">
                    <table class="ins-table">
                        <tbody>
                        @forelse($c->documents as $d)
                            <tr>
                                <td><span class="os-pill is-muted">{{ \App\Models\Contract::DOC_TYPES[$d->type] ?? $d->type }}</span></td>
                                <td><a href="{{ route('admin.contracts.documents.download', $d) }}" class="fw-semibold">{{ $d->title }}</a><div class="os-muted">{{ $d->original_name }} · {{ number_format($d->size / 1024) }} KB</div></td>
                                <td class="os-muted">{{ $d->uploader?->name }} · {{ $d->created_at->format('d M Y') }}</td>
                                <td class="text-end">@if($u->hasPermission('contracts.edit'))<form method="POST" action="{{ route('admin.contracts.documents.delete', $d) }}" class="d-inline" onsubmit="return confirm('Delete {{ $d->original_name }}?')">@csrf @method('DELETE')<button class="os-icon-btn"><i class="fa-regular fa-trash-can"></i></button></form>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><div class="ins-empty">No documents uploaded - add the signed work order first.</div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($u->hasPermission('contracts.edit'))
                    <form method="POST" action="{{ route('admin.contracts.documents.upload', $c) }}" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap p-3 align-items-end no-print">
                        @csrf
                        <div><label class="form-label small mb-1">Type</label><select name="type" class="form-select form-select-sm">@foreach(\App\Models\Contract::DOC_TYPES as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
                        <div class="flex-grow-1"><label class="form-label small mb-1">Title</label><input name="title" class="form-control form-control-sm"></div>
                        <div><label class="form-label small mb-1">Files</label><input type="file" name="files[]" multiple required class="form-control form-control-sm"></div>
                        <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-upload"></i> Upload</button>
                    </form>
                @endif
            </x-ins.panel>
        </div>

        <div style="display:grid;gap:16px;min-width:0">
            <x-ins.panel title="Terms">
                <div class="mb-2"><span class="os-pill is-{{ $tone[$c->status] }}">{{ \App\Models\Contract::STATUSES[$c->status] }}</span></div>
                <dl class="os-kv">
                    <dt>Signed</dt><dd>{{ $c->contract_date->format('d M Y') }}</dd>
                    <dt>Period</dt><dd>{{ $c->start_date?->format('d M Y') ?? '—' }} → {{ $c->completion_date?->format('d M Y') ?? '—' }}</dd>
                    <dt>Advance</dt><dd>{{ $c->advance_pct ? (float) $c->advance_pct . '% · ' . inr($c->advanceAmount()) : '—' }}</dd>
                    <dt>Security</dt><dd>{{ $c->security_deposit_pct ? (float) $c->security_deposit_pct . '%' : '—' }}</dd>
                    <dt>Perf. guarantee</dt><dd>{{ $c->performance_guarantee_amount ? inr($c->performance_guarantee_amount) . ($c->pg_expiry_date ? ' to ' . $c->pg_expiry_date->format('d M Y') : '') : '—' }}</dd>
                    <dt>Insurance</dt><dd>{{ $c->insurance_policy ?: '—' }}{{ $c->insurance_expiry_date ? ' to ' . $c->insurance_expiry_date->format('d M Y') : '' }}</dd>
                    <dt>Warranty</dt><dd>{{ $c->warranty_months ? $c->warranty_months . ' months' . ($c->warrantyExpiry() ? ' to ' . $c->warrantyExpiry()->format('d M Y') : ' from handover') : '—' }}</dd>
                    <dt>Pay within</dt><dd>{{ $c->payment_terms_days !== null ? $c->payment_terms_days . ' days' : '—' }}</dd>
                    @if($c->handover_date)<dt>Handover</dt><dd>{{ $c->handover_date->format('d M Y') }}</dd>@endif
                </dl>
                @if($c->payment_terms)<div class="ins-note mt-3" style="white-space:pre-line"><b>Payment terms:</b> {{ $c->payment_terms }}</div>@endif
                @if($c->variation_rules)<div class="ins-note mt-2" style="white-space:pre-line"><b>Variations:</b> {{ $c->variation_rules }}
                    {{ $c->allow_variation_before_approval ? "\nUrgent variation work may start before approval." : '' }}</div>@endif
            </x-ins.panel>

            <x-ins.panel title="Origin">
                <dl class="os-kv">
                    <dt>Client</dt><dd>@if($c->client)<a href="{{ route('admin.clients.show', $c->client->user_id) }}">{{ $c->client->company_name ?: $c->client->user?->name }}</a>@endif</dd>
                    <dt>Lead</dt><dd>@if($c->lead)<a href="{{ route('leads.show', $c->lead) }}">{{ $c->lead->lead_id }}</a>@else — @endif</dd>
                    <dt>Estimate</dt><dd>@if($c->estimate)<a href="{{ route('admin.estimates.show', [$c->estimate, 'v' => $c->estimateVersion?->version_no]) }}">{{ $c->estimate->estimate_no }} V{{ $c->estimateVersion?->version_no }}</a>@else — @endif</dd>
                    <dt>Quotation</dt><dd>@if($c->quotation)<a href="{{ route('admin.quotations.show', $c->quotation) }}">{{ $c->quotation->quotation_no }}</a>@else — @endif</dd>
                    <dt>Created by</dt><dd>{{ $c->creator?->name ?? '—' }}</dd>
                </dl>
            </x-ins.panel>

            @if($u->hasPermission('contracts.approve') && in_array($c->status, ['active', 'completed'], true))
                <x-ins.panel title="Close out">
                    <form method="POST" action="{{ route('admin.contracts.status', $c) }}" class="d-grid gap-2">
                        @csrf
                        @if($c->status === 'active')
                            <label class="form-label small mb-0">Handover date (starts warranty & retention clock)</label>
                            <input type="date" name="handover_date" class="form-control" value="{{ today()->toDateString() }}">
                            <button name="status" value="completed" class="ins-btn ins-btn-primary"><i class="fa-solid fa-flag-checkered"></i> Mark handed over</button>
                            <button name="status" value="terminated" class="ins-btn os-btn-danger" onclick="return confirm('Terminate this contract?')">Terminate</button>
                        @else
                            <button name="status" value="closed" class="ins-btn" onclick="return confirm('Close the contract? Do this after retention is released.')"><i class="fa-solid fa-lock"></i> Close contract</button>
                        @endif
                    </form>
                </x-ins.panel>
            @endif
            @if($c->status === 'draft' && $u->hasPermission('contracts.delete'))
                <form method="POST" action="{{ route('admin.contracts.destroy', $c) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')
                    <button class="ins-btn os-btn-danger"><i class="fa-regular fa-trash-can"></i> Delete draft</button></form>
            @endif
        </div>
    </div>
</x-ins.page>

@if($u->hasPermission('contracts.edit'))
<div class="modal fade" id="msModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" data-create="{{ route('admin.billing-milestones.store', $c) }}" data-update="{{ route('admin.billing-milestones.update', '__ID__') }}">
            @csrf <input type="hidden" name="_method" value="POST">
            <div class="modal-header"><h5 class="modal-title" data-title-create="Add milestone" data-title-edit="Edit milestone">Milestone</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12"><label class="form-label">Milestone *</label><input name="milestone" class="form-control" required maxlength="255"></div>
                    <div class="col-6"><label class="form-label">% of contract</label><input type="number" step="0.01" min="0" max="100" name="percent" class="form-control"></div>
                    <div class="col-6"><label class="form-label">or amount (₹, excl. GST)</label><input type="number" step="1" min="0" name="amount" class="form-control"></div>
                    <div class="col-6"><label class="form-label">Due date</label><input type="date" name="due_date" class="form-control"></div>
                    <div class="col-6"><label class="form-label">Status</label><select name="status" class="form-select">@foreach(['planned', 'due', 'invoiced', 'paid'] as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Invoice raised</label>
                        <select name="invoice" class="form-select"><option value="">— Not invoiced yet —</option>@foreach($invoices as $i)<option value="{{ $i['key'] }}">{{ $i['label'] }}</option>@endforeach</select>
                        <div class="form-text">Linking an invoice tags it to this project so it counts in billed &amp; collected.</div></div>
                    <div class="col-12"><label class="form-label">Notes</label><input name="notes" class="form-control" maxlength="255"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form>
    </div>
</div>
@push('scripts')
<script>
(function () {
    var modal = document.getElementById('msModal');
    modal.addEventListener('show.bs.modal', function (ev) {
        var btn = ev.relatedTarget, form = modal.querySelector('form'), title = modal.querySelector('.modal-title');
        var edit = btn && btn.dataset.mode === 'edit', rec = edit ? JSON.parse(btn.dataset.record) : {status: 'planned'};
        form.reset();
        form.action = edit ? form.dataset.update.replace('__ID__', rec.id) : form.dataset.create;
        form.querySelector('[name=_method]').value = edit ? 'PUT' : 'POST';
        title.textContent = edit ? title.dataset.titleEdit : title.dataset.titleCreate;
        Object.keys(rec).forEach(function (k) { if (form.elements[k]) form.elements[k].value = rec[k] === null ? '' : rec[k]; });
        if (edit) { form.elements.amount.value = rec.amount; form.elements.percent.value = ''; } // amount wins when editing
    });
})();
</script>
@endpush
@endif
@endsection
