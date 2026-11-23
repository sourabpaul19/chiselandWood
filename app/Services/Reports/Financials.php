<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

/**
 * One source of truth for the money figures used by the dashboard and reports.
 *
 * Conventions (so every screen agrees):
 *  - Only finalised, non-cancelled invoices count. Drafts never count.
 *  - Revenue and profit are measured EXCLUDING GST (GST is collected for the government).
 *  - "Sales incl. GST" is reported separately where useful.
 *  - Revenue = product invoices + service invoices, less credit notes (returns).
 *  - COGS = FIFO cost of goods sold, less the cost of goods returned on credit notes.
 *  - All dates are business dates (invoice_date, credit_date, expense_date, payment_date).
 */
class Financials
{
    /** @return array<string, float> */
    public static function summary(string $from, string $to): array
    {
        $p = DB::table('invoices')->where('is_final', 1)->where('status', 'active')
            ->whereBetween('invoice_date', [$from, $to])
            ->selectRaw('COUNT(*) n, COALESCE(SUM(grand_total),0) gross, COALESCE(SUM(cgst+sgst+igst),0) tax')
            ->first();

        $s = DB::table('service_invoices')->where('is_final', 1)->where('status', 'active')
            ->whereBetween('invoice_date', [$from, $to])
            ->selectRaw('COUNT(*) n, COALESCE(SUM(grand_total),0) gross, COALESCE(SUM(cgst+sgst+igst),0) tax')
            ->first();

        $cn = DB::table('credit_notes')->where('status', 'active')
            ->whereBetween('credit_date', [$from, $to])
            ->selectRaw('COALESCE(SUM(grand_total),0) gross, COALESCE(SUM(taxable_amount),0) taxable')
            ->first();

        $cogs = (float) DB::table('invoice_items as ii')
            ->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->where('i.is_final', 1)->where('i.status', 'active')
            ->whereBetween('i.invoice_date', [$from, $to])
            ->sum('ii.fifo_cost');

        $returnedCost = (float) DB::table('credit_note_items as ci')
            ->join('credit_notes as c', 'c.id', '=', 'ci.credit_note_id')
            ->where('c.status', 'active')
            ->whereBetween('c.credit_date', [$from, $to])
            ->sum('ci.fifo_cost');

        $expenses = (float) DB::table('expenses')->where('approval_status', '!=', 'rejected')->whereBetween('expense_date', [$from, $to])->sum('amount');

        $productRevenue = (float) $p->gross - (float) $p->tax;
        $serviceRevenue = (float) $s->gross - (float) $s->tax;
        $returns        = (float) $cn->taxable;
        // Phase 8: the money figures come from the general ledger, so contract RA bills, retail sales, payroll, subcontract,
        // stock consumed and depreciation all count, and the dashboard agrees with the P&L and the CEO screen.
        $gl = array_values(self::ledger($from, $to))[0] ?? ['di' => 0, 'oi' => 0, 'dc' => 0, 'ie' => 0];
        $netRevenue     = $gl['di'];
        $netCogs        = $gl['dc'];
        $grossProfit    = $netRevenue - $netCogs;
        $expenses       = $gl['ie'];
        $netProfit      = $gl['di'] + $gl['oi'] - $gl['dc'] - $gl['ie'];

        return [
            'product_invoices' => (int) $p->n,
            'service_invoices' => (int) $s->n,
            'sales_incl_gst'   => (float) $p->gross + (float) $s->gross,
            'gst_collected'    => (float) $p->tax + (float) $s->tax,
            'product_revenue'  => $productRevenue,
            'service_revenue'  => $serviceRevenue,
            'gross_revenue'    => $productRevenue + $serviceRevenue,
            'returns'          => $returns,
            'net_revenue'      => $netRevenue,
            'cogs'             => $netCogs,
            'gross_profit'     => $grossProfit,
            'expenses'         => $expenses,
            'net_profit'       => $netProfit,
            'gross_margin'     => $netRevenue > 0 ? $grossProfit / $netRevenue * 100 : 0.0,
            'net_margin'       => $netRevenue > 0 ? $netProfit / $netRevenue * 100 : 0.0,
        ];
    }

