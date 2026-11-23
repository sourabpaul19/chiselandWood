@extends('layouts.admin')
@section('title', 'GSTR-1')

@section('content')
@php
    $presets = ['last_month' => 'Last month', 'this_month' => 'This month', 'this_quarter' => 'This quarter', 'this_fy' => 'This financial year'];
    $totalTax = $summary['cgst'] + $summary['sgst'] + $summary['igst'];
@endphp
<x-ins.page title="GSTR-1 · Outward supplies" export="hsn-table" :printable="true"
            subtitle="Summary for filing GSTR-1: B2B, B2C, credit notes, HSN-wise and rate-wise. Uses invoice dates and finalised invoices only.">
    <x-slot:actions>
        <a href="{{ url('/gstr1/export?from=' . $period->from->toDateString() . '&to=' . $period->to->toDateString()) }}" class="ins-btn"><i class="fa-solid fa-file-excel"></i> GSTR-1 Excel</a>
    </x-slot:actions>

    <x-ins.period :period="$period" :presets="$presets" />

    <div class="ins-grid ins-g-4">
        <x-ins.kpi label="Taxable value" :value="inr($summary['taxable'], 2)" icon="fa-indian-rupee-sign" tone="hero">
            <span>{{ $summary['count'] }} invoices</span>
        </x-ins.kpi>
        <x-ins.kpi label="Total tax" :value="inr($totalTax, 2)" icon="fa-percent" tone="info">
            <span>CGST {{ inr_short($summary['cgst']) }} · SGST {{ inr_short($summary['sgst']) }} · IGST {{ inr_short($summary['igst']) }}</span>
        </x-ins.kpi>
        <x-ins.kpi label="B2B (registered)" :value="inr($b2bTotals['taxable'], 2)" icon="fa-building">
            <span>{{ $b2bTotals['count'] }} invoices to GSTIN holders</span>
        </x-ins.kpi>
        <x-ins.kpi label="Credit notes" :value="inr($cnTotals['taxable'], 2)" icon="fa-rotate-left" :tone="$cnTotals['count'] ? 'warn' : null">
            <span>{{ $cnTotals['count'] }} notes · tax {{ inr_short($cnTotals['tax']) }}</span>
        </x-ins.kpi>
    </div>

    <div class="ins-grid ins-g-2">
        <x-ins.panel title="B2B invoices" sub="Supplies to registered persons (Table 4)" flush>
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <thead><tr><th>Invoice</th><th>Recipient</th><th>GSTIN</th><th class="num">Taxable</th><th class="num">Tax</th></tr></thead>
                    <tbody>
                        @forelse($b2b as $inv)
                            <tr>
                                <td class="name"><a href="{{ route('admin.invoices.show', $inv->id) }}">{{ $inv->invoice_no }}</a><small>{{ \Carbon\Carbon::parse($inv->invoice_date)->format('d M Y') }}</small></td>
                                <td>{{ $inv->client->company_name ?: $inv->client->user->name ?? '' }}</td>
                                <td class="muted" style="font-family:ui-monospace,monospace;font-size:12px">{{ $inv->client->gstin }}</td>
                                <td class="num">{{ inr($inv->items->sum('taxable_amount'), 2) }}</td>
                                <td class="num">{{ inr($inv->items->sum('cgst') + $inv->items->sum('sgst') + $inv->items->sum('igst'), 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="ins-empty"><strong>No B2B invoices</strong></div></td></tr>
                        @endforelse
                    </tbody>
                    @if($b2b->isNotEmpty())
                        <tfoot><tr><td colspan="3">Total</td><td class="num">{{ inr($b2bTotals['taxable'], 2) }}</td><td class="num">{{ inr($b2bTotals['cgst'] + $b2bTotals['sgst'] + $b2bTotals['igst'], 2) }}</td></tr></tfoot>
                    @endif
                </table>
            </div>
        </x-ins.panel>

        <x-ins.panel title="B2C & credit notes" sub="Unregistered recipients (Table 7) and amendments (Table 9B)" flush>
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <thead><tr><th>Section</th><th class="num">Count</th><th class="num">Taxable</th><th class="num">CGST</th><th class="num">SGST</th><th class="num">IGST</th></tr></thead>
                    <tbody>
                        <tr><td class="strong">B2C supplies</td><td class="num">{{ $b2cTotals['count'] }}</td><td class="num">{{ inr($b2cTotals['taxable'], 2) }}</td><td class="num">{{ inr($b2cTotals['cgst'], 2) }}</td><td class="num">{{ inr($b2cTotals['sgst'], 2) }}</td><td class="num">{{ inr($b2cTotals['igst'], 2) }}</td></tr>
                        <tr><td class="strong">B2B supplies</td><td class="num">{{ $b2bTotals['count'] }}</td><td class="num">{{ inr($b2bTotals['taxable'], 2) }}</td><td class="num">{{ inr($b2bTotals['cgst'], 2) }}</td><td class="num">{{ inr($b2bTotals['sgst'], 2) }}</td><td class="num">{{ inr($b2bTotals['igst'], 2) }}</td></tr>
                        @foreach($creditNotes as $cn)
                            <tr>
                                <td><span class="ins-pill is-warn">Credit note</span> <span class="muted">{{ $cn->credit_note_no }} · against {{ $cn->invoice->invoice_no ?? '-' }}</span></td>
                                <td class="num">1</td>
                                <td class="num ins-neg">−{{ inr($cn->items->sum('taxable_amount'), 2) }}</td>
                                <td class="num ins-neg">−{{ inr($cn->items->sum('cgst'), 2) }}</td>
                                <td class="num ins-neg">−{{ inr($cn->items->sum('sgst'), 2) }}</td>
                                <td class="num ins-neg">−{{ inr($cn->items->sum('igst'), 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
    </div>

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="HSN-wise summary" sub="Table 12" flush>
            <div class="ins-table-wrap">
                <table class="ins-table" id="hsn-table" data-export="gstr1-hsn-summary">
                    <thead><tr><th>HSN / code</th><th>Description</th><th>UQC</th><th class="num">Qty</th><th class="num">Taxable value</th><th class="num">CGST</th><th class="num">SGST</th><th class="num">IGST</th></tr></thead>
                    <tbody>
                        @forelse($hsnSummary as $row)
                            <tr>
                                <td style="font-family:ui-monospace,monospace;font-size:12px">{{ $row['hsn'] }}</td>
                                <td class="strong">{{ $row['desc'] }}</td>
                                <td class="muted">{{ strtoupper($row['uqc']) }}</td>
                                <td class="num">{{ rtrim(rtrim(number_format($row['qty'], 2), '0'), '.') }}</td>
                                <td class="num strong">{{ inr($row['taxable'], 2) }}</td>
                                <td class="num">{{ inr($row['cgst'], 2) }}</td>
                                <td class="num">{{ inr($row['sgst'], 2) }}</td>
                                <td class="num">{{ inr($row['igst'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><div class="ins-empty"><strong>No invoices in this period</strong></div></td></tr>
                        @endforelse
                    </tbody>
                    @if($hsnSummary)
                        <tfoot><tr><td colspan="4">Total</td><td class="num">{{ inr($summary['taxable'], 2) }}</td><td class="num">{{ inr($summary['cgst'], 2) }}</td><td class="num">{{ inr($summary['sgst'], 2) }}</td><td class="num">{{ inr($summary['igst'], 2) }}</td></tr></tfoot>
                    @endif
                </table>
            </div>
        </x-ins.panel>

        <x-ins.panel title="Rate-wise summary" flush>
            <div class="ins-table-wrap">
                <table class="ins-table">
                    <thead><tr><th>Rate</th><th class="num">Taxable</th><th class="num">Tax</th></tr></thead>
                    <tbody>
                        @forelse($gstRateSummary as $row)
                            <tr>
                                <td><span class="ins-pill is-brand">{{ rtrim(rtrim(number_format($row['rate'], 2), '0'), '.') }}%</span></td>
                                <td class="num">{{ inr($row['taxable'], 2) }}</td>
                                <td class="num strong">{{ inr($row['totalTax'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="muted">No data</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ins.panel>
    </div>
    <p class="ins-foot-note">The HSN column uses each invoice line's HSN field, which currently holds the item SKU. Add real HSN codes to inventory items before filing.</p>
</x-ins.page>
@endsection
