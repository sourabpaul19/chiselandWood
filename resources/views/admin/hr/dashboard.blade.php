@extends('layouts.admin')
@section('title', 'People')

@section('content')
<x-ins.page title="People" eyebrow="HR" :printable="true" subtitle="Headcount, attendance, leave and the cost and productivity of the team.">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @include('admin.hr._nav', ['active' => 'hr.dashboard'])

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Headcount" :value="$active->count()" icon="fa-users" tone="hero"><span>{{ $joiners }} joined · {{ $exits }} left this year</span></x-ins.kpi>
        <x-ins.kpi label="Attendance this month" :value="$attendancePct !== null ? $attendancePct . '%' : '—'" icon="fa-calendar-check" :tone="$attendancePct !== null && $attendancePct < 90 ? 'warn' : 'pos'">
            <span>{{ $onLeaveToday->count() }} on leave today · {{ round($siteManDays) }} site man-days</span></x-ins.kpi>
        <x-ins.kpi label="Revenue per head" :value="inr_short($revenuePerHead)" icon="fa-chart-line" tone="info"><span>annualised, this financial year</span></x-ins.kpi>
        <x-ins.kpi label="People cost / revenue" :value="$payrollPct !== null ? $payrollPct . '%' : '—'" icon="fa-scale-balanced" :tone="$payrollPct !== null && $payrollPct > 35 ? 'warn' : 'pos'"><span>payroll cost to company this year</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Payroll cost" sub="Cost to company by month (salary + incentives + employer PF / ESI)">
            <div class="ins-chart" style="height:220px"><canvas id="pay-chart"></canvas></div>
        </x-ins.panel>
        <x-ins.panel title="By department" :flush="true">
            <table class="ins-table"><tbody>
            @foreach($byDept as $d => $n)<tr><td>{{ $d }}</td><td class="text-end fw-semibold">{{ $n }}</td></tr>@endforeach
            </tbody></table>
        </x-ins.panel>
    </div>

    <div class="ins-grid ins-g-3" style="align-items:start">
        <x-ins.panel title="Leave waiting for a decision" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($pendingLeave as $l)
                <tr><td><b>{{ $l->staff->name() }}</b><div class="os-muted">{{ $l->type->name }} · {{ $l->from_date->format('d M') }}{{ $l->days > 1 ? ' - ' . $l->to_date->format('d M') : '' }} · {{ (float) $l->days }}d</div></td>
                    <td class="text-end"><a href="{{ route('admin.hr.leave') }}" class="ins-btn">Review</a></td></tr>
            @empty
                <tr><td><div class="ins-empty">Nothing pending.</div></td></tr>
            @endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="On leave today" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($onLeaveToday as $l)<tr><td>{{ $l->staff->name() }}</td><td class="os-muted">{{ $l->type->name }} till {{ $l->to_date->format('d M') }}</td></tr>
            @empty<tr><td><div class="ins-empty">Everyone is in.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Coming holidays" :flush="true">
            <table class="ins-table"><tbody>
            @forelse($upcoming as $h)<tr><td>{{ $h->name }}{{ $h->optional ? ' (optional)' : '' }}</td><td class="text-end os-muted">{{ $h->holiday_date->format('D, d M') }}</td></tr>
            @empty<tr><td><div class="ins-empty">None set.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var r = {!! json_encode($runs->map(fn ($x) => ['label' => $x->monthStart()->format('M y'), 'cost' => (float) $x->employer_cost, 'net' => (float) $x->net_pay])->values()) !!};
    Insights.chart('pay-chart', r.map(function (x) { return x.label; }), [
        { label: 'Cost to company', data: r.map(function (x) { return x.cost; }), color: Insights.colors.brand },
        { label: 'Net paid', type: 'line', data: r.map(function (x) { return x.net; }), color: Insights.colors.teal, points: true }
    ]);
})();
</script>
@endpush