    /**
     * Month-by-month figures between two dates (inclusive), keyed "Y-m".
     *
     * @param  \Carbon\Carbon[]  $months  month starts to include (fills gaps with zero)
     * @return array<string, array<string, float>>
     */
    public static function monthly(array $months, string $from, string $to): array
    {
        $ym = fn (string $col) => "DATE_FORMAT($col, '%Y-%m')";

        $product = DB::table('invoices')->where('is_final', 1)->where('status', 'active')
            ->whereBetween('invoice_date', [$from, $to])
            ->groupByRaw($ym('invoice_date'))
            ->selectRaw($ym('invoice_date') . ' ym, SUM(grand_total - cgst - sgst - igst) rev, SUM(grand_total) gross')
            ->get()->keyBy('ym');

        $service = DB::table('service_invoices')->where('is_final', 1)->where('status', 'active')
            ->whereBetween('invoice_date', [$from, $to])
            ->groupByRaw($ym('invoice_date'))
            ->selectRaw($ym('invoice_date') . ' ym, SUM(grand_total - cgst - sgst - igst) rev, SUM(grand_total) gross')
            ->get()->keyBy('ym');

        $returns = DB::table('credit_notes')->where('status', 'active')
            ->whereBetween('credit_date', [$from, $to])
            ->groupByRaw($ym('credit_date'))
            ->selectRaw($ym('credit_date') . ' ym, SUM(taxable_amount) taxable')
            ->get()->keyBy('ym');

        $cogs = DB::table('invoice_items as ii')->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->where('i.is_final', 1)->where('i.status', 'active')
            ->whereBetween('i.invoice_date', [$from, $to])
            ->groupByRaw($ym('i.invoice_date'))
            ->selectRaw($ym('i.invoice_date') . ' ym, SUM(ii.fifo_cost) cost')
            ->get()->keyBy('ym');

        $returnedCost = DB::table('credit_note_items as ci')->join('credit_notes as c', 'c.id', '=', 'ci.credit_note_id')
            ->where('c.status', 'active')
            ->whereBetween('c.credit_date', [$from, $to])
            ->groupByRaw($ym('c.credit_date'))
            ->selectRaw($ym('c.credit_date') . ' ym, SUM(ci.fifo_cost) cost')
            ->get()->keyBy('ym');

        $expenses = DB::table('expenses')->where('approval_status', '!=', 'rejected')->whereBetween('expense_date', [$from, $to])
            ->groupByRaw($ym('expense_date'))
            ->selectRaw($ym('expense_date') . ' ym, SUM(amount) amt')
            ->get()->keyBy('ym');

        $gl = self::ledger($from, $to, true);
        $out = [];
        foreach ($months as $month) {
            $k = $month->format('Y-m');
            $productRev = (float) ($product[$k]->rev ?? 0);
            $serviceRev = (float) ($service[$k]->rev ?? 0);
            $ret        = (float) ($returns[$k]->taxable ?? 0);
            $g          = $gl[$k] ?? ['di' => 0, 'oi' => 0, 'dc' => 0, 'ie' => 0];
            $revenue    = $g['di'];                  // from the ledger (Phase 8)
            $cost       = $g['dc'];
            $exp        = $g['ie'] - $g['oi'];       // other income nets off overheads so net profit = ledger profit

            $out[$k] = [
                'label'           => $month->format('M y'),
                'product_revenue' => $productRev,
                'service_revenue' => $serviceRev,
                'returns'         => $ret,
                'revenue'         => $revenue,
                'sales_incl_gst'  => (float) ($product[$k]->gross ?? 0) + (float) ($service[$k]->gross ?? 0),
                'cogs'            => $cost,
                'gross_profit'    => $revenue - $cost,
                'expenses'        => $exp,
                'net_profit'      => $revenue - $cost - $exp,
            ];
        }

        return $out;
    }

