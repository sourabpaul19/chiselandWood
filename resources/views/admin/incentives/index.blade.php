@extends('layouts.admin')
@section('title', 'Incentives')

@section('content')
@php
    $u = auth()->user();
    $labels = ['base_rate_pct' => 'Base rate % of order value', 'margin_floor_pct' => 'No incentive below margin %', 'max_factor' => 'Max score per factor', 'cap_multiplier' => 'Cap (x target)',
        'no_billing_score' => 'Score when nothing billed yet', 'target_amount' => 'Quarterly amount at 100%', 'gate_score' => 'Nothing below score', 'overdue_snag_penalty' => 'Penalty per overdue snag',
        'dispute_penalty' => 'Penalty per disputed bill', 'incident_penalty' => 'Penalty per safety incident', 'collection_pct' => 'Collection target %', 'margin_pct' => 'Margin target %', 'qc_pass_pct' => 'QC first-time pass target %'];
    $fields = function (array $cfg, string $prefix = 'config') use (&$fields, $labels) {
        $html = '';
        foreach ($cfg as $k => $v) {
            $name = $prefix . '[' . $k . ']';
            if (is_array($v)) {
                $html .= '<div class="col-12 os-muted mt-2" style="font-size:12px;text-transform:uppercase;letter-spacing:.04em">' . e(str_replace('_', ' ', $k)) . '</div>' . $fields($v, $name);
            } else {
                $html .= '<div class="col-6 col-md-4"><label class="form-label mb-0" style="font-size:12px">' . e($labels[$k] ?? ucfirst(str_replace('_', ' ', $k))) . '</label><input type="number" step="any" name="' . e($name) . '" value="' . e($v) . '" class="form-control form-control-sm"></div>';
            }
        }

        return $html;
    };
@endphp
<x-ins.page title="Incentives" eyebrow="People" :printable="true"
            subtitle="Quarterly incentives that weigh collection, margin, quality and client outcomes - not just order value. Approved awards are paid with the next salary.">
    <x-slot:actions>
        <form method="GET" class="m-0"><select name="period_date" class="form-select" onchange="this.form.submit()">@foreach($periods as [$l, $f, $t])<option value="{{ $f->toDateString() }}" @selected($l === $period)>{{ $l }} · {{ $f->format('M') }}-{{ $t->format('M Y') }}</option>@endforeach</select></form>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @include('admin.hr._nav', ['active' => 'incentives.index'])
    @if($to->isFuture())<div class="alert alert-info py-2">{{ $period }} runs to {{ $to->format('d M Y') }} - figures are provisional and can be approved after the quarter closes.</div>@endif

    <x-ins.panel :title="'Awards · ' . $period" :flush="true">
        <table class="ins-table">
            <thead><tr><th>Employee</th><th>Plan</th><th class="text-end">Base</th><th class="text-end">Score</th><th class="text-end">Incentive</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($awards as $a)
                <tr><td class="fw-semibold">{{ $a->staff->name() }}<div class="os-muted fw-normal">{{ $a->staff->designation }}</div></td><td>{{ $a->plan->name }}</td>
                    <td class="text-end">{{ inr($a->base_amount) }}</td>
                    <td class="text-end"><span class="os-pill is-{{ $a->score >= 1 ? 'pos' : ($a->score >= 0.7 ? 'warn' : 'neg') }}">{{ round($a->score * 100) }}%</span></td>
                    <td class="text-end fw-bold">{{ inr($a->amount) }}</td>
                    <td><span class="os-pill is-{{ \App\Models\IncentiveAward::TONES[$a->status] }}">{{ \App\Models\IncentiveAward::STATUSES[$a->status] }}</span>@if($a->approver)<div class="os-muted" style="font-size:11px">{{ $a->approver->name }}</div>@endif</td>
                    <td class="text-end"><a href="{{ route('admin.incentives.show', $a) }}" class="ins-btn">Breakdown</a></td></tr>
            @empty
                <tr><td colspan="7"><div class="ins-empty">Nothing calculated for {{ $period }} yet.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </x-ins.panel>

    <div class="ins-grid ins-g-2" style="align-items:start">
        @foreach($plans as $plan)
            <x-ins.panel :title="$plan->name" :sub="($plan->is_active ? 'Active' : 'Off') . ' · weights must add up to 1'">
                @if($u->hasPermission('incentives.create'))
                    <x-slot:head><form method="POST" action="{{ route('admin.incentives.calculate', $plan) }}" class="m-0">@csrf<input type="hidden" name="period_date" value="{{ $from->toDateString() }}"><button class="ins-btn ins-btn-primary"><i class="fa-solid fa-calculator"></i> Calculate {{ $period }}</button></form></x-slot:head>
                @endif
                <details><summary class="os-muted" style="cursor:pointer">Rules</summary>
                    <form method="POST" action="{{ route('admin.incentives.plan.update', $plan) }}">@csrf @method('PUT')
                        <fieldset @disabled(!$u->hasPermission('incentives.edit'))>
                            <div class="row g-2 mt-1">{!! $fields($plan->config) !!}</div>
                            <label class="form-check mt-2"><input type="checkbox" name="is_active" value="1" class="form-check-input" @checked($plan->is_active)> Active</label>
                            @if($u->hasPermission('incentives.edit'))<button class="ins-btn mt-2">Save rules</button>@endif
                        </fieldset>
                    </form>
                </details>
            </x-ins.panel>
        @endforeach
    </div>

    @if($history->isNotEmpty())
        <x-ins.panel title="Earlier quarters" :flush="true">
            <table class="ins-table"><tbody>
            @foreach($history as $a)
                <tr><td>{{ $a->period }}</td><td>{{ $a->staff->name() }}</td><td>{{ $a->plan->name }}</td><td class="text-end">{{ round($a->score * 100) }}%</td><td class="text-end fw-semibold">{{ inr($a->amount) }}</td>
                    <td><span class="os-pill is-{{ \App\Models\IncentiveAward::TONES[$a->status] }}">{{ $a->status }}</span></td><td class="text-end"><a href="{{ route('admin.incentives.show', $a) }}">view</a></td></tr>
            @endforeach
            </tbody></table>
        </x-ins.panel>
    @endif
</x-ins.page>
@endsection
