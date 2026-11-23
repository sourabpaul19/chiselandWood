@extends('layouts.admin')
@section('title', 'Contractor statement')

@section('content')
<x-ins.page title="Contractor statement" eyebrow="Reports · Supply chain" :period="$period" export="ctr-stmt"
            subtitle="Per contractor: work orders, RA bills certified, retention held, TDS deducted, what we paid and what is still due.">
    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Work-order value" :value="inr_short($rows->sum('wo_value'))" icon="fa-file-contract" tone="hero"><span>{{ $rows->sum('work_orders') }} work orders · {{ $rows->count() }} contractors</span></x-ins.kpi>
        <x-ins.kpi label="Certified in period" :value="inr_short($rows->sum('certified'))" icon="fa-stamp" tone="info"><span>{{ $rows->sum('ra_count') }} RA bills</span></x-ins.kpi>
        <x-ins.kpi label="Retention held" :value="inr_short($rows->sum('retention'))" icon="fa-lock" tone="warn"><span>released at handover</span></x-ins.kpi>
        <x-ins.kpi label="Due to contractors" :value="inr_short($rows->sum('due'))" icon="fa-hourglass-half" :tone="$rows->sum('due') > 0.5 ? 'warn' : 'pos'"><span>{{ $rows->sum('pending') }} RA bills still in approval</span></x-ins.kpi>
    </div>
    <x-ins.panel :flush="true">
        <div class="ins-table-wrap"><table class="ins-table" id="ctr-stmt">
            <thead><tr><th>Contractor</th><th class="text-end">Work orders</th><th class="text-end">WO value</th><th class="text-end">Billed to date</th><th class="text-end">Certified (period)</th><th class="text-end">Retention held</th><th class="text-end">TDS (period)</th><th class="text-end">Paid (period)</th><th class="text-end">Due now</th></tr></thead>
            <tbody>
            @forelse($rows as $c)
                <tr>
                    <td><a href="{{ route('admin.work-orders.index', ['vendor' => $c->id]) }}" class="fw-semibold">{{ $c->name }}</a><div class="os-muted">{{ $c->code }}{{ $c->trade ? ' · ' . $c->trade : '' }}</div></td>
                    <td class="text-end">{{ $c->work_orders }}</td><td class="text-end">{{ inr($c->wo_value) }}</td>
                    <td class="text-end">{{ $c->progress !== null ? $c->progress . '%' : '—' }}</td>
                    <td class="text-end">{{ inr($c->certified) }}<div class="os-muted small">{{ $c->ra_count }} RA</div></td>
                    <td class="text-end">{{ inr($c->retention) }}</td><td class="text-end">{{ inr($c->tds) }}</td><td class="text-end">{{ inr($c->paid) }}</td>
                    <td class="text-end fw-semibold {{ $c->due > 0.5 ? 'ins-warn' : 'os-muted' }}">{{ inr($c->due) }}@if($c->pending)<div class="os-muted small">{{ $c->pending }} in approval</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="9"><div class="ins-empty">No contractor work orders yet.</div></td></tr>
            @endforelse
            </tbody>
        </table></div>
    </x-ins.panel>
    <p class="os-muted small">Billed to date = RA bills raised as a share of the work-order value. Due now = RA bills booked by accounts, less payments.</p>
</x-ins.page>
@endsection
