<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ProfitLossExport;
use App\Http\Controllers\Controller;
use App\Services\Reports\Financials;
use App\Support\ReportPeriod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class AnalyticsController extends Controller
{
    private const CLIENT_NAME = "COALESCE(NULLIF(c.company_name, ''), u.name)";

    /* ================================================================== FINANCIAL */

    public function profitLoss(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);
        $prev   = $period->previous();
        $fin    = Financials::summary(...$period->range());
        $before = Financials::summary(...$prev->range());

        $expenseLines = DB::table('expenses as e')->where('e.approval_status', '!=', 'rejected')
            ->join('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
            ->whereBetween('e.expense_date', $period->range())
            ->groupBy('c.name')->orderByDesc('total')
            ->get(['c.name', DB::raw('SUM(e.amount) total')]);

        return view('admin.reports.profit_loss', compact('period', 'prev', 'fin', 'before', 'expenseLines'));
    }

    public function exportProfitLoss(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);
        $data   = Financials::summary(...$period->range()) + [
            'company' => setting('company_name', 'ChiselWood Interiors'),
            'period'  => $period->label(),
        ];

        return Excel::download(new ProfitLossExport($data), 'profit-loss-' . $period->from->format('Ymd') . '-' . $period->to->format('Ymd') . '.xlsx');
    }

    public function revenueChart(Request $request)
    {
        $period = ReportPeriod::fromRequest($request, 'last_12');
        $prev   = $period->previous();
        $months = Financials::monthly($period->months(), ...$period->range());
        $prevMonths = array_values(Financials::monthly($prev->months(), ...$prev->range()));

        $total     = array_sum(array_column($months, 'revenue'));
        $prevTotal = array_sum(array_column($prevMonths, 'revenue'));
        $active    = array_filter($months, fn ($m) => $m['revenue'] != 0);
        $best      = collect($active)->sortByDesc('revenue')->first();

        return view('admin.reports.revenue_chart', compact('period', 'prev', 'months', 'prevMonths', 'total', 'prevTotal', 'active', 'best'));
    }

    public function profitByProduct(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);

        $data = DB::table('invoice_items as ii')
            ->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->join('inventory_items as it', 'it.id', '=', 'ii.inventory_item_id')
            ->leftJoin('inventory_units as un', 'un.id', '=', 'it.unit_id')
            ->where('i.is_final', 1)->where('i.status', 'active')
            ->whereBetween('i.invoice_date', $period->range())
            ->groupBy('it.id', 'it.name', 'it.sku', 'un.short_name')
            ->get([
                'it.id', 'it.name', 'it.sku', 'un.short_name as unit',
                DB::raw('SUM(ii.quantity) qty'),
                DB::raw('SUM(ii.taxable_amount) revenue'),
                DB::raw('SUM(ii.fifo_cost) cost'),
            ]);

        // Returns in the period reduce both revenue and cost of the product.
        $returns = DB::table('credit_note_items as ci')
            ->join('credit_notes as c', 'c.id', '=', 'ci.credit_note_id')
            ->where('c.status', 'active')
            ->whereBetween('c.credit_date', $period->range())
            ->groupBy('ci.inventory_item_id')
            ->get(['ci.inventory_item_id', DB::raw('SUM(ci.quantity) qty'), DB::raw('SUM(ci.taxable_amount) revenue'), DB::raw('SUM(ci.fifo_cost) cost')])
            ->keyBy('inventory_item_id');

        $data = $data->map(function ($r) use ($returns) {
            $ret = $returns[$r->id] ?? null;
            $r->qty     = (float) $r->qty - (float) ($ret->qty ?? 0);
            $r->revenue = (float) $r->revenue - (float) ($ret->revenue ?? 0);
            $r->cost    = (float) $r->cost - (float) ($ret->cost ?? 0);
            $r->profit  = $r->revenue - $r->cost;
            $r->margin  = $r->revenue > 0 ? $r->profit / $r->revenue * 100 : 0;
            return $r;
        })->sortByDesc('profit')->values();

        return view('admin.reports.profit_product', compact('period', 'data'));
    }

    public function profitByClient(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);
        $range  = $period->range();

        $products = DB::table('invoices as i')
            ->join('invoice_items as ii', 'ii.invoice_id', '=', 'i.id')
            ->where('i.is_final', 1)->where('i.status', 'active')
            ->whereBetween('i.invoice_date', $range)
            ->groupBy('i.client_id')
            ->get(['i.client_id', DB::raw('SUM(ii.taxable_amount) revenue'), DB::raw('SUM(ii.fifo_cost) cost'), DB::raw('COUNT(DISTINCT i.id) invoices')])
            ->keyBy('client_id');

        $services = DB::table('service_invoices as s')
            ->where('s.is_final', 1)->where('s.status', 'active')
            ->whereBetween('s.invoice_date', $range)
            ->groupBy('s.client_id')
            ->get(['s.client_id', DB::raw('SUM(s.grand_total - s.cgst - s.sgst - s.igst) revenue'), DB::raw('COUNT(*) invoices')])
            ->keyBy('client_id');

        $returns = DB::table('credit_notes as c')
            ->leftJoin('credit_note_items as ci', 'ci.credit_note_id', '=', 'c.id')
            ->where('c.status', 'active')
            ->whereBetween('c.credit_date', $range)
            ->groupBy('c.client_id')
            ->get(['c.client_id', DB::raw('SUM(ci.taxable_amount) revenue'), DB::raw('SUM(ci.fifo_cost) cost')])
            ->keyBy('client_id');

        $ids = $products->keys()->merge($services->keys())->unique();

        $clients = DB::table('clients as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.id', $ids)
            ->get(['c.id', 'c.user_id', 'c.client_id as code', 'c.client_state', DB::raw(self::CLIENT_NAME . ' as name')])
            ->keyBy('id');

        $data = $ids->map(function ($id) use ($products, $services, $returns, $clients) {
            $p = $products[$id] ?? null;
            $s = $services[$id] ?? null;
            $r = $returns[$id] ?? null;
            $productRev = (float) ($p->revenue ?? 0) - (float) ($r->revenue ?? 0);
            $serviceRev = (float) ($s->revenue ?? 0);
            $cost       = (float) ($p->cost ?? 0) - (float) ($r->cost ?? 0);
            $revenue    = $productRev + $serviceRev;

            return (object) [
                'id'          => $id,
                'user_id'     => $clients[$id]->user_id ?? null,
                'name'        => $clients[$id]->name ?? 'Client #' . $id,
                'code'        => $clients[$id]->code ?? '',
                'state'       => $clients[$id]->client_state ?? '',
                'invoices'    => (int) ($p->invoices ?? 0) + (int) ($s->invoices ?? 0),
                'product_rev' => $productRev,
                'service_rev' => $serviceRev,
                'revenue'     => $revenue,
                'cost'        => $cost,
                'profit'      => $revenue - $cost,
                'margin'      => $revenue > 0 ? ($revenue - $cost) / $revenue * 100 : 0,
            ];
        })->sortByDesc('profit')->values();

        return view('admin.reports.profit_client', compact('period', 'data'));
    }

    /* ================================================================== TAX */

    public function gstWiseRevenue(Request $request)
    {
        $period = ReportPeriod::fromRequest($request);
        $range  = $period->range();

        $products = DB::table('invoice_items as ii')->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->where('i.is_final', 1)->where('i.status', 'active')->whereBetween('i.invoice_date', $range)
            ->groupBy('ii.gst_rate')
            ->get(['ii.gst_rate', DB::raw('SUM(ii.taxable_amount) taxable'), DB::raw('SUM(ii.cgst) cgst'), DB::raw('SUM(ii.sgst) sgst'), DB::raw('SUM(ii.igst) igst'), DB::raw('COUNT(*) line_count')]);

        $services = DB::table('service_invoice_items as si')->join('service_invoices as s', 's.id', '=', 'si.service_invoice_id')
            ->where('s.is_final', 1)->where('s.status', 'active')->whereBetween('s.invoice_date', $range)
            ->groupBy('si.gst_rate')
            ->get(['si.gst_rate', DB::raw('SUM(si.taxable_amount) taxable'), DB::raw('SUM(si.cgst) cgst'), DB::raw('SUM(si.sgst) sgst'), DB::raw('SUM(si.igst) igst'), DB::raw('COUNT(*) line_count')]);

        $returns = DB::table('credit_note_items as ci')->join('credit_notes as c', 'c.id', '=', 'ci.credit_note_id')
            ->where('c.status', 'active')->whereBetween('c.credit_date', $range)
            ->groupBy('ci.gst_rate')
            ->get(['ci.gst_rate', DB::raw('-SUM(ci.taxable_amount) taxable'), DB::raw('-SUM(ci.cgst) cgst'), DB::raw('-SUM(ci.sgst) sgst'), DB::raw('-SUM(ci.igst) igst'), DB::raw('0 line_count')]);

        $data = $products->concat($services)->concat($returns)
            ->groupBy(fn ($r) => (string) (float) $r->gst_rate)
            ->map(function ($rows, $rate) {
                $t = (object) ['rate' => (float) $rate, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'line_count' => 0];
                foreach ($rows as $r) {
                    foreach (['taxable', 'cgst', 'sgst', 'igst', 'line_count'] as $k) {
                        $t->$k += (float) $r->$k;
                    }
                }
                $t->tax = $t->cgst + $t->sgst + $t->igst;
                return $t;
            })->sortBy('rate')->values();

        return view('admin.reports.gst_wise', compact('period', 'data'));
    }

    /* ================================================================== GROWTH */

    public function yearlyComparison(Request $request)
    {
        $thisStart = ReportPeriod::fyStart(now());
        $fyStart   = $request->filled('fy') ? Carbon::create((int) $request->fy, 4, 1) : $thisStart;
        $prevStart = $fyStart->copy()->subYear();

        $range = fn (Carbon $s) => [$s->toDateString(), $s->copy()->addYear()->subDay()->toDateString()];
        $months = fn (Carbon $s) => collect(range(0, 11))->map(fn ($i) => $s->copy()->addMonths($i))->all();

        $current  = array_values(Financials::monthly($months($fyStart), ...$range($fyStart)));
        $previous = array_values(Financials::monthly($months($prevStart), ...$range($prevStart)));

        // Like-for-like: compare only months that have finished (or are running) in the selected FY.
        $isCurrentFy = $fyStart->equalTo($thisStart);
        $elapsed = $isCurrentFy ? $fyStart->diffInMonths(now()->startOfMonth()) + 1 : 12;

        $sum = fn ($rows, $key, $n) => array_sum(array_column(array_slice($rows, 0, $n), $key));
        $kpis = [];
        foreach (['revenue' => 'Revenue', 'gross_profit' => 'Gross profit', 'expenses' => 'Expenses', 'net_profit' => 'Net profit'] as $k => $label) {
            $now  = $sum($current, $k, $elapsed);
            $then = $sum($previous, $k, $elapsed);
            $kpis[$k] = ['label' => $label, 'now' => $now, 'then' => $then, 'change' => pct_change($now, $then)];
        }

        $fyLabel   = ReportPeriod::fyLabel($fyStart);
        $prevLabel = ReportPeriod::fyLabel($prevStart);
        $years = collect(range($thisStart->year, $thisStart->year - 4))->mapWithKeys(fn ($y) => [$y => ReportPeriod::fyLabel(Carbon::create($y, 4, 1))]);

        return view('admin.reports.year_comparison', compact('current', 'previous', 'kpis', 'fyLabel', 'prevLabel', 'elapsed', 'isCurrentFy', 'years', 'fyStart'));
    }

    /* ================================================================== RECEIVABLES */

    public function agingReport()
    {
        $open = Financials::receivables()->filter(fn ($r) => $r->due > 0.009)->sortByDesc('days')->values();
        $buckets = ['0-30', '31-60', '61-90', '90+'];

        $byClient = $open->groupBy('client')->map(function ($rows, $client) use ($buckets) {
            $row = ['client' => $client, 'total' => $rows->sum('due')];
            foreach ($buckets as $b) {
                $row[$b] = $rows->where('bucket', $b)->sum('due');
            }
            return $row;
        })->sortByDesc('total')->values();

        $totals = collect($buckets)->mapWithKeys(fn ($b) => [$b => $open->where('bucket', $b)->sum('due')])->all();
        $weightedDays = $open->sum('due') > 0 ? $open->sum(fn ($r) => $r->due * $r->days) / $open->sum('due') : 0;

        return view('admin.reports.aging_report', compact('open', 'byClient', 'totals', 'buckets', 'weightedDays'));
    }

    /* ================================================================== INVENTORY */

    public function inventoryValuation()
    {
        $data = DB::table('inventory_items as it')
            ->leftJoin('inventory_batches as b', function ($j) {
                $j->on('b.inventory_item_id', '=', 'it.id')->where('b.remaining_quantity', '>', 0);
            })
            ->leftJoin('inventory_units as un', 'un.id', '=', 'it.unit_id')
            ->whereNull('it.deleted_at')
            ->groupBy('it.id', 'it.name', 'it.sku', 'it.selling_price', 'it.gst_rate', 'it.stocks', 'it.minimum_stock', 'un.short_name')
            ->get([
                'it.id', 'it.name', 'it.sku', 'it.selling_price', 'it.gst_rate', 'it.stocks', 'it.minimum_stock', 'un.short_name as unit',
                DB::raw('COALESCE(SUM(b.remaining_quantity),0) qty'),
                DB::raw('COALESCE(SUM(b.remaining_quantity * b.unit_cost),0) value'),
                DB::raw('COUNT(b.id) batches'),
            ])
            ->map(function ($r) {
                $r->qty = (float) $r->qty;
                $r->value = (float) $r->value;
                $r->avg_cost = $r->qty > 0 ? $r->value / $r->qty : 0;
                $r->retail = $r->qty * (float) $r->selling_price; // selling price is GST-inclusive
                $r->retail_ex = $r->retail / (1 + (float) $r->gst_rate / 100);
                return $r;
            })
            ->sortByDesc('value')->values();

        $categories = DB::table('inventory_item_category as ic')
            ->join('inventory_categories as c', 'c.id', '=', 'ic.inventory_category_id')
            ->where('ic.type', 'category')
            ->pluck('c.name', 'ic.inventory_item_id');

        $byCategory = $data->groupBy(fn ($r) => $categories[$r->id] ?? 'Uncategorised')
            ->map(fn ($rows) => $rows->sum('value'))->sortDesc();

        $totalValue = $data->sum('value');

        return view('admin.reports.inventory_valuation', compact('data', 'byCategory', 'totalValue', 'categories'));
    }

    public function movementReport($itemId)
    {
        $item = DB::table('inventory_items as it')
            ->leftJoin('inventory_units as un', 'un.id', '=', 'it.unit_id')
            ->where('it.id', $itemId)->first(['it.*', 'un.short_name as unit']);
        abort_unless($item, 404);

        $transactions = DB::table('stock_transactions')
            ->where('inventory_item_id', $itemId)
            ->orderBy('created_at')->orderBy('id')
            ->get();

        $balance = 0;
        foreach ($transactions as $t) {
            $balance += $t->type === 'OUT' ? -$t->quantity : $t->quantity;
            $t->running_balance = $balance;
        }

        $in  = $transactions->where('type', 'IN')->sum('quantity');
        $out = $transactions->where('type', 'OUT')->sum('quantity');
        $value = (float) DB::table('inventory_batches')->where('inventory_item_id', $itemId)
            ->selectRaw('COALESCE(SUM(remaining_quantity * unit_cost),0) v')->value('v');

        return view('admin.reports.inventory_movement', compact('item', 'transactions', 'in', 'out', 'balance', 'value'));
    }

    public function stockAging()
    {
        // Age of stock still on hand, from the FIFO batches it is held in.
        $batches = DB::table('inventory_batches as b')
            ->join('inventory_items as it', 'it.id', '=', 'b.inventory_item_id')
            ->leftJoin('inventory_units as un', 'un.id', '=', 'it.unit_id')
            ->where('b.remaining_quantity', '>', 0)
            ->whereNull('it.deleted_at')
            ->get(['it.id', 'it.name', 'un.short_name as unit', 'b.remaining_quantity', 'b.unit_cost', 'b.created_at', 'b.reference_type']);

        $buckets = ['0-30', '31-60', '61-90', '91-180', '180+'];
        $bucketOf = fn (int $d) => match (true) {
            $d <= 30 => '0-30', $d <= 60 => '31-60', $d <= 90 => '61-90', $d <= 180 => '91-180', default => '180+',
        };

        $report = $batches->groupBy('id')->map(function ($rows) use ($buckets, $bucketOf) {
            $first = $rows->first();
            $row = ['id' => $first->id, 'item' => $first->name, 'unit' => $first->unit, 'qty' => 0, 'value' => 0, 'oldest' => 0, 'weighted' => 0];
            foreach ($buckets as $b) {
                $row[$b] = 0;
            }
            foreach ($rows as $r) {
                $days = (int) Carbon::parse($r->created_at)->diffInDays(now());
                $val  = $r->remaining_quantity * $r->unit_cost;
                $row[$bucketOf($days)] += $val;
                $row['qty']    += $r->remaining_quantity;
                $row['value']  += $val;
                $row['oldest']  = max($row['oldest'], $days);
                $row['weighted'] += $val * $days;
            }
            $row['avg_days'] = $row['value'] > 0 ? $row['weighted'] / $row['value'] : 0;
            return $row;
        })->sortByDesc('avg_days')->values();

        $totals = collect($buckets)->mapWithKeys(fn ($b) => [$b => $report->sum($b)])->all();
        $totalValue = $report->sum('value');
        $avgDays = $totalValue > 0 ? $report->sum('weighted') / $totalValue : 0;

        return view('admin.reports.stock_aging', compact('report', 'buckets', 'totals', 'totalValue', 'avgDays'));
    }

    public function lowStock()
    {
        $lastCost = DB::table('inventory_batches')
            ->select('inventory_item_id', DB::raw('MAX(id) id'))->groupBy('inventory_item_id');

        $items = DB::table('inventory_items as it')
            ->leftJoin('inventory_units as un', 'un.id', '=', 'it.unit_id')
            ->leftJoin('inventory_vendors as v', 'v.id', '=', 'it.vendor_id')
            ->leftJoin('users as vu', 'vu.id', '=', 'v.user_id')
            ->leftJoinSub($lastCost, 'lb', 'lb.inventory_item_id', '=', 'it.id')
            ->leftJoin('inventory_batches as b', 'b.id', '=', 'lb.id')
            ->whereNull('it.deleted_at')->where('it.status', 'active')
            ->whereColumn('it.stocks', '<=', 'it.minimum_stock')
            ->get(['it.id', 'it.name', 'it.sku', 'it.stocks', 'it.minimum_stock', 'it.purchase_price', 'un.short_name as unit',
                   'vu.name as vendor', 'v.phone as vendor_phone', 'b.unit_cost as last_cost'])
            ->map(function ($r) {
                $r->stocks   = (float) $r->stocks;
                $r->shortfall = max((float) $r->minimum_stock - $r->stocks, 0);
                // Suggest topping up to twice the minimum, so the item isn't immediately low again.
                $r->reorder  = (int) ceil(max(2 * $r->minimum_stock - $r->stocks, 0));
                $r->cost     = (float) ($r->last_cost ?: $r->purchase_price);
                $r->reorder_value = $r->reorder * $r->cost;
                $r->cover    = $r->minimum_stock > 0 ? $r->stocks / $r->minimum_stock * 100 : 0;
                return $r;
            })
            ->sortBy('cover')->values();

        $totalItems = DB::table('inventory_items')->whereNull('deleted_at')->where('status', 'active')->count();

        return view('admin.reports.low_stock', compact('items', 'totalItems'));
    }

    public function deadStock(Request $request)
    {
        $days = in_array((int) $request->days, [30, 60, 90, 180], true) ? (int) $request->days : 90;
        $cutoff = now()->subDays($days);

        $lastSale = DB::table('stock_transactions')->where('type', 'OUT')
            ->groupBy('inventory_item_id')->select('inventory_item_id', DB::raw('MAX(created_at) last_sale'));
        $firstIn = DB::table('stock_transactions')->where('type', 'IN')
            ->groupBy('inventory_item_id')->select('inventory_item_id', DB::raw('MIN(created_at) first_in'));
        $value = DB::table('inventory_batches')->where('remaining_quantity', '>', 0)
            ->groupBy('inventory_item_id')->select('inventory_item_id', DB::raw('SUM(remaining_quantity * unit_cost) value'));

        $dead = DB::table('inventory_items as it')
            ->leftJoin('inventory_units as un', 'un.id', '=', 'it.unit_id')
            ->leftJoinSub($lastSale, 'ls', 'ls.inventory_item_id', '=', 'it.id')
            ->leftJoinSub($firstIn, 'fi', 'fi.inventory_item_id', '=', 'it.id')
            ->leftJoinSub($value, 'bv', 'bv.inventory_item_id', '=', 'it.id')
            ->whereNull('it.deleted_at')
            ->where('it.stocks', '>', 0)
            ->where(function ($q) use ($cutoff) {
                // Never sold and held for longer than the window, or last sold before it.
                $q->where(fn ($w) => $w->whereNull('ls.last_sale')->where('fi.first_in', '<', $cutoff))
                  ->orWhere('ls.last_sale', '<', $cutoff);
            })
            ->get(['it.id', 'it.name', 'it.sku', 'it.stocks', 'un.short_name as unit', 'ls.last_sale', 'fi.first_in', DB::raw('COALESCE(bv.value,0) value')])
            ->map(function ($r) {
                $since = $r->last_sale ?: $r->first_in;
                $r->idle_days = $since ? (int) Carbon::parse($since)->diffInDays(now()) : null;
                $r->value = (float) $r->value;
                return $r;
            })
            ->sortByDesc('value')->values();

        $stockValue = Financials::stockValue();

        return view('admin.reports.dead_stock', compact('dead', 'days', 'stockValue'));
    }

    public function dailyClosing(Request $request)
    {
        $date = $request->filled('date') ? Carbon::parse($request->date) : today();
        $d    = $date->toDateString();

        $sumBy = fn ($type, $op) => DB::table('stock_transactions')->where('type', $type)
            ->whereRaw("DATE(created_at) $op ?", [$d])
            ->groupBy('inventory_item_id')->selectRaw('inventory_item_id, SUM(quantity) qty')->pluck('qty', 'inventory_item_id');

        $inBefore  = $sumBy('IN', '<');
        $outBefore = $sumBy('OUT', '<');
        $inToday   = $sumBy('IN', '=');
        $outToday  = $sumBy('OUT', '=');

        $avgCost = DB::table('inventory_batches')->groupBy('inventory_item_id')
            ->selectRaw('inventory_item_id, SUM(quantity * unit_cost) / NULLIF(SUM(quantity),0) avg_cost')->pluck('avg_cost', 'inventory_item_id');

        $closing = DB::table('inventory_items as it')
            ->leftJoin('inventory_units as un', 'un.id', '=', 'it.unit_id')
            ->whereNull('it.deleted_at')->orderBy('it.name')
            ->get(['it.id', 'it.name', 'it.sku', 'un.short_name as unit'])
            ->map(function ($r) use ($inBefore, $outBefore, $inToday, $outToday, $avgCost) {
                $r->opening = (float) ($inBefore[$r->id] ?? 0) - (float) ($outBefore[$r->id] ?? 0);
                $r->in      = (float) ($inToday[$r->id] ?? 0);
                $r->out     = (float) ($outToday[$r->id] ?? 0);
                $r->closing = $r->opening + $r->in - $r->out;
                $r->value   = $r->closing * (float) ($avgCost[$r->id] ?? 0);
                return $r;
            });

        $moved = $closing->filter(fn ($r) => $r->in > 0 || $r->out > 0)->count();

        return view('admin.reports.daily_closing', compact('closing', 'date', 'moved'));
    }
}
