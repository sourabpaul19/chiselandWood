{{-- Project dashboard (blueprint §21-23): RAG, commercial, execution, billing, procurement. --}}
@php
    $m = $metrics;
    $u = auth()->user();
    $rag = $project->rag_status ?: $ragSuggested;
    $ragColor = ['green' => 'var(--ins-pos)', 'amber' => 'var(--ins-warn)', 'red' => 'var(--ins-neg)'];
    $ragText = ['green' => 'On schedule, on budget', 'amber' => 'Risk identified', 'red' => 'Management intervention required'];
    $sv = $m['schedule_variance'];
    $c = $project->contract;
@endphp
<div class="ins mb-4" id="dashboard">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    {{-- RAG banner --}}
    <div class="os-approval mb-3" style="border-left-color: {{ $ragColor[$rag] }}">
        <div class="os-approval-head">
            <div class="d-flex gap-3 align-items-center">
                <span style="width:46px;height:46px;border-radius:50%;background:{{ $ragColor[$rag] }};display:grid;place-items:center;color:#fff;font-weight:800;font-size:13px;flex:none">{{ strtoupper($rag) }}</span>
                <div>
                    <div class="os-approval-kicker">Project status {{ $project->rag_status ? '· set by ' . ($project->ragUpdater?->name ?? 'a manager') : '· from the numbers' }}</div>
                    <div class="os-approval-state">{{ $ragText[$rag] }}</div>
                    @if($project->rag_status && $project->rag_reason)<div class="os-step-comment">“{{ $project->rag_reason }}”</div>@endif
                    @if($ragReasons)<div class="os-muted">{{ $project->rag_status ? 'System sees: ' : '' }}{{ implode(' · ', $ragReasons) }}</div>@endif
                    @if($project->rag_status && $project->rag_status !== $ragSuggested)<div class="os-muted">The numbers suggest {{ strtoupper($ragSuggested) }}.</div>@endif
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                @if($c)<a href="{{ route('admin.contracts.show', $c) }}" class="ins-btn"><i class="fa-solid fa-file-signature"></i> {{ $c->contract_no }}</a>@endif
                @if($u->hasPermission('projects.edit'))
                    <button class="ins-btn" data-bs-toggle="collapse" data-bs-target="#rag-form"><i class="fa-solid fa-traffic-light"></i> Set status</button>
                    <button class="ins-btn" data-bs-toggle="modal" data-bs-target="#masterModal"><i class="fa-solid fa-sliders"></i> Project details</button>
                @endif
            </div>
        </div>
        @if($u->hasPermission('projects.edit'))
            <form method="POST" action="{{ route('admin.projects.rag', $project) }}" class="collapse os-decide" id="rag-form">
                @csrf
                <div class="d-flex gap-2 flex-wrap">
                    @foreach(['auto' => 'Follow the numbers', 'green' => 'Green', 'amber' => 'Amber', 'red' => 'Red'] as $k => $label)
                        <label class="os-pill {{ ['green' => 'is-pos', 'amber' => 'is-warn', 'red' => 'is-neg', 'auto' => 'is-muted'][$k] }}" style="cursor:pointer">
                            <input type="radio" name="rag_status" value="{{ $k }}" class="form-check-input me-1" @checked(($project->rag_status ?? 'auto') === $k)> {{ $label }}</label>
                    @endforeach
                </div>
                <input name="rag_reason" class="form-control" maxlength="500" value="{{ $project->rag_reason }}" placeholder="Reason and action - required for amber / red">
                <div class="text-end"><button class="ins-btn ins-btn-primary">Save status</button></div>
            </form>
        @endif
    </div>

    @if($alerts->isNotEmpty())
        <div class="ins-note mb-3"><i class="fa-solid fa-bell"></i> <b>Contract alerts:</b>
            @foreach($alerts->take(4) as $a)<span class="os-pill is-{{ ['red' => 'neg', 'amber' => 'warn', 'info' => 'info'][$a['level']] }} ms-1">{{ $a['title'] }} - {{ $a['detail'] }}</span>@endforeach
        </div>
    @endif

    {{-- Commercial --}}
    <div class="ins-section-title">Commercial</div>
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Revised contract value" :value="inr_short($m['revised_value'])" icon="fa-file-signature" tone="hero">
            <span>{{ inr_short($m['contract_value']) }} + {{ inr_short($m['approved_variations']) }} variations{{ $m['pending_variations'] ? ' · ' . inr_short($m['pending_variations']) . ' pending' : '' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Budget" :value="inr_short($m['budget'])" icon="fa-bullseye" tone="info"><span>committed {{ inr_short($m['committed']) }} · actual {{ inr_short($m['actual']) }}</span></x-ins.kpi>
        <x-ins.kpi label="Forecast cost" :value="inr_short($m['forecast'])" icon="fa-chart-line" :tone="$m['forecast'] > $m['budget'] * 1.0001 ? 'neg' : null">
            <span>{{ $m['forecast'] > $m['budget'] * 1.0001 ? inr_short($m['forecast'] - $m['budget']) . ' over budget' : 'within budget' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Expected profit" :value="inr_short($m['expected_profit'])" icon="fa-percent"
                   :tone="$m['margin'] === null ? null : ($m['margin'] < 10 ? 'neg' : ($m['margin'] < (float) ($project->expected_margin_pct ?? 15) ? 'warn' : 'pos'))">
            <span>{{ $m['margin'] !== null ? $m['margin'] . '% margin' : '' }}{{ $project->expected_margin_pct !== null ? ' · planned ' . (float) $project->expected_margin_pct . '%' : '' }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-3">
        {{-- Execution --}}
        <x-ins.panel title="Execution">
            <div class="d-flex justify-content-between mb-1"><span class="os-muted">Actual</span><b>{{ $m['actual_pct'] }}%</b></div>
            <div class="os-budget-track" style="height:10px"><div class="os-budget-fill" style="width:{{ max(1, $m['actual_pct']) }}%"></div></div>
            <div class="d-flex justify-content-between mb-1 mt-2"><span class="os-muted">Planned (time elapsed)</span><b>{{ $m['planned_pct'] ?? '—' }}{{ $m['planned_pct'] !== null ? '%' : '' }}</b></div>
            <div class="os-budget-track" style="height:10px"><div class="os-budget-fill" style="background:var(--ins-info);width:{{ max(1, $m['planned_pct'] ?? 0) }}%"></div></div>
            <dl class="os-kv mt-3 mb-0">
                <dt>Schedule</dt><dd class="{{ $sv === null ? '' : ($sv < -10 ? 'ins-neg' : ($sv < 0 ? 'ins-warn' : 'ins-pos')) }}">{{ $sv === null ? 'set start & end dates' : ($sv >= 0 ? $sv . ' points ahead' : abs($sv) . ' points behind') }}</dd>
                <dt>Due</dt><dd>{{ $project->dueDate()?->format('d M Y') ?? '—' }}{{ $project->revised_end_date ? ' (revised from ' . $project->estimated_end_date?->format('d M') . ')' : '' }}</dd>
                <dt>PM</dt><dd>{{ $project->projectManager?->name ?? '—' }}</dd>
                <dt>Director</dt><dd>{{ $project->projectDirector?->name ?? '—' }}</dd>
                <dt>Risk</dt><dd>{{ $project->risk_level ? ucfirst($project->risk_level) : '—' }}</dd>
            </dl>
        </x-ins.panel>

        {{-- Billing --}}
        <x-ins.panel title="Billing & collection" :link="$c ? route('admin.contracts.show', $c) . '#billing' : null" link-text="Schedule">
            @php $billPct = $m['revised_value'] > 0 ? min(100, round($m['billed'] / ($m['revised_value'] * (1 + (float) ($c->gst_rate ?? 18) / 100)) * 100)) : 0; @endphp
            <div class="d-flex justify-content-between mb-1"><span class="os-muted">Billed (incl. GST)</span><b>{{ $billPct }}%</b></div>
            <div class="os-budget-track" style="height:10px"><div class="os-budget-fill" style="width:{{ max(1, $billPct) }}%"></div></div>
            <dl class="os-kv mt-3 mb-0">
                <dt>Billed</dt><dd>{{ inr($m['billed']) }}</dd>
                <dt>Collected</dt><dd class="ins-pos">{{ inr($m['collected']) }}</dd>
                <dt>Outstanding</dt><dd class="{{ $m['outstanding'] > 0 ? 'ins-warn' : '' }}">{{ inr($m['outstanding']) }}</dd>
                <dt>Due, not billed</dt><dd class="{{ $m['due_not_billed'] > 0 ? 'ins-neg' : '' }}">{{ $m['due_not_billed'] ? inr($m['due_not_billed']) . ' + GST' : '—' }}</dd>
                <dt>Retention</dt><dd>{{ $project->retention_pct !== null ? (float) $project->retention_pct . '%' . ($c ? ' · ' . inr($c->retentionAmount()) : '') : '—' }}</dd>
            </dl>
        </x-ins.panel>

        {{-- Procurement --}}
        <x-ins.panel title="Procurement" link="#procurement" link-text="Plan">
            @php $recPct = $m['po_value'] > 0 ? min(100, round($m['received'] / $m['po_value'] * 100)) : 0; @endphp
            <div class="d-flex justify-content-between mb-1"><span class="os-muted">Received against POs</span><b>{{ $recPct }}%</b></div>
            <div class="os-budget-track" style="height:10px"><div class="os-budget-fill" style="width:{{ max(1, $recPct) }}%"></div></div>
            <dl class="os-kv mt-3 mb-0">
                <dt>Planned buys</dt><dd>{{ inr($m['plan_value']) }}</dd>
                <dt>PO value</dt><dd>{{ inr($m['po_value']) }}</dd>
                <dt>Received</dt><dd>{{ inr($m['received']) }}</dd>
                <dt>Pending</dt><dd>{{ inr($m['po_pending']) }}</dd>
            </dl>
        </x-ins.panel>
    </div>
</div>

@if($u->hasPermission('projects.edit'))
<div class="modal fade" id="masterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('admin.projects.master', $project) }}" class="modal-content">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Project details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Project manager</label>
                        <select name="project_manager_id" class="form-select"><option value="">—</option>@foreach($managers as $x)<option value="{{ $x->id }}" @selected($project->project_manager_id === $x->id)>{{ $x->name }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Project director</label>
                        <select name="project_director_id" class="form-select"><option value="">—</option>@foreach($managers as $x)<option value="{{ $x->id }}" @selected($project->project_director_id === $x->id)>{{ $x->name }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Sector</label>
                        <select name="sector" class="form-select"><option value="">—</option>@foreach(\App\Models\Lead::SECTORS as $s)<option @selected($project->sector === $s)>{{ $s }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Revised completion</label><input type="date" name="revised_end_date" class="form-control" value="{{ $project->revised_end_date?->format('Y-m-d') }}"></div>
                    <div class="col-md-4"><label class="form-label">Risk level</label>
                        <select name="risk_level" class="form-select"><option value="">—</option>@foreach(['low', 'medium', 'high'] as $r)<option value="{{ $r }}" @selected($project->risk_level === $r)>{{ ucfirst($r) }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Contract value (₹)</label><input type="number" min="0" step="1" name="contract_value" class="form-control" value="{{ (float) $project->contract_value ?: '' }}" @disabled($project->contract_id)></div>
                    <div class="col-md-3"><label class="form-label">Advance %</label><input type="number" step="0.5" name="advance_pct" class="form-control" value="{{ $project->advance_pct !== null ? (float) $project->advance_pct : '' }}"></div>
                    <div class="col-md-3"><label class="form-label">Retention %</label><input type="number" step="0.5" name="retention_pct" class="form-control" value="{{ $project->retention_pct !== null ? (float) $project->retention_pct : '' }}"></div>
                    <div class="col-md-3"><label class="form-label">Expected margin %</label><input type="number" step="0.5" name="expected_margin_pct" class="form-control" value="{{ $project->expected_margin_pct !== null ? (float) $project->expected_margin_pct : '' }}"></div>
                    <div class="col-12"><label class="form-label">Payment terms</label><input name="payment_terms" class="form-control" maxlength="500" value="{{ $project->payment_terms }}"></div>
                </div>
                @if($project->contract_id)<p class="os-muted mt-2 mb-0">Contract value comes from {{ $project->contract->contract_no }} - change it there or through a variation.</p>@endif
            </div>
            <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
        </form>
    </div>
</div>
@endif
