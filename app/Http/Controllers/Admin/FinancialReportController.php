<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\Financials;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinancialReportController extends Controller
{
    /* ------------------------------------------------------------------ Financial summary */
    public function index(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);
        $prev   = $period->previous();
        $fin    = Financials::summary(...$period->range());
        $before = Financials::summary(...$prev->range());
        $months = Financials::monthly($period->months(), ...$period->range());

        $receivables = Financials::receivables()->sum('due');
        $collected   = (float) DB::table('payments')->whereBetween('payment_date', $period->range())->sum('amount');

        return view('admin.reports.financial_summary', compact('period', 'prev', 'fin', 'before', 'months', 'receivables', 'collected'));
    }

    /* ------------------------------------------------------------------ Monthly profit */
    public function monthlyProfit(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);
        $months = Financials::monthly($period->months(), ...$period->range());
        $fin    = Financials::summary(...$period->range());

        // Only months where something actually happened can be "best" or "toughest".
        $active = collect($months)->filter(fn ($m) => $m['revenue'] != 0 || $m['expenses'] != 0);
        $best   = $active->sortByDesc('net_profit')->first();
        $worst  = $active->count() > 1 ? $active->sortBy('net_profit')->first() : null;

        return view('admin.reports.monthly_profit', compact('period', 'months', 'fin', 'best', 'worst'));
    }

    /* ------------------------------------------------------------------ Expenses by category */
    public function expenseByCategory(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);

        $data = DB::table('expenses as e')->where('e.approval_status', '!=', 'rejected')
            ->join('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
            ->whereBetween('e.expense_date', $period->range())
            ->groupBy('c.id', 'c.name')
            ->orderByDesc('total')
            ->get(['c.name', DB::raw('SUM(e.amount) total'), DB::raw('COUNT(*) entries'), DB::raw('MAX(e.expense_date) last_date')]);

        $prevByCat = DB::table('expenses as e')->where('e.approval_status', '!=', 'rejected')
            ->join('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
            ->whereBetween('e.expense_date', $period->previous()->range())
            ->groupBy('c.name')
            ->selectRaw('c.name, SUM(e.amount) total')->pluck('total', 'name');

        $total     = (float) $data->sum('total');
        $prevTotal = (float) $prevByCat->sum();

        $monthlyTotals = DB::table('expenses')->where('approval_status', '!=', 'rejected')->whereBetween('expense_date', $period->range())
            ->groupByRaw("DATE_FORMAT(expense_date, '%Y-%m')")
            ->selectRaw("DATE_FORMAT(expense_date, '%Y-%m') ym, SUM(amount) total")->pluck('total', 'ym');
        $months = collect($period->months())->mapWithKeys(fn ($m) => [$m->format('M y') => (float) ($monthlyTotals[$m->format('Y-m')] ?? 0)]);

        $pending = DB::table('expenses')->where('approval_status', '!=', 'rejected')->whereBetween('expense_date', $period->range())->where('is_approved', 0)
            ->selectRaw('COUNT(*) n, COALESCE(SUM(amount),0) amt')->first();

        return view('admin.reports.expense_category', compact('period', 'data', 'prevByCat', 'total', 'prevTotal', 'months', 'pending'));
    }

    /* ------------------------------------------------------------------ GST tax summary (output vs input) */
    public function taxSummary(Request $request)
    {
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $range  = $period->range();

        $sum = fn ($table, $dateCol, $extra = null) => DB::table($table)
            ->whereBetween($dateCol, $range)
            ->when($extra, $extra)
            ->selectRaw('COALESCE(SUM(taxable_amount),0) taxable, COALESCE(SUM(cgst),0) cgst, COALESCE(SUM(sgst),0) sgst, COALESCE(SUM(igst),0) igst, COUNT(*) n')
            ->first();

        $final = fn ($q) => $q->where('is_final', 1)->where('status', 'active');

        $rows = [
            'products' => $sum('invoices', 'invoice_date', $final),
            'services' => $sum('service_invoices', 'invoice_date', $final),
            'returns'  => $sum('credit_notes', 'credit_date', fn ($q) => $q->where('status', 'active')),
        ];

        // Input tax on goods actually received in the period (share of each PO line's GST by quantity received).
        $rows['purchases'] = DB::table('goods_receipt_items as gi')
            ->join('goods_receipts as g', 'g.id', '=', 'gi.goods_receipt_id')
            ->join('purchase_order_items as pi', 'pi.id', '=', 'gi.purchase_order_item_id')
            ->whereBetween('g.receipt_date', $range)
            ->selectRaw('COALESCE(SUM(pi.taxable_amount * gi.received_quantity / NULLIF(pi.quantity,0)),0) taxable,
                COALESCE(SUM(pi.cgst * gi.received_quantity / NULLIF(pi.quantity,0)),0) cgst,
                COALESCE(SUM(pi.sgst * gi.received_quantity / NULLIF(pi.quantity,0)),0) sgst,
                COALESCE(SUM(pi.igst * gi.received_quantity / NULLIF(pi.quantity,0)),0) igst,
                COUNT(DISTINCT g.id) n')
            ->first();

        $tax = fn ($r) => (float) $r->cgst + (float) $r->sgst + (float) $r->igst;
        $output = $tax($rows['products']) + $tax($rows['services']) - $tax($rows['returns']);
        $input  = $tax($rows['purchases']);

        $heads = [];
        foreach (['cgst', 'sgst', 'igst'] as $h) {
            $out = (float) $rows['products']->$h + (float) $rows['services']->$h - (float) $rows['returns']->$h;
            $in  = (float) $rows['purchases']->$h;
            $heads[$h] = ['output' => $out, 'input' => $in, 'net' => $out - $in];
        }

        return view('admin.reports.tax_summary', compact('period', 'rows', 'output', 'input', 'heads'));
    }

    /* ------------------------------------------------------------------ Outstanding receivables */
    public function outstandingReceivables(Request $request)
    {
        $all  = Financials::receivables();
        $open = $all->filter(fn ($r) => $r->due > 0.009)->sortByDesc('days')->values();

        $byClient = $open->groupBy('client')->map(fn ($rows, $client) => [
            'client' => $client, 'due' => $rows->sum('due'), 'invoices' => $rows->count(), 'oldest' => $rows->max('days'),
        ])->sortByDesc('due')->values();

        $billed = $all->sum('total');
        $collectedPct = $billed > 0 ? ($all->sum('paid') + $all->sum('credited')) / $billed * 100 : 0;

        return view('admin.reports.outstanding', compact('open', 'byClient', 'collectedPct', 'billed'));
    }

    /* ------------------------------------------------------------------ Cash flow */
    public function cashFlow(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);
        $range  = $period->range();
        $ym = fn ($col) => "DATE_FORMAT($col, '%Y-%m')";

        $in = DB::table('payments')->whereBetween('payment_date', $range)
            ->groupByRaw($ym('payment_date'))->selectRaw($ym('payment_date') . ' ym, SUM(amount) total')->pluck('total', 'ym');
        $out = DB::table('expenses')->where('approval_status', '!=', 'rejected')->whereBetween('expense_date', $range)
            ->groupByRaw($ym('expense_date'))->selectRaw($ym('expense_date') . ' ym, SUM(amount) total')->pluck('total', 'ym');

        $opening = (float) DB::table('payments')->where('payment_date', '<', $range[0])->sum('amount')
                 - (float) DB::table('expenses')->where('approval_status', '!=', 'rejected')->where('expense_date', '<', $range[0])->sum('amount');

        $running = $opening;
        $months = [];
        foreach ($period->months() as $m) {
            $k = $m->format('Y-m');
            $i = (float) ($in[$k] ?? 0);
            $o = (float) ($out[$k] ?? 0);
            $running += $i - $o;
            $months[] = ['label' => $m->format('M y'), 'in' => $i, 'out' => $o, 'net' => $i - $o, 'closing' => $running];
        }

        $inflow  = array_sum(array_column($months, 'in'));
        $outflow = array_sum(array_column($months, 'out'));

        $byMethod = DB::table('payments')->whereBetween('payment_date', $range)
            ->groupBy('payment_method')->orderByDesc('total')
            ->get(['payment_method', DB::raw('SUM(amount) total'), DB::raw('COUNT(*) n')]);

        return view('admin.reports.cashflow', compact('period', 'months', 'inflow', 'outflow', 'opening', 'running', 'byMethod'));
    }

    /* ------------------------------------------------------------------ Balance sheet */
    public function balanceSheet(Request $request)
    {
        $asOf = $request->filled('as_of') ? \Carbon\Carbon::parse($request->as_of) : now();
        $d    = $asOf->toDateString();

        $received   = (float) DB::table('payments')->where('payment_date', '<=', $d)->sum('amount');
        $spent      = (float) DB::table('expenses')->where('approval_status', '!=', 'rejected')->where('expense_date', '<=', $d)->sum('amount');
        $cash       = $received - $spent;
        $inventory  = Financials::stockValue();
        $receivable = (float) Financials::receivables($d)->sum('due');

        // Goods received from vendors - the system does not record vendor payments yet, so all of it is shown as owed.
        $payables = (float) DB::table('goods_receipt_items as gi')
            ->join('goods_receipts as g', 'g.id', '=', 'gi.goods_receipt_id')
            ->where('g.receipt_date', '<=', $d)->sum('gi.total');

        // GST collected on sales minus GST paid on purchases is owed to the government until filed.
        $tax = Financials::summary('1900-01-01', $d);
        $inputTax = (float) DB::table('goods_receipt_items as gi')
            ->join('goods_receipts as g', 'g.id', '=', 'gi.goods_receipt_id')
            ->join('purchase_order_items as pi', 'pi.id', '=', 'gi.purchase_order_item_id')
            ->where('g.receipt_date', '<=', $d)
            ->selectRaw('COALESCE(SUM((pi.cgst + pi.sgst + pi.igst) * gi.received_quantity / NULLIF(pi.quantity,0)),0) v')->value('v');
        $creditTax = (float) DB::table('credit_notes')->where('status', 'active')->where('credit_date', '<=', $d)
            ->selectRaw('COALESCE(SUM(cgst + sgst + igst),0) v')->value('v');
        $gstPayable = $tax['gst_collected'] - $creditTax - $inputTax;

        $retained    = $tax['net_profit'];
        $totalAssets = $cash + $inventory + $receivable;
        $liabilities = $payables + $gstPayable;
        $capital     = $totalAssets - $liabilities - $retained; // balancing figure: owner funds introduced / unreconciled

        return view('admin.reports.balance_sheet', compact(
            'asOf', 'cash', 'received', 'spent', 'inventory', 'receivable', 'totalAssets',
            'payables', 'gstPayable', 'liabilities', 'retained', 'capital'
        ));
    }
}
