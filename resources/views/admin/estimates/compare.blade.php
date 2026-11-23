@extends('layouts.admin')
@section('title', 'Compare ' . $estimate->estimate_no)

@section('content')
@php
    $tone = ['added' => 'pos', 'removed' => 'neg', 'changed' => 'warn', 'same' => 'muted'];
    $changed = collect($rows)->where('state', '!=', 'same');
@endphp
<x-ins.page :title="'Compare V' . $a->version_no . ' → V' . $b->version_no" eyebrow="Estimates & BOQ" :printable="true" export="cmp-table"
            :subtitle="$estimate->estimate_no . ' · ' . $estimate->title">
    <x-slot:actions>
        <a href="{{ route('admin.estimates.show', $estimate) }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Estimate</a>
        <form method="GET" class="d-flex gap-2 align-items-center m-0">
            <select name="a" class="form-select form-select-sm">@foreach($versions as $v)<option value="{{ $v->version_no }}" @selected($v->id === $a->id)>V{{ $v->version_no }}</option>@endforeach</select>
            <i class="fa-solid fa-arrow-right os-muted"></i>
            <select name="b" class="form-select form-select-sm">@foreach($versions as $v)<option value="{{ $v->version_no }}" @selected($v->id === $b->id)>V{{ $v->version_no }}</option>@endforeach</select>
            <button class="ins-btn">Compare</button>
        </form>
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi :label="'V' . $a->version_no . ' selling'" :value="inr_short($totals['before'])" icon="fa-clock-rotate-left"><span>{{ $a->created_at->format('d M Y') }} · {{ $a->creator?->name }}</span></x-ins.kpi>
        <x-ins.kpi :label="'V' . $b->version_no . ' selling'" :value="inr_short($totals['after'])" icon="fa-code-branch" tone="hero"><span>{{ $b->created_at->format('d M Y') }} · {{ $b->creator?->name }}</span></x-ins.kpi>
        <x-ins.kpi label="Change" :value="($totals['change'] >= 0 ? '+' : '−') . inr_short(abs($totals['change']))" icon="fa-right-left"
                   :tone="$totals['change'] > 0 ? 'pos' : ($totals['change'] < 0 ? 'neg' : null)">
            <span>{{ $totals['before'] > 0 ? sprintf('%+.1f%%', $totals['change'] / $totals['before'] * 100) : '' }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Lines changed" :value="$changed->count()" icon="fa-list-check">
            <span>{{ $changed->where('state', 'added')->count() }} added · {{ $changed->where('state', 'removed')->count() }} removed</span>
        </x-ins.kpi>
    </div>

    @if($b->reason)<div class="ins-note mb-3"><b>Reason for V{{ $b->version_no }}:</b> {{ $b->reason }}</div>@endif

    <x-ins.panel :flush="true">
        <x-slot:head><label class="form-check mb-0 no-print"><input type="checkbox" class="form-check-input" id="only-changed" checked> Only show changes</label></x-slot:head>
        <div class="ins-table-wrap">
            <table class="ins-table" id="cmp-table">
                <thead><tr><th>Item</th><th class="text-end">Qty V{{ $a->version_no }}</th><th class="text-end">Qty V{{ $b->version_no }}</th>
                    <th class="text-end">Rate V{{ $a->version_no }}</th><th class="text-end">Rate V{{ $b->version_no }}</th>
                    <th class="text-end">Value V{{ $a->version_no }}</th><th class="text-end">Value V{{ $b->version_no }}</th><th class="text-end">Change</th><th></th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    <tr class="cmp-{{ $r['state'] }}" @if($r['state'] === 'same') style="display:none" @endif>
                        <td><b>{{ $r['item']->name }}</b><div class="os-muted">{{ $r['item']->wbs_code }} {{ $r['item']->wbs_name }}</div></td>
                        <td class="text-end">{{ $r['before'] ? rtrim(rtrim(number_format($r['before']->quantity, 3), '0'), '.') . ' ' . $r['before']->uom : '—' }}</td>
                        <td class="text-end">{{ $r['after'] ? rtrim(rtrim(number_format($r['after']->quantity, 3), '0'), '.') . ' ' . $r['after']->uom : '—' }}</td>
                        <td class="text-end">{{ $r['before'] ? inr($r['before']->selling_rate) : '—' }}</td>
                        <td class="text-end">{{ $r['after'] ? inr($r['after']->selling_rate) : '—' }}</td>
                        <td class="text-end">{{ $r['before'] ? inr($r['before']->selling_amount) : '—' }}</td>
                        <td class="text-end">{{ $r['after'] ? inr($r['after']->selling_amount) : '—' }}</td>
                        <td class="text-end fw-semibold {{ $r['change'] > 0 ? 'ins-pos' : ($r['change'] < 0 ? 'ins-neg' : '') }}">{{ abs($r['change']) >= 0.01 ? ($r['change'] > 0 ? '+' : '−') . inr(abs($r['change'])) : '—' }}</td>
                        <td><span class="os-pill is-{{ $tone[$r['state']] }}">{{ ucfirst($r['state']) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr class="fw-semibold"><td colspan="5" class="text-end">Total</td><td class="text-end">{{ inr($totals['before']) }}</td><td class="text-end">{{ inr($totals['after']) }}</td>
                    <td class="text-end {{ $totals['change'] > 0 ? 'ins-pos' : ($totals['change'] < 0 ? 'ins-neg' : '') }}">{{ ($totals['change'] >= 0 ? '+' : '−') . inr(abs($totals['change'])) }}</td><td></td></tr></tfoot>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
document.getElementById('only-changed').addEventListener('change', function () {
    var only = this.checked;
    document.querySelectorAll('.cmp-same').forEach(function (tr) { tr.style.display = only ? 'none' : ''; });
});
</script>
@endpush
