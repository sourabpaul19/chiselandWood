@extends('layouts.admin')
@section('title', 'Leads')

@section('content')
@php
    $q = request()->query();
    $prioIcon = ['hot' => ['fa-fire', 'var(--ins-neg)'], 'warm' => ['fa-temperature-half', 'var(--ins-warn)'], 'cold' => ['fa-snowflake', 'var(--ins-info)']];
    $openCount = $stages->where('is_won', false)->where('is_lost', false)->sum(fn ($s) => $countsByStage[$s->id] ?? 0);
    $total = $countsByStage->sum();
@endphp
<x-ins.page title="Leads" eyebrow="Sales pipeline" :printable="false" export="leads-table"
            subtitle="Every enquiry from first contact to a signed client - who's chasing it, when, and what was said.">
    <x-slot:actions>
        <a href="{{ route('admin.leads.trash') }}" class="ins-btn"><i class="fa-regular fa-trash-can"></i> Trash</a>
        <a href="{{ route('admin.leads.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> New lead</a>
    </x-slot:actions>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <div class="ins-grid ins-g-5">
        <x-ins.kpi label="Open leads" :value="$stats['open']" icon="fa-user-group" tone="hero" :href="route('admin.leads.index', ['stage' => 'open'])">
            <span>{{ $stats['new_month'] }} new this month</span>
        </x-ins.kpi>
        <x-ins.kpi label="Pipeline value" :value="inr_short($stats['pipeline'])" icon="fa-indian-rupee-sign" tone="info">
            <span>expected budgets of open leads</span>
        </x-ins.kpi>
        <x-ins.kpi label="Follow-ups today" :value="$stats['today']" icon="fa-calendar-day" :tone="$stats['today'] ? 'warn' : null" :href="route('admin.leads.index', ['follow_up' => 'today'])" />
        <x-ins.kpi label="Overdue follow-ups" :value="$stats['overdue']" icon="fa-clock" :tone="$stats['overdue'] ? 'neg' : 'pos'" :href="route('admin.leads.index', ['follow_up' => 'overdue'])">
            <span>{{ $stats['overdue'] ? 'Call these first' : 'All on track' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Win rate" :value="$stats['win_rate'] === null ? '–' : $stats['win_rate'] . '%'" icon="fa-trophy" tone="pos">
            <span>converted vs lost</span>
        </x-ins.kpi>
    </div>

    {{-- Stage tabs --}}
    <div class="ld-tabs">
        <a href="{{ route('admin.leads.index', array_diff_key($q, ['stage' => 1, 'page' => 1])) }}" class="{{ empty($q['stage']) ? 'is-on' : '' }}">All <b>{{ $total }}</b></a>
        <a href="{{ request()->fullUrlWithQuery(['stage' => 'open', 'page' => null]) }}" class="{{ ($q['stage'] ?? '') === 'open' ? 'is-on' : '' }}">Open <b>{{ $openCount }}</b></a>
        @foreach($stages as $s)
            <a href="{{ request()->fullUrlWithQuery(['stage' => $s->id, 'page' => null]) }}" class="{{ (string) ($q['stage'] ?? '') === (string) $s->id ? 'is-on' : '' }}" style="--st: {{ $s->colorOr() }}">
                <i class="dot"></i>{{ $s->name }} <b>{{ $countsByStage[$s->id] ?? 0 }}</b></a>
        @endforeach
    </div>

    {{-- Filters --}}
    <form method="GET" class="kb-filters">
        @if(!empty($q['stage']))<input type="hidden" name="stage" value="{{ $q['stage'] }}">@endif
        <div class="kb-search"><i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Name, company, phone, email, city…" aria-label="Search leads"></div>
        <select name="follow_up" class="select" onchange="this.form.submit()" aria-label="Follow-up">
            <option value="">Any follow-up</option>
            @foreach(['overdue' => 'Overdue', 'today' => 'Due today', 'week' => 'Next 7 days', 'none' => 'Not scheduled'] as $k => $l)<option value="{{ $k }}" {{ request('follow_up') === $k ? 'selected' : '' }}>{{ $l }}</option>@endforeach
        </select>
        <select name="priority" class="select" onchange="this.form.submit()" aria-label="Priority">
            <option value="">Any priority</option>
            @foreach(\App\Models\Lead::PRIORITIES as $k => $l)<option value="{{ $k }}" {{ request('priority') === $k ? 'selected' : '' }}>{{ $l }}</option>@endforeach
        </select>
        <select name="lead_source_id" class="select" onchange="this.form.submit()" aria-label="Source">
            <option value="">All sources</option>
            @foreach($leadSources as $s)<option value="{{ $s->id }}" {{ request('lead_source_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>@endforeach
        </select>
        <select name="staff_id" class="select" onchange="this.form.submit()" aria-label="Owner">
            <option value="">All owners</option>
            <option value="none" {{ request('staff_id') === 'none' ? 'selected' : '' }}>Unassigned</option>
            @foreach($staffs as $s)<option value="{{ $s->id }}" {{ request('staff_id') == $s->id ? 'selected' : '' }}>{{ $s->user->name ?? '' }}</option>@endforeach
        </select>
        <select name="sort" class="select" onchange="this.form.submit()" aria-label="Sort">
            <option value="follow_up" {{ $sort === 'follow_up' ? 'selected' : '' }}>Sort: next follow-up</option>
            <option value="newest" {{ $sort === 'newest' ? 'selected' : '' }}>Sort: newest</option>
            <option value="budget" {{ $sort === 'budget' ? 'selected' : '' }}>Sort: biggest budget</option>
        </select>
        @if(collect($q)->except(['page', 'sort'])->filter()->isNotEmpty())<a href="{{ route('admin.leads.index') }}" class="ins-btn" style="height:34px"><i class="fa-solid fa-xmark"></i> Clear</a>@endif
    </form>

    <x-ins.panel flush>
        <div class="ins-table-wrap">
            <table class="ins-table ld-table" id="leads-table" data-export="leads">
                <thead><tr><th>Lead</th><th>Contact</th><th>Requirement</th><th class="num">Budget</th><th>Stage</th><th>Owner</th><th>Next follow-up</th><th class="num">Activity</th></tr></thead>
                <tbody>
                    @forelse($leads as $lead)
                        @php
                            $st = $lead->leadStatus;
                            $over = $lead->isFollowUpOverdue();
                            [$pi, $pc] = $prioIcon[$lead->priority] ?? ['fa-circle', 'var(--ins-muted)'];
                        @endphp
                        <tr data-href="{{ route('leads.show', $lead) }}" class="{{ ($st->is_lost ?? false) ? 'is-lost' : '' }}">
                            <td class="name">
                                <a href="{{ route('leads.show', $lead) }}"><i class="fa-solid {{ $pi }}" style="color:{{ $pc }};font-size:11px;margin-right:4px" title="{{ ucfirst($lead->priority) }} lead"></i>{{ $lead->name }}</a>
                                <small>{{ $lead->lead_id }}{{ $lead->company_name ? ' · ' . $lead->company_name : '' }}{{ $lead->city ? ' · ' . $lead->city : '' }}</small>
                            </td>
                            <td style="white-space:nowrap">
                                @if($lead->phone)<a href="tel:{{ $lead->phone }}" onclick="event.stopPropagation()">{{ $lead->phone }}</a>@endif
                                @if($lead->email)<br><small class="text-muted">{{ $lead->email }}</small>@endif
                            </td>
                            <td>{{ $lead->lead_type ?: '-' }}
                                @if($lead->property_type || $lead->area_sqft)<br><small class="text-muted">{{ $lead->property_type }}{{ $lead->area_sqft ? ' · ' . number_format($lead->area_sqft) . ' sq ft' : '' }}</small>@endif
                            </td>
                            <td class="num strong" data-value="{{ $lead->budgetValue() }}">{{ $lead->budgetValue() ? inr_short($lead->budgetValue()) : '-' }}</td>
                            <td>
                                <span class="ld-stage" style="--st: {{ $st?->colorOr() ?? '#6f6a64' }}">{{ $st->name ?? '-' }}</span>
                                @if($lead->converted_at)<br><small class="ins-pos"><i class="fa-solid fa-trophy"></i> {{ ucfirst($lead->converted_type) }}</small>
                                @elseif($lead->lost_reason)<br><small class="text-muted">{{ $lead->lost_reason }}</small>@endif
                            </td>
                            <td>{{ $lead->staff->user->name ?? '' }}@unless($lead->staff)<span class="text-muted">Unassigned</span>@endunless</td>
                            <td class="{{ $over ? 'ins-neg' : '' }}" style="white-space:nowrap;font-weight:{{ $over ? 700 : 500 }}">
                                @if($lead->follow_up_date && !$lead->isClosed())
                                    {{ $lead->follow_up_date->isToday() ? 'Today' : ($lead->follow_up_date->isTomorrow() ? 'Tomorrow' : $lead->follow_up_date->format('d M')) }}
                                    <small class="d-block {{ $over ? '' : 'text-muted' }}">{{ $over ? 'overdue · ' : '' }}{{ $lead->follow_up_date->format('h:i A') }}</small>
                                @else<span class="text-muted">-</span>@endif
                            </td>
                            <td class="num">
                                <span title="Calls, visits and notes logged">{{ $lead->touchpoints }} <i class="fa-regular fa-comments" style="font-size:11px"></i></span>
                                <small class="d-block text-muted">{{ $lead->last_contacted_at ? $lead->last_contacted_at->diffForHumans(null, true) . ' ago' : 'not contacted' }}</small>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="ins-empty"><i class="fa-regular fa-user" style="color:var(--ins-muted)"></i><strong>No leads match</strong>Try clearing the filters.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <div class="pagination_wrap">{{ $leads->links() }}</div>
</x-ins.page>
@endsection

@push('scripts')
<script>
// Whole row opens the lead (links inside still work normally)
document.querySelectorAll('.ld-table tbody tr[data-href]').forEach(function (tr) {
    tr.style.cursor = 'pointer';
    tr.addEventListener('click', function (e) { if (!e.target.closest('a, button')) location.href = tr.dataset.href; });
});
</script>
@endpush
