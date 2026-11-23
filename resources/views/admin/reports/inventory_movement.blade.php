@extends('layouts.admin')
@section('title', 'Stock movement · ' . $item->name)

@section('content')
@php
    $fmtQty = fn ($q) => rtrim(rtrim(number_format($q, 2), '0'), '.');
    $refLabels = ['opening' => 'Opening stock', 'goods_receipt' => 'Goods received', 'invoice' => 'Sale', 'credit_note' => 'Customer return',
                  'credit_note_cancel' => 'Return cancelled', 'invoice_update' => 'Invoice edited', 'credit_note_reversal' => 'Return reversed'];
@endphp
<x-ins.page :title="$item->name" eyebrow="Reports · Stock movement" export="mv-table"
            :subtitle="'Every stock movement for ' . $item->sku . ', oldest first, with the running balance.'">
    <x-slot:actions>
        <a href="{{ route('admin.reports.inventory.valuation') }}" class="ins-btn"><i class="fa-solid fa-arrow-left"></i> Valuation</a>
    </x-slot:actions>

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="On hand" :value="$fmtQty($balance) . ' ' . $item->unit" icon="fa-cubes" tone="hero">
            <span>Minimum {{ $item->minimum_stock }} {{ $item->unit }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="Total received" :value="$fmtQty($in) . ' ' . $item->unit" icon="fa-arrow-down" tone="pos" />
        <x-ins.kpi label="Total issued" :value="$fmtQty($out) . ' ' . $item->unit" icon="fa-arrow-up" tone="neg" />
        <x-ins.kpi label="Stock value" :value="inr($value)" icon="fa-indian-rupee-sign" tone="info">
            <span>at FIFO cost</span>
        </x-ins.kpi>
    </div>

    @if((float) $item->stocks != (float) $balance)
        <div class="ins-note is-warn"><i class="fa-solid fa-triangle-exclamation"></i>
            <div>The item record shows {{ $fmtQty($item->stocks) }} {{ $item->unit }} but the movements add up to {{ $fmtQty($balance) }}. A movement may have been recorded without a stock log entry.</div>
        </div>
    @endif

    <x-ins.panel title="Running balance">
        <div class="ins-chart is-sm"><canvas id="mvChart" role="img" aria-label="Running stock balance"></canvas></div>
    </x-ins.panel>

    <div style="height:16px"></div>

    <x-ins.panel title="Movements" flush>
        <div class="ins-table-wrap">
            <table class="ins-table" id="mv-table" data-export="stock-movement-{{ \Illuminate\Support\Str::slug($item->sku) }}">
                <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th class="num">In</th><th class="num">Out</th><th class="num">Balance</th></tr></thead>
                <tbody>
                    @forelse($transactions as $t)
                        <tr>
                            <td class="muted">{{ \Carbon\Carbon::parse($t->created_at)->format('d M Y') }}</td>
                            <td><span class="ins-pill {{ $t->type === 'OUT' ? 'is-neg' : 'is-pos' }}">{{ $refLabels[$t->reference_type] ?? ucwords(str_replace('_', ' ', (string) $t->reference_type)) }}</span></td>
                            <td>{{ $t->note }}</td>
                            <td class="num ins-pos">{{ $t->type !== 'OUT' ? '+' . $fmtQty($t->quantity) : '' }}</td>
                            <td class="num ins-neg">{{ $t->type === 'OUT' ? '−' . $fmtQty($t->quantity) : '' }}</td>
                            <td class="num strong">{{ $fmtQty($t->running_balance) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="ins-empty"><strong>No movements recorded</strong></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ins.panel>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var t = @json($transactions);
    Insights.chart('mvChart', t.map(function (x) { return new Date(x.created_at.replace(' ', 'T')).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' }); }), [
        { label: 'Balance', type: 'line', data: t.map(function (x) { return x.running_balance; }), color: Insights.colors.brand, fill: true, points: true }
    ], { type: 'line', money: false });
})();
</script>
@endpush
