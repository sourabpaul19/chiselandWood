@extends(\App\Support\SiteAccess::layout())
@section('title', 'Incentive · ' . $a->period)

@section('content')
@php
    $b = $a->breakdown ?? [];
    $self = $self ?? false;
    $u = auth()->user();
    $tone = fn ($s) => $s >= 1 ? 'pos' : ($s >= 0.7 ? 'warn' : 'neg');
@endphp
<x-ins.page :title="$a->plan->name . ' · ' . $a->period" :eyebrow="$a->staff->name()" :printable="true"
            :subtitle="$a->period_from->format('d M Y') . ' - ' . $a->period_to->format('d M Y') . ' · ' . ($b['rule'] ?? '')">
    <x-slot:actions>
        <span class="os-pill is-{{ \App\Models\IncentiveAward::TONES[$a->status] }}">{{ \App\Models\IncentiveAward::STATUSES[$a->status] }}</span>
        <a href="{{ $self ? route('me.index') : route('admin.incentives.index', ['period_date' => $a->period_from->toDateString()]) }}" class="ins-btn">Back</a>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="ins-grid ins-g-3">
        <x-ins.kpi :label="($b['kind'] ?? '') === 'sales' ? 'Base (rate x order value)' : 'Target at 100%'" :value="inr($a->base_amount)" icon="fa-bullseye" />
        <x-ins.kpi label="Score" :value="round($a->score * 100) . '%'" icon="fa-gauge" :tone="$tone($a->score)" />
        <x-ins.kpi label="Incentive" :value="inr($a->amount)" icon="fa-trophy" tone="hero"><span>{{ $a->status === 'paid' ? 'paid with salary' : ($a->status === 'approved' ? 'in the next payroll' : 'not yet approved') }}</span></x-ins.kpi>
    </div>
    @if(!empty($b['note']))<div class="alert alert-warning">{{ $b['note'] }}</div>@endif

    @if(($b['kind'] ?? '') === 'sales')
        @foreach($b['contracts'] ?? [] as $c)
            <x-ins.panel :title="$c['contract'] . ' · ' . ($c['project'] ?? '')" :sub="'Order ' . inr($c['value']) . ' · base ' . inr($c['base']) . ' · score ' . round($c['score'] * 100) . '% → ' . inr($c['amount'])" :flush="true">
                <table class="ins-table"><thead><tr><th>Factor</th><th>Result</th><th>Target</th><th class="text-end">Score</th><th class="text-end">Weight</th><th class="text-end">Points</th></tr></thead><tbody>
                @foreach($c['factors'] as $f)
                    <tr><td class="fw-semibold">{{ $f['label'] }}</td><td>{{ $f['value'] }}</td><td class="os-muted">{{ $f['target'] }}</td>
                        <td class="text-end"><span class="os-pill is-{{ $tone($f['score']) }}">{{ round($f['score'] * 100) }}%</span></td><td class="text-end">{{ round($f['weight'] * 100) }}%</td><td class="text-end">{{ round($f['points'] * 100) }}</td></tr>
                @endforeach
                </tbody></table>
                @if($c['note'])<div class="p-2 ins-neg">{{ $c['note'] }}</div>@endif
            </x-ins.panel>
        @endforeach
    @else
        <x-ins.panel title="Score" :flush="true">
            <table class="ins-table"><thead><tr><th>Factor</th><th class="text-end">Score</th><th class="text-end">Weight</th><th class="text-end">Points</th></tr></thead><tbody>
            @foreach($b['factors'] ?? [] as $f)
                <tr><td class="fw-semibold">{{ $f['label'] }}</td><td class="text-end"><span class="os-pill is-{{ $tone($f['score']) }}">{{ round($f['score'] * 100) }}%</span></td>
                    <td class="text-end">{{ round($f['weight'] * 100) }}%</td><td class="text-end">{{ round($f['points'] * 100) }}</td></tr>
            @endforeach
            </tbody><tfoot><tr><th>Total</th><th></th><th></th><th class="text-end">{{ round($a->score * 100) }}</th></tr></tfoot></table>
        </x-ins.panel>
        @foreach($b['projects'] ?? [] as $p)
            <x-ins.panel :title="$p['project']" :sub="'Weighted by contract value ' . inr($p['weight'])" :flush="true">
                <table class="ins-table"><tbody>
                @foreach($p['factors'] as $f)
                    <tr><td class="fw-semibold" style="width:180px">{{ $f['label'] }}</td><td>{{ $f['value'] }}</td><td class="os-muted">target {{ $f['target'] }}</td>
                        <td class="text-end"><span class="os-pill is-{{ $tone($f['score']) }}">{{ round($f['score'] * 100) }}%</span></td></tr>
                @endforeach
                </tbody></table>
            </x-ins.panel>
        @endforeach
    @endif

    @if(!$self && $a->status === 'calculated' && $u->hasPermission('incentives.approve') && $a->staff->user_id !== $u->id)
        <x-ins.panel title="Decision">
            <form method="POST" action="{{ route('admin.incentives.decide', $a) }}" class="d-flex gap-2 flex-wrap">@csrf
                <input name="note" class="form-control" style="max-width:360px" placeholder="Note (needed to reject)">
                <button name="decision" value="approved" class="ins-btn ins-btn-primary" @disabled($a->period_to->isFuture())>Approve {{ inr($a->amount) }}</button>
                <button name="decision" value="rejected" class="ins-btn os-btn-danger">Do not pay</button>
            </form>
            @if($a->period_to->isFuture())<div class="os-muted mt-1">The quarter ends {{ $a->period_to->format('d M Y') }} - approve after that.</div>@endif
        </x-ins.panel>
    @elseif($a->note)
        <div class="os-step-comment">{{ $a->approver?->name }}: {{ $a->note }}</div>
    @endif
</x-ins.page>
@endsection
