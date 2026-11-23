@extends('layouts.admin')

@section('title', 'Dashboard · ' . setting('company_name', 'Office Portal'))

@section('content')
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');
    $trendRevenue = array_column($trend, 'revenue');
    $bucketColors = ['0-30' => '#1a7f5a', '31-60' => '#d08a1f', '61-90' => '#c96a2b', '90+' => '#c23b33'];
    $statusTone = ['Planning' => 'is-info', 'In Progress' => 'is-brand', 'On Hold' => 'is-warn', 'Completed' => 'is-pos'];
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('');
@endphp

<x-ins.page :title="$greeting . ', ' . $firstName" :eyebrow="$today->format('l, d F Y') . ' · ' . $fyLabel"
            subtitle="Here's how the business is doing - sales, cash, projects and stock at a glance." :printable="false">
    <x-slot:actions>
        <a href="{{ route('admin.reports') }}" class="ins-btn"><i class="fa-solid fa-chart-pie"></i> All reports</a>
        <a href="{{ route('admin.invoices.create') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> New invoice</a>
    </x-slot:actions>

    {{-- ================= Headline KPIs ================= --}}
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Revenue · {{ $fyLabel }} to date" :value="inr_short($ytd['net_revenue'])" icon="fa-indian-rupee-sign"
                   tone="hero" :delta="pct_change($ytd['net_revenue'], $lastYtd['net_revenue'])" delta-label="vs last year"
                   :spark="$trendRevenue" :href="route('admin.reports.monthly_profit')">
            @if(pct_change($ytd['net_revenue'], $lastYtd['net_revenue']) === null)
                <span>{{ inr($ytd['sales_incl_gst']) }} billed incl. GST</span>
            @endif
        </x-ins.kpi>

        <x-ins.kpi label="Net profit · {{ $fyLabel }}" :value="inr_short($ytd['net_profit'])" icon="fa-sack-dollar"
                   :tone="$ytd['net_profit'] >= 0 ? 'pos' : 'neg'" :href="route('admin.reports.profit.loss')">
            <span class="ins-delta {{ $ytd['net_margin'] >= 0 ? 'is-up' : 'is-down' }}">{{ number_format($ytd['net_margin'], 1) }}% margin</span>
            <span>Gross {{ number_format($ytd['gross_margin'], 1) }}%</span>
        </x-ins.kpi>

        <x-ins.kpi label="Receivables" :value="inr_short($receivable['total'])" icon="fa-hourglass-half"
                   :tone="$receivable['overdue'] > 0 ? 'warn' : 'pos'" :href="route('admin.reports.outstanding')">
            <span>{{ $receivable['count'] }} open {{ \Illuminate\Support\Str::plural('invoice', $receivable['count']) }}</span>
            @if($receivable['overdue'] > 0)
                <span class="ins-warn">· {{ inr_short($receivable['overdue']) }} over 30 days</span>
            @endif
        </x-ins.kpi>

        <x-ins.kpi label="Stock value (FIFO cost)" :value="inr_short($stockValue)" icon="fa-boxes-stacked"
                   :tone="$lowStock->count() ? 'warn' : 'info'" :href="route('admin.reports.inventory.valuation')">
            @if($lowStock->count())
                <span class="ins-warn"><i class="fa-solid fa-triangle-exclamation"></i> {{ $lowStock->count() }} {{ \Illuminate\Support\Str::plural('item', $lowStock->count()) }} below minimum</span>
            @else
                <span>All items above minimum</span>
            @endif
        </x-ins.kpi>
    </div>

    {{-- ================= Trend + this month ================= --}}
    <div class="ins-grid ins-g-main">
        <x-ins.panel title="Revenue & profit" sub="Last 12 months · excluding GST" :link="route('admin.reports.monthly_profit')" link-text="Monthly report">
            <div class="ins-chart"><canvas id="trendChart" role="img" aria-label="Monthly revenue and profit, last 12 months"></canvas></div>
            <div class="ins-legend">
                <span><i style="background:var(--ins-c1)"></i>Revenue</span>
                <span><i style="background:var(--ins-c2)"></i>Gross profit</span>
                <span><i style="background:var(--ins-c3)"></i>Net profit</span>
            </div>
        </x-ins.panel>

        <x-ins.panel title="This month" :sub="$today->format('F Y') . ' · to date'">
            @php
                $rows = [
                    ['Revenue', $month['net_revenue'], $lastMonth['net_revenue'], false],
                    ['Expenses', $month['expenses'], $lastMonth['expenses'], true],
                    ['Net profit', $month['net_profit'], $lastMonth['net_profit'], false],
                ];
            @endphp
            <ul class="ins-list" style="margin:0 -18px">
                @foreach($rows as [$label, $now, $prev, $invert])
                    @php $d = pct_change($now, $prev); $good = $d === null ? null : ($invert ? $d < 0 : $d > 0); @endphp
                    <li>
                        <div class="main"><strong>{{ $label }}</strong><small>Last month same period: {{ inr($prev) }}</small></div>
                        <div class="end">
                            <strong class="{{ $label === 'Net profit' ? ($now >= 0 ? 'ins-pos' : 'ins-neg') : '' }}">{{ inr($now) }}</strong>
                            @if($d !== null)
                                <span class="ins-delta {{ $good ? 'is-up' : 'is-down' }}">{{ $d >= 0 ? '+' : '' }}{{ number_format($d, 0) }}%</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <div style="margin-top:18px">
                <div class="d-flex justify-content-between align-items-baseline mb-2">
                    <strong style="font-size:13px">Receivables by age</strong>
                    <a class="ins-panel-link" href="{{ route('admin.reports.aging_report') }}">Aging</a>
                </div>
                <div class="ins-buckets" role="img" aria-label="Receivables by age">
                    @foreach($receivable['buckets'] as $b => $amt)
                        @if($receivable['total'] > 0 && $amt > 0)
                            <span style="width:{{ $amt / $receivable['total'] * 100 }}%;background:{{ $bucketColors[$b] }}" title="{{ $b }} days: {{ inr($amt) }}"></span>
                        @endif
                    @endforeach
                </div>
                <div class="ins-bucket-legend" style="grid-template-columns:repeat(2,minmax(0,1fr))">
                    @foreach($receivable['buckets'] as $b => $amt)
                        <div style="border-color:{{ $bucketColors[$b] }}"><small>{{ $b }} days</small><strong>{{ inr_short($amt) }}</strong></div>
                    @endforeach
                </div>
            </div>
        </x-ins.panel>
    </div>

    {{-- ================= Projects & pipeline ================= --}}
    <div class="ins-grid ins-g-main">
        <x-ins.panel title="Projects in progress" :sub="$activeProjects . ' active · ' . inr_short($pipelineValue) . ' in estimated budgets'"
                     :link="route('admin.projects.index')" flush>
            @if($liveProjects->isEmpty())
                <div class="ins-empty"><i class="fa-regular fa-folder-open" style="color:var(--ins-muted)"></i><strong>No active projects</strong></div>
            @else
                <div class="ins-table-wrap">
                    <table class="ins-table">
                        <thead><tr><th>Project</th><th>Status</th><th style="min-width:180px">Progress</th><th class="num">Budget</th><th class="num">Due</th></tr></thead>
                        <tbody>
                            @foreach($liveProjects as $p)
                                @php $late = $p->estimated_end_date && \Carbon\Carbon::parse($p->estimated_end_date)->lt($today->copy()->startOfDay()); @endphp
                                <tr>
                                    <td class="name"><a href="{{ route('admin.projects.show', $p->id) }}">{{ $p->name }}</a><small>{{ $p->client }}</small></td>
                                    <td><span class="ins-pill {{ $statusTone[$p->status] ?? '' }}">{{ $p->status }}</span></td>
                                    <td>
                                        <div class="ins-bar">
                                            <div class="ins-bar-track"><div class="ins-bar-fill {{ $p->progress >= 75 ? 'is-pos' : '' }}" style="width:{{ $p->progress }}%"></div></div>
                                            <span class="ins-bar-val">{{ $p->progress }}%</span>
                                        </div>
                                    </td>
                                    <td class="num">{{ $p->estimated_budget ? inr_short($p->estimated_budget) : '-' }}</td>
                                    <td class="num {{ $late ? 'ins-neg' : 'muted' }}">
                                        {{ $p->estimated_end_date ? \Carbon\Carbon::parse($p->estimated_end_date)->format('d M') : '-' }}
                                        @if($late)<br><small>overdue</small>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ins.panel>

        <x-ins.panel title="Project status" :sub="$totalProjects . ' projects in total'">
            <div class="ins-chart is-sm"><canvas id="projectChart" role="img" aria-label="Projects by status"></canvas></div>
            <div class="ins-legend">
                @foreach($statusCounts as $i => $s)
                    <span><i style="background:{{ ['var(--ins-c4)','var(--ins-c1)','var(--ins-c3)','var(--ins-c2)','var(--ins-c5)','var(--ins-c6)'][$i % 6] }}"></i>{{ $s->name }} · {{ $s->total }}</span>
                @endforeach
            </div>
        </x-ins.panel>
    </div>

    {{-- ================= Sales pipeline & work ================= --}}
    <div class="ins-grid ins-g-3">
        <x-ins.panel title="Lead funnel" :sub="$newLeadsMonth . ' new this month' . ($conversion !== null ? ' · ' . number_format($conversion, 0) . '% win rate' : '')" :link="route('admin.leads.index')">
            @php $maxLead = max(1, $leadStatuses->max('total')); @endphp
            @foreach($leadStatuses as $s)
                <div class="ins-progress-row">
                    <div class="lbl"><span>{{ $s->name }}</span><span>{{ $s->total }}</span></div>
                    <div class="ins-bar-track" style="height:9px">
                        <div class="ins-bar-fill {{ $s->name === 'Converted' ? 'is-pos' : ($s->name === 'Lost' ? 'is-neg' : '') }}" style="width:{{ $s->total / $maxLead * 100 }}%"></div>
                    </div>
                </div>
            @endforeach

            @if($followUps->isNotEmpty())
                <div style="margin-top:18px;font-size:13px;font-weight:700">Follow-ups this week</div>
                <ul class="ins-list" style="margin:6px -18px -10px">
                    @foreach($followUps as $f)
                        <li>
                            <span class="avatar">{{ $initials($f->name) }}</span>
                            <div class="main"><a href="{{ route('admin.leads.show', $f->id) }}"><strong>{{ $f->name }}</strong></a><small>{{ $f->lead_type ?: 'Lead' }}{{ $f->budget_expectation ? ' · ' . inr_short($f->budget_expectation) : '' }}</small></div>
                            <div class="end"><small>{{ \Carbon\Carbon::parse($f->follow_up_date)->isToday() ? 'Today' : \Carbon\Carbon::parse($f->follow_up_date)->format('D, d M') }}</small></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ins.panel>

        <x-ins.panel :title="'Open tasks'" :sub="$openTasks->count() . ' open · ' . $overdueTasks->count() . ' overdue'" :link="route('admin.tasks.index')" flush>
            @if($upcomingTasks->isEmpty())
                <div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>All caught up</strong>No open tasks.</div>
            @else
                <ul class="ins-list">
                    @foreach($upcomingTasks as $t)
                        @php $isLate = $t->due_date && $t->due_date < $today->toDateString(); @endphp
                        <li>
                            <span class="avatar" style="{{ $isLate ? 'background:var(--ins-neg-bg);color:var(--ins-neg)' : '' }}"><i class="fa-solid {{ $isLate ? 'fa-clock' : 'fa-list-check' }}"></i></span>
                            <div class="main">
                                <a href="{{ route('admin.tasks.show', $t->id) }}"><strong>{{ $t->title }}</strong></a>
                                <small>{{ $t->project ?: 'No project' }} · {{ $t->assignee ?: 'Unassigned' }}</small>
                            </div>
                            <div class="end">
                                <small class="{{ $isLate ? 'ins-neg' : '' }}">{{ $t->due_date ? ($isLate ? 'Overdue · ' : '') . \Carbon\Carbon::parse($t->due_date)->format('d M') : 'No date' }}</small>
                                @if($t->priority)<br><span class="ins-pill {{ in_array($t->priority, ['Urgent', 'High']) ? 'is-neg' : '' }}" style="margin-top:3px">{{ $t->priority }}</span>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ins.panel>

        <x-ins.panel title="Who owes us most" sub="Unpaid balance by client" :link="route('admin.reports.outstanding')" flush>
            @if($topDebtors->isEmpty())
                <div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>Nothing outstanding</strong>Every invoice is paid.</div>
            @else
                <ul class="ins-list">
                    @foreach($topDebtors as $d)
                        <li>
                            <span class="avatar">{{ $initials($d['client']) }}</span>
                            <div class="main"><strong>{{ $d['client'] }}</strong><small>{{ $d['invoices'] }} {{ \Illuminate\Support\Str::plural('invoice', $d['invoices']) }} · oldest {{ $d['oldest'] }} days</small></div>
                            <div class="end"><strong class="{{ $d['oldest'] > 60 ? 'ins-neg' : '' }}">{{ inr($d['due']) }}</strong></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ins.panel>
    </div>

    {{-- ================= Invoices, stock, quick actions ================= --}}
    <div class="ins-grid ins-g-main">
        <x-ins.panel title="Recent invoices" sub="Product and service invoices" :link="route('admin.invoices.index')" flush>
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <thead><tr><th>Invoice</th><th>Client</th><th>Date</th><th class="num">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($recentInvoices as $inv)
                            @php
                                $status = $inv->due <= 0.009 ? ['Paid', 'is-pos'] : ($inv->paid + $inv->credited > 0 ? ['Part paid', 'is-warn'] : ['Unpaid', 'is-neg']);
                                $route = $inv->type === 'service' ? route('admin.service-invoices.show', $inv->id) : route('admin.invoices.show', $inv->id);
                            @endphp
                            <tr>
                                <td class="name"><a href="{{ $route }}">{{ $inv->invoice_no }}</a><small>{{ $inv->type === 'service' ? 'Service' : 'Product' }}</small></td>
                                <td>{{ $inv->client }}</td>
                                <td class="muted">{{ \Carbon\Carbon::parse($inv->invoice_date)->format('d M Y') }}</td>
                                <td class="num strong">{{ inr($inv->total) }}</td>
                                <td><span class="ins-pill {{ $status[1] }}">{{ $status[0] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="ins-empty"><strong>No invoices yet</strong></div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>

        <div style="display:grid;gap:16px;align-content:start;min-width:0">
            <x-ins.panel title="Quick actions">
                <div class="ins-quick">
                    <a href="{{ route('admin.invoices.create') }}"><i class="fa-solid fa-file-invoice"></i>Product invoice</a>
                    <a href="{{ route('admin.service-invoices.create') }}"><i class="fa-solid fa-pen-ruler"></i>Service invoice</a>
                    <a href="{{ route('admin.leads.create') }}"><i class="fa-solid fa-user-plus"></i>Add lead</a>
                    <a href="{{ route('admin.projects.create') }}"><i class="fa-solid fa-folder-plus"></i>New project</a>
                    <a href="{{ route('admin.purchase-orders.create') }}"><i class="fa-solid fa-cart-shopping"></i>Purchase order</a>
                    <a href="{{ route('admin.expenses.create') }}"><i class="fa-solid fa-receipt"></i>Record expense</a>
                </div>
            </x-ins.panel>

            <x-ins.panel title="Stock alerts" :sub="$lowStock->count() ? 'At or below minimum stock' : null" :link="route('admin.reports.low.stock')" link-text="Reorder list" flush>
                @if($lowStock->isEmpty())
                    <div class="ins-empty"><i class="fa-solid fa-circle-check"></i><strong>Stock levels healthy</strong></div>
                @else
                    <ul class="ins-list">
                        @foreach($lowStock->take(4) as $item)
                            @php $pct = $item->minimum_stock > 0 ? min(100, $item->stocks / $item->minimum_stock * 100) : 0; @endphp
                            <li>
                                <div class="main">
                                    <a href="{{ route('admin.inventory-items.show', $item->id) }}"><strong>{{ $item->name }}</strong></a>
                                    <div class="ins-bar-track" style="margin-top:6px"><div class="ins-bar-fill {{ $pct < 50 ? 'is-neg' : 'is-warn' }}" style="width:{{ $pct }}%"></div></div>
                                </div>
                                <div class="end"><strong class="ins-neg">{{ rtrim(rtrim(number_format($item->stocks, 2), '0'), '.') }}</strong><small>min {{ $item->minimum_stock }} {{ $item->unit }}</small></div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var trend = @json(array_values($trend));
    Insights.chart('trendChart', trend.map(function (m) { return m.label; }), [
        { label: 'Revenue', data: trend.map(function (m) { return m.revenue; }), color: Insights.colors.brand, order: 2 },
        { label: 'Gross profit', type: 'line', data: trend.map(function (m) { return m.gross_profit; }), color: Insights.colors.teal, points: true },
        { label: 'Net profit', type: 'line', data: trend.map(function (m) { return m.net_profit; }), color: Insights.colors.amber, dashed: true, points: true }
    ]);

    var statuses = @json($statusCounts);
    Insights.donut('projectChart', statuses.map(function (s) { return s.name; }), statuses.map(function (s) { return Number(s.total); }), {
        money: false, centreLabel: 'Projects',
        colors: [Insights.colors.blue, Insights.colors.brand, Insights.colors.amber, Insights.colors.teal, Insights.colors.sage, Insights.colors.plum]
    });
})();
</script>
@endpush
