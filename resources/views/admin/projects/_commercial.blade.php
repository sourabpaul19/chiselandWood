{{-- Project page: billing schedule, variations and procurement plan. --}}
@php
    $u = auth()->user();
    $c = $project->contract;
    $msTone = ['planned' => 'muted', 'due' => 'warn', 'invoiced' => 'info', 'paid' => 'pos'];
    $vTone = ['draft' => 'muted', 'pending' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'withdrawn' => 'muted'];
    $plan = $project->procurementPlan->sortBy(fn ($i) => ($i->required_by?->format('Ymd') ?? '99999999') . $i->name);
@endphp
<div class="ins mt-4">
    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Billing schedule" :sub="$project->milestones->count() ? inr($project->milestones->sum('amount')) . ' scheduled (excl. GST)' : 'No schedule yet'" :flush="true"
                     :link="$c ? route('admin.contracts.show', $c) . '#billing' : null" link-text="Manage">
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <tbody>
                    @forelse($project->milestones as $ms)
                        <tr>
                            <td>{{ $ms->sequence }}. <b>{{ $ms->milestone }}</b><div class="os-muted">{{ (float) $ms->percent }}%{{ $ms->due_date ? ' · due ' . $ms->due_date->format('d M Y') : '' }}</div></td>
                            <td class="text-end">{{ inr($ms->amount) }}</td>
                            <td class="text-end"><span class="os-pill is-{{ $ms->isOverdue() ? 'neg' : ($msTone[$ms->status] ?? 'muted') }}">{{ $ms->isOverdue() ? 'Overdue' : ucfirst($ms->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td><div class="ins-empty">{{ $c ? 'Add milestones on the contract.' : 'Projects created from a contract get their billing schedule automatically.' }}</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>

        <x-ins.panel title="Variations" :sub="$project->variations->where('status', 'approved')->count() . ' approved · ' . $project->variations->where('status', 'pending')->count() . ' pending'" :flush="true">
            @if($c && $c->status === 'active' && $u->hasPermission('variations.create'))
                <x-slot:head><a href="{{ route('admin.variations.create', ['contract' => $c->id]) }}" class="ins-btn"><i class="fa-solid fa-plus"></i> Raise variation</a></x-slot:head>
            @endif
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <tbody>
                    @forelse($project->variations as $v)
                        <tr>
                            <td><a href="{{ route('admin.variations.show', $v) }}" class="fw-semibold">{{ $v->variation_no }}</a> {{ $v->title }}
                                <div class="os-muted">{{ \App\Models\Variation::REASONS[$v->reason] ?? '' }}{{ $v->time_impact_days ? ' · ' . sprintf('%+d', $v->time_impact_days) . ' days' : '' }}</div></td>
                            <td class="text-end {{ (float) $v->amount < 0 ? 'ins-neg' : '' }}">{{ (float) $v->amount < 0 ? '−' : '+' }}{{ inr(abs($v->amount)) }}</td>
                            <td class="text-end"><span class="os-pill is-{{ $vTone[$v->status] ?? 'muted' }}">{{ ucfirst($v->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td><div class="ins-empty">No variations.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
    </div>

    <x-ins.panel title="Procurement plan" sub="What has to be bought or subcontracted, from the approved estimate" :flush="true" id="procurement">
        <x-slot:head>
            <div class="d-flex gap-2 no-print">
                @if($u->hasPermission('inventory.view'))<a href="{{ route('admin.stock.project', $project) }}" class="ins-btn"><i class="fa-solid fa-cubes"></i> Material consumption</a>@endif
                @if($u->hasPermission('indents.view'))<a href="{{ route('admin.indents.index', ['project' => $project->id]) }}" class="ins-btn">Indents</a>@endif
                @if($u->hasPermission('indents.create'))<a href="{{ route('admin.indents.create', ['project' => $project->id]) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Raise indent</a>@endif
            </div>
        </x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="plan-table">
                <thead><tr><th>Item</th><th>Type</th><th>WBS</th><th class="text-end">Qty</th><th class="text-end">Budget rate</th><th class="text-end">Budget</th><th>Needed by</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($plan as $p)
                    <tr>
                        <td><b>{{ $p->name }}</b>@if($p->specification)<div class="os-muted">{{ $p->specification }}</div>@endif</td>
                        <td><span class="os-pill is-{{ $p->type === 'material' ? 'info' : 'brand' }}">{{ ucfirst($p->type) }}</span></td>
                        <td class="os-muted">{{ $p->wbs?->code }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format($p->quantity, 3), '0'), '.') }} {{ $p->uom }}</td>
                        <td class="text-end">{{ inr($p->budget_rate) }}</td>
                        <td class="text-end fw-semibold">{{ inr($p->budget_amount) }}</td>
                        <td class="{{ $p->status === 'planned' && $p->required_by?->isPast() ? 'ins-neg' : '' }}">{{ $p->required_by?->format('d M Y') ?? '—' }}</td>
                        <td><span class="os-pill is-muted">{{ ucfirst($p->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="ins-empty">No procurement plan. Projects created from an approved estimate get one automatically.</div></td></tr>
                @endforelse
                </tbody>
                @if($plan->isNotEmpty())
                    <tfoot><tr class="fw-semibold"><td colspan="5" class="text-end">Total</td><td class="text-end">{{ inr($plan->sum('budget_amount')) }}</td><td colspan="2"></td></tr></tfoot>
                @endif
            </table>
        </div>
        <p class="os-muted px-3 py-2 mb-0">Material budgets include wastage. Indents raised for this project are checked against these quantities.</p>
    </x-ins.panel>
</div>