    /**
     * Profit-and-loss totals from the general ledger: di = direct income (sales, contract revenue), oi = other income,
     * dc = direct costs (material, subcontract, site, cost of goods sold, factory), ie = indirect expenses (salaries, admin, depreciation...).
     * One bucket for the whole range, or one per month ("Y-m") when $byMonth.
     *
     * @return array<string, array{di: float, oi: float, dc: float, ie: float}>
     */
    public static function ledger(string $from, string $to, bool $byMonth = false): array
    {
        $key = $byMonth ? "DATE_FORMAT(e.entry_date, '%Y-%m')" : "'all'";
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereBetween('e.entry_date', [$from, $to])->whereIn('a.type', ['income', 'expense'])
            ->groupByRaw("$key, a.type, a.`group`")
            ->selectRaw("$key k, a.type, a.`group` g, SUM(l.credit - l.debit) net")->get();
        $out = [];
        foreach ($rows as $r) {
            $b = &$out[$r->k];
            $b ??= ['di' => 0.0, 'oi' => 0.0, 'dc' => 0.0, 'ie' => 0.0];
            if ($r->type === 'income') {
                $b[$r->g === 'Direct income' ? 'di' : 'oi'] += (float) $r->net;
            } else {
                $b[$r->g === 'Direct costs' ? 'dc' : 'ie'] -= (float) $r->net;
            }
            unset($b);
        }

        return $out;
    }

    /**
     * Every finalised invoice (product + service) with what is still owed on it.
     * Each row: type, id, invoice_no, invoice_date, client_id, client, total, paid, credited, due, days
     */
    public static function receivables(?string $asOf = null): \Illuminate\Support\Collection
    {
        $asOf = $asOf ?? now()->toDateString();

        $clientName = "COALESCE(NULLIF(c.company_name, ''), u.name)";

        $products = DB::table('invoices as i')
            ->join('clients as c', 'c.id', '=', 'i.client_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('i.is_final', 1)->where('i.status', 'active')
            ->where('i.invoice_date', '<=', $asOf)
            ->selectRaw("'product' as type, i.id, i.invoice_no, i.invoice_date, i.client_id, $clientName as client, i.grand_total as total,
                COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = i.id AND p.payment_date <= ?), 0) as paid,
                COALESCE((SELECT SUM(cn.grand_total) FROM credit_notes cn WHERE cn.invoice_id = i.id AND cn.status = 'active' AND cn.credit_date <= ?), 0) as credited",
                [$asOf, $asOf]);

        $services = DB::table('service_invoices as i')
            ->join('clients as c', 'c.id', '=', 'i.client_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('i.is_final', 1)->where('i.status', 'active')
            ->where('i.invoice_date', '<=', $asOf)
            ->selectRaw("'service' as type, i.id, i.invoice_no, i.invoice_date, i.client_id, $clientName as client, i.grand_total as total,
                COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.service_invoice_id = i.id AND p.payment_date <= ?), 0) as paid,
                0 as credited",
                [$asOf]);

        $today = \Carbon\Carbon::parse($asOf);

        return $products->unionAll($services)->get()->map(function ($r) use ($today) {
            $r->total    = (float) $r->total;
            $r->paid     = (float) $r->paid;
            $r->credited = (float) $r->credited;
            $r->due      = round(max($r->total - $r->paid - $r->credited, 0), 2);
            $r->days     = (int) \Carbon\Carbon::parse($r->invoice_date)->diffInDays($today);
            $r->bucket   = match (true) {
                $r->days <= 30 => '0-30',
                $r->days <= 60 => '31-60',
                $r->days <= 90 => '61-90',
                default        => '90+',
            };
            return $r;
        });
    }

    /** Stock value at FIFO cost (what the remaining batches cost us). */
    public static function stockValue(): float
    {
        return (float) DB::table('inventory_batches')->selectRaw('COALESCE(SUM(remaining_quantity * unit_cost),0) v')->value('v');
    }
}
