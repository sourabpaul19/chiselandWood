@extends('layouts.admin')
@section('title', 'Balance sheet')

@section('content')
@php
    $equity = $retained + $capital;
    $share = fn ($v) => $totalAssets != 0 ? number_format($v / $totalAssets * 100, 1) . '%' : '';
@endphp
<x-ins.page title="Balance sheet" :subtitle="'What the business owns and owes as of ' . $asOf->format('d F Y') . '.'" export="bs-table">
    <x-slot:actions>
        <form method="GET" class="d-flex gap-2 align-items-center no-print">
            <label class="ins-period-label" for="as_of">As of</label>
            <input type="date" id="as_of" name="as_of" value="{{ $asOf->toDateString() }}" class="ins-btn" style="font-weight:500">
            <button class="ins-btn ins-btn-primary">Apply</button>
        </form>
    </x-slot:actions>

    <div class="ins-note is-warn"><i class="fa-solid fa-triangle-exclamation"></i>
        <div><strong>Management view, not audited accounts.</strong> The system doesn't record payments to material suppliers, owner capital, or loans.
            So all goods received are shown as owed to suppliers, and owner funds appear as a balancing figure. Use it to track direction, and confirm with your accountant before filing.</div>
    </div>

    <div class="ins-grid ins-g-3">
        <x-ins.kpi label="Total assets" :value="inr($totalAssets)" icon="fa-building-columns" tone="hero" />
        <x-ins.kpi label="Total liabilities" :value="inr($liabilities)" icon="fa-file-invoice-dollar" tone="warn">
            <span>{{ $share($liabilities) }} of assets</span>
        </x-ins.kpi>
        <x-ins.kpi label="Owner's equity" :value="inr($equity)" icon="fa-user-tie" :tone="$equity >= 0 ? 'pos' : 'neg'">
            <span>Assets − liabilities</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-2">
        <x-ins.panel title="Assets" flush>
            <table class="ins-statement">
                <tr><td>Cash position <span class="note">{{ inr($received) }} received − {{ inr($spent) }} expenses</span></td><td class="pct">{{ $share($cash) }}</td><td class="{{ $cash < 0 ? 'ins-neg' : '' }}">{{ inr($cash, 2) }}</td></tr>
                <tr><td>Inventory <span class="note">At FIFO cost</span></td><td class="pct">{{ $share($inventory) }}</td><td>{{ inr($inventory, 2) }}</td></tr>
                <tr><td>Accounts receivable <span class="note">Unpaid client invoices</span></td><td class="pct">{{ $share($receivable) }}</td><td>{{ inr($receivable, 2) }}</td></tr>
                <tr class="is-total"><td>Total assets</td><td class="pct">100%</td><td>{{ inr($totalAssets, 2) }}</td></tr>
            </table>
        </x-ins.panel>

        <x-ins.panel title="Liabilities & equity" flush>
            <table class="ins-statement">
                <tr><td>Supplier payables <span class="note">Goods received, payments not recorded</span></td><td class="pct">{{ $share($payables) }}</td><td>{{ inr($payables, 2) }}</td></tr>
                <tr><td>GST payable <span class="note">Output tax − input tax credit</span></td><td class="pct">{{ $share($gstPayable) }}</td><td>{{ inr($gstPayable, 2) }}</td></tr>
                <tr class="is-sub"><td>Total liabilities</td><td class="pct">{{ $share($liabilities) }}</td><td>{{ inr($liabilities, 2) }}</td></tr>
                <tr><td>Retained earnings <span class="note">Net profit to date</span></td><td class="pct">{{ $share($retained) }}</td><td class="{{ $retained < 0 ? 'ins-neg' : '' }}">{{ inr($retained, 2) }}</td></tr>
                <tr><td>Owner funds / unreconciled <span class="note">Balancing figure</span></td><td class="pct">{{ $share($capital) }}</td><td>{{ inr($capital, 2) }}</td></tr>
                <tr class="is-total"><td>Total liabilities & equity</td><td class="pct">100%</td><td>{{ inr($liabilities + $equity, 2) }}</td></tr>
            </table>
        </x-ins.panel>
    </div>

    <x-ins.panel title="Composition" sub="How assets are funded">
        <div class="ins-chart is-sm"><canvas id="bsChart" role="img" aria-label="Assets versus liabilities and equity"></canvas></div>
    </x-ins.panel>

    {{-- Flat table for CSV export --}}
    <table id="bs-table" data-export="balance-sheet" hidden>
        <tr><th>Section</th><th>Line</th><th>Amount</th></tr>
        <tr><td>Assets</td><td>Cash position</td><td data-value="{{ round($cash, 2) }}"></td></tr>
        <tr><td>Assets</td><td>Inventory</td><td data-value="{{ round($inventory, 2) }}"></td></tr>
        <tr><td>Assets</td><td>Accounts receivable</td><td data-value="{{ round($receivable, 2) }}"></td></tr>
        <tr><td>Assets</td><td>Total assets</td><td data-value="{{ round($totalAssets, 2) }}"></td></tr>
        <tr><td>Liabilities</td><td>Supplier payables</td><td data-value="{{ round($payables, 2) }}"></td></tr>
        <tr><td>Liabilities</td><td>GST payable</td><td data-value="{{ round($gstPayable, 2) }}"></td></tr>
        <tr><td>Equity</td><td>Retained earnings</td><td data-value="{{ round($retained, 2) }}"></td></tr>
        <tr><td>Equity</td><td>Owner funds / unreconciled</td><td data-value="{{ round($capital, 2) }}"></td></tr>
    </table>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var C = Insights.colors;
    Insights.chart('bsChart', ['Assets', 'Liabilities & equity'], [
        { label: 'Cash', data: [{{ max($cash, 0) }}, 0], color: C.teal, stack: 's' },
        { label: 'Inventory', data: [{{ $inventory }}, 0], color: C.brand, stack: 's' },
        { label: 'Receivables', data: [{{ $receivable }}, 0], color: C.amber, stack: 's' },
        { label: 'Supplier payables', data: [0, {{ $payables }}], color: C.plum, stack: 's' },
        { label: 'GST payable', data: [0, {{ max($gstPayable, 0) }}], color: C.blue, stack: 's' },
        { label: 'Equity', data: [0, {{ max($equity, 0) }}], color: C.sage, stack: 's' }
    ], { horizontal: true, stacked: true, barMax: 40 });
})();
</script>
@endpush
