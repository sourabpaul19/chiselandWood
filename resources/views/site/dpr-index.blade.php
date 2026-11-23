@extends(\App\Support\SiteAccess::layout())
@section('title', 'Daily reports · ' . $project->name)

@section('content')
@php
    $days = collect(range(29, 0))->map(fn ($i) => today()->subDays($i));
@endphp
<x-ins.page title="Daily reports" :eyebrow="$project->name" :printable="false" subtitle="Daily progress, manpower and labour cost from the site diary.">
    <x-slot:actions><a href="{{ route('site.dpr.edit', $project) }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-plus"></i> Today's report</a></x-slot:actions>
    @include('site._nav', ['active' => 'dpr.index'])

    @if($missing->isNotEmpty())
        <div class="ins-note mb-3"><i class="fa-solid fa-triangle-exclamation"></i> <b>No report for:</b>
            @foreach($missing as $d)<a href="{{ route('site.dpr.edit', [$project, 'date' => $d->toDateString()]) }}" class="os-pill is-warn ms-1 text-decoration-none">{{ $d->format('D d M') }}</a>@endforeach</div>
    @endif

    <div class="ins-grid ins-g-2">
        <x-ins.panel title="Man-days, last 30 days"><div class="ins-chart" style="height:220px"><canvas id="md-chart"></canvas></div></x-ins.panel>
        <x-ins.panel title="By trade (all time)" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($byTrade as $t)
                <tr><td>{{ $t->trade }}</td><td class="text-end">{{ number_format($t->md, 1) }} man-days</td><td class="text-end">{{ inr($t->cost) }}</td></tr>
            @empty
                <tr><td><div class="ins-empty">No manpower recorded.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
    </div>

    <x-ins.panel :flush="true">
        <table class="ins-table">
            <thead><tr><th>Date</th><th>By</th><th>Work done</th><th class="text-end">Man-days</th><th>Photos</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($reports as $r)
                <tr>
                    <td class="text-nowrap"><a href="{{ route('site.dpr.show', [$project, $r]) }}" class="fw-semibold">{{ $r->report_date->format('D d M') }}</a></td>
                    <td>{{ $r->creator?->name }}</td>
                    <td class="os-muted">{{ \Illuminate\Support\Str::limit($r->work_completed, 90) }}</td>
                    <td class="text-end">{{ number_format($r->manDays(), 1) }}</td>
                    <td>{{ $r->photos->count() ?: '' }}</td>
                    <td><span class="os-pill is-{{ ['draft' => 'warn', 'submitted' => 'info', 'reviewed' => 'pos'][$r->status] }}">{{ ucfirst($r->status) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="ins-empty">No daily reports yet.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>
    <div class="mt-3">{{ $reports->links() }}</div>
</x-ins.page>
@endsection

@push('scripts')
<script>
Insights.chart('md-chart', @json($days->map(fn ($d) => $d->format('d M'))), [
    {label: 'Man-days', data: @json($days->map(fn ($d) => round((float) ($daily[$d->toDateString()]->md ?? 0), 1))), soft: false}
], {money: false});
</script>
@endpush
