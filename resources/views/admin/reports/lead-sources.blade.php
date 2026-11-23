@extends('layouts.admin')
@section('title', 'Lead source analytics')

@section('content')
<x-ins.page title="Lead source analytics" :period="$period" export="src-table"
            subtitle="Which sources produce the highest-value and highest-margin projects - and which ones waste the team's time.">

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Leads received" :value="$totals->leads" icon="fa-user-plus" tone="hero"><span>{{ $totals->won }} won · {{ $totals->lost }} lost</span></x-ins.kpi>
        <x-ins.kpi label="Won value" :value="inr_short($totals->won_value)" icon="fa-trophy" tone="pos"><span>excl. GST</span></x-ins.kpi>
        <x-ins.kpi label="Open pipeline" :value="inr_short($totals->pipeline)" icon="fa-filter-circle-dollar" tone="info"><span>estimated value of open leads</span></x-ins.kpi>
        <x-ins.kpi label="Overall conversion" :value="($totals->won + $totals->lost) ? round($totals->won / ($totals->won + $totals->lost) * 100) . '%' : '–'" icon="fa-percent"><span>won vs closed</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-3">
        <div class="ins-note"><b><i class="fa-solid fa-gem"></i> Biggest jobs:</b> {{ $bestValue ? $bestValue->source . ' - average won deal ' . inr($bestValue->avg_deal) : 'not enough won leads yet' }}</div>
        <div class="ins-note"><b><i class="fa-solid fa-percent"></i> Best margin:</b> {{ $bestMargin ? $bestMargin->source . ' - ' . $bestMargin->margin . '% on quoted work' : 'no quotations sent yet' }}</div>
        <div class="ins-note"><b><i class="fa-solid fa-bullseye"></i> Best conversion:</b> {{ $bestConv ? $bestConv->source . ' - ' . $bestConv->conversion . '% of closed leads won' : 'not enough closed leads yet' }}</div>
    </div>

    <div class="ins-grid ins-g-2">
        <x-ins.panel title="Won value & pipeline by source"><div class="ins-chart" style="height:280px"><canvas id="src-value"></canvas></div></x-ins.panel>
        <x-ins.panel title="Leads by source"><div class="ins-chart" style="height:280px"><canvas id="src-count"></canvas></div></x-ins.panel>
    </div>

    <x-ins.panel :flush="true" title="By source">
        <div class="ins-table-wrap">
            <table class="ins-table" id="src-table">
                <thead><tr><th>Source</th><th class="text-end">Leads</th><th class="text-end">Open</th><th class="text-end">Won</th><th class="text-end">Lost</th><th class="text-end">Conversion</th>
                    <th class="text-end">Pipeline</th><th class="text-end">Weighted</th><th class="text-end">Quoted</th><th class="text-end">Won value</th><th class="text-end">Avg deal</th><th class="text-end">Margin</th></tr></thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r->source }}</td>
                        <td class="text-end">{{ $r->leads }}</td><td class="text-end">{{ $r->open }}</td>
                        <td class="text-end ins-pos">{{ $r->won ?: '—' }}</td><td class="text-end">{{ $r->lost ?: '—' }}</td>
                        <td class="text-end">{{ $r->conversion === null ? '—' : $r->conversion . '%' }}</td>
                        <td class="text-end">{{ $r->pipeline ? inr($r->pipeline) : '—' }}</td>
                        <td class="text-end os-muted">{{ $r->weighted ? inr($r->weighted) : '—' }}</td>
                        <td class="text-end">{{ $r->quoted ? inr($r->quoted) : '—' }}</td>
                        <td class="text-end fw-semibold">{{ $r->won_value ? inr($r->won_value) : '—' }}</td>
                        <td class="text-end">{{ $r->avg_deal ? inr($r->avg_deal) : '—' }}</td>
                        <td class="text-end {{ $r->margin === null ? '' : ($r->margin < 10 ? 'ins-neg' : ($r->margin < 18 ? 'ins-warn' : 'ins-pos')) }}">{{ $r->margin === null ? '—' : $r->margin . '%' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="12"><div class="ins-empty">No leads in this period.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
    <p class="ins-foot-note"><i class="fa-solid fa-circle-info"></i> Won value uses accepted quotations, or the estimated value of leads converted to clients. Margin is selling value minus loaded estimate cost on quotations sent or accepted. Weighted pipeline = estimated value × probability.</p>
</x-ins.page>
@endsection

@push('scripts')
<script>
Insights.chart('src-value', @json($rows->pluck('source')), [
    {label: 'Won value', data: @json($rows->pluck('won_value')), color: '#16a34a'},
    {label: 'Open pipeline', data: @json($rows->pluck('pipeline')), soft: true}
], {horizontal: true});
Insights.chart('src-count', @json($rows->pluck('source')), [
    {label: 'Won', data: @json($rows->pluck('won')), stack: 's', color: '#16a34a'},
    {label: 'Open', data: @json($rows->pluck('open')), stack: 's', color: '#0ea5e9'},
    {label: 'Lost', data: @json($rows->pluck('lost')), stack: 's', color: '#9ca3af'}
], {horizontal: true, money: false, stacked: true});
</script>
@endpush
