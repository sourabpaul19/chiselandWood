@extends('layouts.admin')
@section('title', 'Experience centre')

@section('content')
@php
    $u = auth()->user();
    $stages = \App\Models\WalkIn::STAGES;
    $sources = \App\Models\WalkIn::SOURCES;
    $funnelTop = max(1, $m['funnel']->first() ?? 1);
@endphp
<x-ins.page title="Experience centre" eyebrow="Retail" :printable="true"
            subtitle="Walk-ins to installation: footfall, conversion, ticket size, what sells and who sells it.">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 m-0 align-items-center">
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control"><span class="os-muted">to</span>
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control"><button class="ins-btn">Go</button>
        </form>
        @if($u->hasPermission('retail.create'))
            <a href="{{ route('admin.retail.walk-ins') }}#new" class="ins-btn"><i class="fa-solid fa-person-walking"></i> Walk-in</a>
            <a href="{{ route('admin.retail.pos') }}" class="ins-btn ins-btn-primary"><i class="fa-solid fa-cash-register"></i> New sale</a>
        @endif
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Walk-ins" :value="$m['walk_ins']" icon="fa-person-walking" tone="hero" :href="route('admin.retail.walk-ins')"><span>{{ $m['lost'] }} lost · {{ $m['converted'] }} ordered</span></x-ins.kpi>
        <x-ins.kpi label="Conversion" :value="$m['conversion'] !== null ? $m['conversion'] . '%' : '—'" icon="fa-filter" :tone="($m['conversion'] ?? 0) >= 25 ? 'pos' : 'warn'"><span>walk-ins that placed an order</span></x-ins.kpi>
        <x-ins.kpi label="Average ticket" :value="inr_short($m['avg_ticket'])" icon="fa-receipt" tone="info"><span>counter sales incl. GST</span></x-ins.kpi>
        <x-ins.kpi label="Retail sales" :value="inr_short($m['sales'])" icon="fa-indian-rupee-sign" tone="pos" :href="route('admin.retail.orders')"><span>before GST{{ $m['margin'] !== null ? ' · ' . $m['margin'] . '% gross margin' : '' }}</span></x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-main" style="align-items:start">
        <x-ins.panel title="Walk-in funnel" sub="How far each visitor got">
            @foreach($m['funnel'] as $stage => $n)
                <div class="d-flex align-items-center gap-2 mb-1" style="font-size:13px">
                    <div style="width:150px" class="text-nowrap">{{ $stages[$stage] }}</div>
                    <div class="flex-grow-1" style="background:var(--ins-line);border-radius:4px;height:18px">
                        <div style="width:{{ round($n / $funnelTop * 100) }}%;background:var(--ins-brand,#8a5a3b);height:18px;border-radius:4px"></div>
                    </div>
                    <div style="width:70px" class="text-end fw-semibold">{{ $n }} <span class="os-muted fw-normal">{{ round($n / $funnelTop * 100) }}%</span></div>
                </div>
            @endforeach
        </x-ins.panel>
        <x-ins.panel title="Sales by channel" sub="Before GST">
            <canvas id="chChannel" height="180"></canvas>
        </x-ins.panel>
    </div>

    <div class="ins-grid ins-g-3" style="align-items:start">
        <x-ins.panel title="Top categories" sub="Counter sales" :flush="true">
            <table class="ins-table"><tbody>
                @forelse(array_slice($m['categories'], 0, 8, true) as $c => $v)<tr><td>{{ $c }}</td><td class="text-end fw-semibold">{{ inr($v) }}</td></tr>
                @empty<tr><td><div class="ins-empty">No counter sales in this period.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Referral source" sub="Visits → orders" :flush="true">
            <table class="ins-table"><tbody>
                @forelse($m['sources'] as $s => $v)<tr><td>{{ $sources[$s] ?? $s }}</td><td class="text-end">{{ $v['visits'] }} → <b>{{ $v['converted'] }}</b></td><td class="text-end os-muted">{{ round($v['converted'] / max(1, $v['visits']) * 100) }}%</td></tr>
                @empty<tr><td><div class="ins-empty">No walk-ins yet.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Salespeople" sub="Visits · orders · counter sales" :flush="true">
            <table class="ins-table"><tbody>
                @forelse($m['salespeople'] as $n => $v)<tr><td>{{ $n }}</td><td class="text-end">{{ $v['visits'] }} · {{ $v['converted'] }}</td><td class="text-end fw-semibold">{{ inr_short($v['sales']) }}</td></tr>
                @empty<tr><td><div class="ins-empty">—</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
    </div>

    <div class="ins-grid ins-g-2" style="align-items:start">
        <x-ins.panel title="Follow-ups due" sub="Today, overdue or in the next 2 days" :link="route('admin.retail.walk-ins')" :flush="true">
            <table class="ins-table"><tbody>
                @forelse($followUps as $w)
                    <tr><td><b>{{ $w->name }}</b> <span class="os-muted">{{ $w->visit_no }} · {{ $w->phone }}</span><div class="os-muted">{{ $stages[$w->stage] }}{{ $w->salesperson ? ' · ' . $w->salesperson->name : '' }}</div></td>
                        <td class="text-end {{ $w->next_follow_up->isPast() && !$w->next_follow_up->isToday() ? 'ins-neg fw-semibold' : '' }}">{{ $w->next_follow_up->isToday() ? 'Today' : $w->next_follow_up->format('d M') }}</td></tr>
                @empty<tr><td><div class="ins-empty">No follow-ups due.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
        <x-ins.panel title="Confirmed, waiting to dispatch" :link="route('admin.retail.orders', ['status' => 'confirmed'])" :flush="true">
            <table class="ins-table"><tbody>
                @forelse($toDispatch as $o)
                    <tr><td><a href="{{ route('admin.retail.orders.show', $o) }}" class="fw-semibold">{{ $o->order_no }}</a> {{ $o->customer_name }}<div class="os-muted">{{ \App\Models\RetailOrder::CHANNELS[$o->channel] }} · {{ $o->order_date->format('d M') }}</div></td>
                        <td class="text-end fw-semibold">{{ inr($o->grand_total) }}</td></tr>
                @empty<tr><td><div class="ins-empty">Nothing waiting.</div></td></tr>@endforelse
            </tbody></table>
        </x-ins.panel>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const d = {!! json_encode($m['by_channel']) !!};
    const names = {!! json_encode(\App\Models\RetailOrder::CHANNELS) !!};
    if (window.Insights && Object.keys(d).length) {
        Insights.donut('chChannel', Object.keys(d).map(k => names[k] || k), Object.values(d));
    }
});
</script>
@endpush
