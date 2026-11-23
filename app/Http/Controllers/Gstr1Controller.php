<?php

namespace App\Http\Controllers;

use App\Exports\Gstr1Export;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * GSTR-1 (outward supplies). Uses the invoice date - not the date the record was created -
 * and only finalised, non-cancelled invoices, so drafts never leak into a return.
 */
class Gstr1Controller extends Controller
{
    private function invoices(ReportPeriod $period)
    {
        return Invoice::with(['items.inventoryItem.unit', 'client.user'])
            ->where('is_final', 1)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('invoice_date', $period->range())
            ->orderBy('invoice_date')
            ->get();
    }

    public function index(Request $request)
    {
        return response()->json($this->invoices(ReportPeriod::fromRequest($request, 'last_month')));
    }

    public function export(Request $request)
    {
        $period = ReportPeriod::fromRequest($request, 'last_month');

        return Excel::download(new Gstr1Export($this->invoices($period)),
            'GSTR1-' . $period->from->format('Ymd') . '-' . $period->to->format('Ymd') . '.xlsx');
    }

    public function report(Request $request)
    {
        $period   = ReportPeriod::fromRequest($request, 'last_month');
        $invoices = $this->invoices($period);

        $creditNotes = CreditNote::with(['items.inventoryItem', 'client.user', 'invoice'])
            ->where('status', 'active')
            ->whereBetween('credit_date', $period->range())
            ->get();

        $b2b = $invoices->filter(fn ($i) => !empty($i->client?->gstin))->values();
        $b2c = $invoices->filter(fn ($i) => empty($i->client?->gstin))->values();

        $totals = function ($set) {
            return [
                'count'   => $set->count(),
                'taxable' => $set->sum(fn ($i) => $i->items->sum('taxable_amount')),
                'cgst'    => $set->sum(fn ($i) => $i->items->sum('cgst')),
                'sgst'    => $set->sum(fn ($i) => $i->items->sum('sgst')),
                'igst'    => $set->sum(fn ($i) => $i->items->sum('igst')),
                'value'   => $set->sum('grand_total'),
            ];
        };

        $summary = $totals($invoices);
        $b2bTotals = $totals($b2b);
        $b2cTotals = $totals($b2c);
        $cnTotals = [
            'count'   => $creditNotes->count(),
            'taxable' => $creditNotes->sum(fn ($c) => $c->items->sum('taxable_amount')),
            'tax'     => $creditNotes->sum(fn ($c) => $c->items->sum('cgst') + $c->items->sum('sgst') + $c->items->sum('igst')),
        ];

        $hsnSummary = [];
        $gstRateSummary = [];
        foreach ($invoices as $invoice) {
            foreach ($invoice->items as $item) {
                $hsn = $item->hsn ?: ($item->inventoryItem->sku ?? 'NA');
                $hsnSummary[$hsn] ??= [
                    'hsn' => $hsn, 'desc' => $item->inventoryItem->name ?? '', 'uqc' => $item->inventoryItem->unit->short_name ?? '',
                    'qty' => 0, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0,
                ];
                $hsnSummary[$hsn]['qty']     += $item->quantity;
                $hsnSummary[$hsn]['taxable'] += $item->taxable_amount;
                $hsnSummary[$hsn]['cgst']    += $item->cgst;
                $hsnSummary[$hsn]['sgst']    += $item->sgst;
                $hsnSummary[$hsn]['igst']    += $item->igst;

                $rate = (string) (float) $item->gst_rate;
                $gstRateSummary[$rate] ??= ['rate' => (float) $rate, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'totalTax' => 0];
                $gstRateSummary[$rate]['taxable']  += $item->taxable_amount;
                $gstRateSummary[$rate]['cgst']     += $item->cgst;
                $gstRateSummary[$rate]['sgst']     += $item->sgst;
                $gstRateSummary[$rate]['igst']     += $item->igst;
                $gstRateSummary[$rate]['totalTax'] += $item->cgst + $item->sgst + $item->igst;
            }
        }
        ksort($gstRateSummary, SORT_NUMERIC);

        return view('admin.reports.gstr1', compact(
            'period', 'b2b', 'b2c', 'creditNotes', 'summary', 'b2bTotals', 'b2cTotals', 'cnTotals', 'hsnSummary', 'gstRateSummary'
        ));
    }
}
