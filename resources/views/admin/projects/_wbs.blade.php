{{-- Project WBS: lines, budgets, committed (POs) and spent (expenses). Included from projects/show. --}}
@php
    $canEdit = auth()->user()->hasPermission('projects.edit');
    $lines = $project->wbs;
    $totBudget = (float) $lines->sum('budget_amount');
    $totCommitted = (float) $committed->sum();
    $totSpent = (float) $spent->sum();
    $untaggedSpent = (float) ($spent[''] ?? $spent[null] ?? 0) + (float) ($committed[''] ?? $committed[null] ?? 0);
    $used = $totBudget > 0 ? round(($totCommitted + $totSpent) / $totBudget * 100) : null;
@endphp
<div class="ins mt-4" id="wbs">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Project budget" :value="inr_short($totBudget)" icon="fa-bullseye" tone="hero"><span>{{ $lines->count() }} WBS lines</span></x-ins.kpi>
        <x-ins.kpi label="Committed (POs)" :value="inr_short($totCommitted)" icon="fa-file-signature" tone="info" />
        <x-ins.kpi label="Spent (expenses)" :value="inr_short($totSpent)" icon="fa-receipt" />
        <x-ins.kpi label="Budget used" :value="$used === null ? '–' : $used . '%'" icon="fa-gauge-high" :tone="$used === null ? null : ($used > 100 ? 'neg' : ($used >= 85 ? 'warn' : 'pos'))">
            <span>{{ $pendingApprovals ? $pendingApprovals . ' awaiting approval' : 'committed + spent' }}</span>
        </x-ins.kpi>
    </div>

    <x-ins.panel title="Work breakdown & budget" sub="Each line has a budget; purchase orders and expenses booked to it are tracked against that budget." :flush="true">
        <x-slot:head>
            @if($canEdit)
                <div class="d-flex gap-2 flex-wrap">
                    <form method="POST" action="{{ route('admin.project-wbs.apply', $project) }}" class="d-flex gap-2 m-0">
                        @csrf
                        <select name="wbs_template_id" class="form-select form-select-sm" style="max-width:220px">
                            @foreach($templates as $t)<option value="{{ $t->id }}" @selected($suggestedTemplate?->id === $t->id)>{{ $t->name }} ({{ $t->items_count }})</option>@endforeach
                        </select>
                        <button class="ins-btn"><i class="fa-solid fa-wand-magic-sparkles"></i> {{ $lines->isEmpty() ? 'Create from template' : 'Add missing lines' }}</button>
                    </form>
                    <button class="ins-btn ins-btn-primary" data-bs-toggle="collapse" data-bs-target="#wbs-add"><i class="fa-solid fa-plus"></i> Add line</button>
                </div>
            @endif
        </x-slot:head>

        @if($canEdit)
            <form method="POST" action="{{ route('admin.project-wbs.store', $project) }}" class="collapse px-3 pt-3" id="wbs-add">
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-md-2"><label class="form-label small">Code</label><input name="code" class="form-control form-control-sm" required placeholder="WBS-13"></div>
                    <div class="col-md-3"><label class="form-label small">Name</label><input name="name" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><label class="form-label small">Cost code</label><select name="cost_code_id" class="form-select form-select-sm"><option value="">—</option>@foreach($costCodes as $c)<option value="{{ $c->id }}">{{ $c->label() }}</option>@endforeach</select></div>
                    <div class="col-md-2"><label class="form-label small">Budget (₹)</label><input type="number" name="budget_amount" min="0" step="1" class="form-control form-control-sm"></div>
                    <div class="col-md-2"><button class="ins-btn ins-btn-primary w-100">Add</button></div>
                </div>
            </form>
        @endif

        @if($lines->isEmpty())
            <div class="ins-empty">No work breakdown yet. Create it from a template to start budgeting this project.</div>
        @else
            <form method="POST" action="{{ route('admin.project-wbs.budgets', $project) }}">
                @csrf
                <div class="ins-table-wrap">
                    <table class="ins-table" id="wbs-table">
                        <thead><tr><th>Line</th><th>Cost code</th><th class="text-end" style="width:150px">Budget (₹)</th><th class="text-end">Committed</th><th class="text-end">Spent</th><th class="text-end">Remaining</th><th style="width:140px">Used</th><th></th></tr></thead>
                        <tbody>
                        @foreach($lines as $w)
                            @php
                                $c = (float) ($committed[$w->id] ?? 0); $s = (float) ($spent[$w->id] ?? 0); $b = (float) $w->budget_amount;
                                $rem = $b - $c - $s; $pct = $b > 0 ? round(($c + $s) / $b * 100) : null;
                            @endphp
                            <tr class="{{ $w->status === 'inactive' ? 'opacity-50' : '' }}">
                                <td><span class="os-code">{{ $w->code }}</span> <b>{{ $w->name }}</b>@if($w->owner)<div class="os-muted">{{ $w->owner->name }}</div>@endif</td>
                                <td class="os-muted">{{ $w->costCode?->label() ?? '—' }}</td>
                                <td class="text-end">
                                    @if($canEdit)
                                        <input type="number" name="budget[{{ $w->id }}]" value="{{ (float) $w->budget_amount ?: '' }}" min="0" step="1" class="form-control form-control-sm text-end" placeholder="0">
                                    @else
                                        {{ inr($b) }}
                                    @endif
                                </td>
                                <td class="text-end">{{ $c ? inr($c) : '—' }}</td>
                                <td class="text-end">{{ $s ? inr($s) : '—' }}</td>
                                <td class="text-end fw-semibold {{ $b > 0 && $rem < 0 ? 'ins-neg' : '' }}">{{ $b > 0 ? inr($rem) : '—' }}</td>
                                <td>
                                    @if($pct !== null)
                                        <div class="os-budget"><span class="os-muted">{{ $pct }}%</span>
                                            <div class="os-budget-track"><div class="os-budget-fill {{ $pct > 100 ? 'is-neg' : ($pct >= 85 ? 'is-warn' : '') }}" style="width: {{ min(100, max(2, $pct)) }}%"></div></div></div>
                                    @else
                                        <span class="os-muted">set a budget</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if($canEdit)
                                        <a class="os-icon-btn" href="{{ route('admin.expenses.index', ['project' => $project->id]) }}" title="Expenses on this project"><i class="fa-solid fa-receipt"></i></a>
                                        <button type="submit" form="wbs-del-{{ $w->id }}" class="os-icon-btn" title="Remove line"><i class="fa-regular fa-trash-can"></i></button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                        <tr class="fw-semibold">
                            <td colspan="2">Total</td>
                            <td class="text-end">{{ inr($totBudget) }}</td>
                            <td class="text-end">{{ inr($totCommitted) }}</td>
                            <td class="text-end">{{ inr($totSpent) }}</td>
                            <td class="text-end">{{ $totBudget > 0 ? inr($totBudget - $totCommitted - $totSpent) : '—' }}</td>
                            <td colspan="2">@if($untaggedSpent)<span class="os-muted">incl. {{ inr($untaggedSpent) }} not tagged to a line</span>@endif</td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
                @if($canEdit)
                    <div class="d-flex justify-content-end p-3"><button class="ins-btn ins-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save budgets</button></div>
                @endif
            </form>
            @if($canEdit)
                @foreach($lines as $w)
                    <form id="wbs-del-{{ $w->id }}" method="POST" action="{{ route('admin.project-wbs.destroy', $w) }}" onsubmit="return confirm('Remove WBS line {{ $w->code }}?')" class="d-none">@csrf @method('DELETE')</form>
                @endforeach
            @endif
        @endif
    </x-ins.panel>
</div>
