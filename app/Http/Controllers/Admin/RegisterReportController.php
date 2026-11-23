<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ReportPeriod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Registers and partner reports (Phase 8 report clean-up):
 *  - Sales register: every tax invoice (project / service bills, product invoices, retail) and every credit note / return, with GST split.
 *  - Purchase register: every booked supplier bill with input GST and TDS.
 *  - Supplier performance: spend, on-time delivery and what is still owed, per supplier.
 *  - Contractor statement: work orders, RA bills, retention, TDS, payments and dues, per contractor.
 */
class RegisterReportController extends Controller
{
    private const CLIENT = "COALESCE(NULLIF(c.company_name, ''), u.name)";

    public function sales(Request $r)
    {
        $period = ReportPeriod::fromRequest($r, 'this_month');
        [$from, $to] = $period->range();
        $doc = fn ($table, $kind, $no, $date) => DB::table("$table as i")->leftJoin('clients as c', 'c.id', '=', 'i.client_id')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('i.is_final', 1)->where('i.status', '!=', 'cancelled')->whereBetween("i.$date", [$from, $to])
            ->selectRaw("'$kind' kind, i.id, i.$no no, i.$date d, " . self::CLIENT . " party, c.gstin, i.taxable_amount taxable, i.cgst, i.sgst, i.igst, i.grand_total total, i.irn");
        $rows = $doc('service_invoices', 'Project / service bill', 'invoice_no', 'invoice_date')->get()
            ->concat($doc('invoices', 'Product invoice', 'invoice_no', 'invoice_date')->get())
            ->concat(DB::table('retail_orders as o')->leftJoin('partners as p', 'p.id', '=', 'o.partner_id')->whereNotNull('o.invoice_no')->whereBetween('o.invoice_date', [$from, $to])
                ->selectRaw("'Retail' kind, o.id, o.invoice_no no, o.invoice_date d, COALESCE(p.firm, o.customer_name) party, o.customer_gstin gstin, o.taxable_amount taxable, o.cgst, o.sgst, o.igst, o.grand_total total, NULL irn")->get())
            ->concat(DB::table('credit_notes as n')->leftJoin('clients as c', 'c.id', '=', 'n.client_id')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
                ->where('n.status', 'active')->whereBetween('n.credit_date', [$from, $to])
                ->selectRaw("'Credit note' kind, n.id, n.credit_note_no no, n.credit_date d, " . self::CLIENT . " party, c.gstin, -n.taxable_amount taxable, -n.cgst cgst, -n.sgst sgst, -n.igst igst, -n.grand_total total, NULL irn")->get())
            ->concat(DB::table('retail_returns as x')->join('retail_orders as o', 'o.id', '=', 'x.retail_order_id')->whereBetween('x.return_date', [$from, $to])
                ->selectRaw("'Retail return' kind, x.id, x.return_no no, x.return_date d, o.customer_name party, o.customer_gstin gstin, -x.taxable taxable,
                    CASE WHEN o.igst = 0 THEN -ROUND(x.gst / 2, 2) ELSE 0 END cgst, CASE WHEN o.igst = 0 THEN -(x.gst - ROUND(x.gst / 2, 2)) ELSE 0 END sgst,
                    CASE WHEN o.igst = 0 THEN 0 ELSE -x.gst END igst, -x.total total, NULL irn")->get())
            ->sortBy([['d', 'asc'], ['no', 'asc']])->values();
        // Mobilisation-advance bills carry GST but are booked as a client advance (a liability), not revenue - show them as their own type
        $advanceIds = DB::table('billing_milestones')->where('invoice_type', 'service')->where('is_advance', true)->pluck('invoice_id')->all();
        $rows->each(function ($x) use ($advanceIds) {
            if ($x->kind === 'Project / service bill' && in_array($x->id, $advanceIds)) {
                $x->kind = 'Advance bill';
            }
        });
        // How the register's taxable value ties to revenue in the books
        $tie = ['advances' => (float) $rows->where('kind', 'Advance bill')->sum('taxable'),
            'post_tax_discounts' => (float) $rows->where('kind', 'Product invoice')->sum(fn ($x) => (float) $x->taxable - ((float) $x->total - (float) $x->cgst - (float) $x->sgst - (float) $x->igst))];
        $tie['revenue'] = (float) $rows->sum('taxable') - $tie['advances'] - $tie['post_tax_discounts'];
        if ($r->filled('kind')) {
            $rows = $rows->where('kind', $r->kind)->values();
        }

        return view('admin.reports.sales_register', ['period' => $period, 'rows' => $rows, 'tie' => $tie,
            'kinds' => ['Project / service bill', 'Advance bill', 'Product invoice', 'Retail', 'Credit note', 'Retail return']]);
    }

    public function purchases(Request $r)
    {
        $period = ReportPeriod::fromRequest($r, 'this_month');
        [$from, $to] = $period->range();
        $rows = DB::table('vendor_bills as b')->join('inventory_vendors as v', 'v.id', '=', 'b.inventory_vendor_id')->join('users as u', 'u.id', '=', 'v.user_id')
            ->leftJoin('purchase_orders as po', 'po.id', '=', 'b.purchase_order_id')->leftJoin('projects as p', 'p.id', '=', 'b.project_id')
            ->whereNull('b.deleted_at')->whereIn('b.status', ['approved', 'partially_paid', 'paid'])->whereBetween('b.vendor_invoice_date', [$from, $to])
            ->orderBy('b.vendor_invoice_date')->orderBy('b.bill_no')
            ->get(['b.id', 'b.bill_no', 'b.vendor_invoice_no', 'b.vendor_invoice_date', 'u.name as supplier', 'v.gstin', 'po.po_number', 'p.name as project',
                'b.taxable_amount', 'b.freight', 'b.cgst', 'b.sgst', 'b.igst', 'b.tds_amount', 'b.total', 'b.net_payable', 'b.paid_amount', 'b.match_status']);

        return view('admin.reports.purchase_register', compact('period', 'rows'));
    }

    public function suppliers(Request $r)
    {
        $period = ReportPeriod::fromRequest($r, 'this_fy');
        [$from, $to] = $period->range();
        $today = today()->toDateString();
        $rows = DB::table('inventory_vendors as v')->join('users as u', 'u.id', '=', 'v.user_id')->whereNull('v.deleted_at')->get(['v.id', 'v.user_id', 'v.inventory_vendor_id as code', 'u.name', 'v.grade', 'v.credit_days'])
            ->map(function ($v) use ($from, $to, $today) {
                $pos = DB::table('purchase_orders')->where('vendor_id', $v->id)->whereBetween('order_date', [$from, $to])->whereNotIn('status', ['cancelled', 'draft']);
                // on-time: first receipt on or before the promised date
                $deliveries = DB::table('purchase_orders as po')->where('po.vendor_id', $v->id)->whereBetween('po.order_date', [$from, $to])->whereNotNull('po.expected_delivery_date')
                    ->join('goods_receipts as g', 'g.purchase_order_id', '=', 'po.id')->groupBy('po.id', 'po.expected_delivery_date')
                    ->selectRaw('po.expected_delivery_date due, MIN(g.receipt_date) first')->get();
                $late = $deliveries->filter(fn ($d) => $d->first > $d->due);
                $bills = DB::table('vendor_bills')->where('inventory_vendor_id', $v->id)->whereNull('deleted_at')->whereIn('status', ['approved', 'partially_paid', 'paid']);

                return (object) ['id' => $v->id, 'user_id' => $v->user_id, 'code' => $v->code, 'name' => $v->name, 'grade' => $v->grade,
                    'pos' => (clone $pos)->count(), 'ordered' => (float) (clone $pos)->sum('total_amount'),
                    'delivered' => $deliveries->count(), 'on_time_pct' => $deliveries->count() ? round(($deliveries->count() - $late->count()) / $deliveries->count() * 100) : null,
                    'avg_delay' => $late->count() ? round($late->avg(fn ($d) => Carbon::parse($d->due)->diffInDays(Carbon::parse($d->first)))) : 0,
                    'open_pos' => DB::table('purchase_orders')->where('vendor_id', $v->id)->whereIn('status', ['approved', 'partially_received'])->count(),
                    'billed' => (float) (clone $bills)->whereBetween('vendor_invoice_date', [$from, $to])->sum('total'),
                    'outstanding' => (float) (clone $bills)->selectRaw('COALESCE(SUM(net_payable - paid_amount), 0) o')->value('o'),
                    'overdue' => (float) (clone $bills)->whereNotNull('due_date')->where('due_date', '<', $today)->selectRaw('COALESCE(SUM(net_payable - paid_amount), 0) o')->value('o'),
                    'mismatches' => (clone $bills)->where('match_status', 'mismatch')->count()];
            })->sortByDesc('ordered')->values();

        return view('admin.reports.supplier_performance', compact('period', 'rows'));
    }

    public function contractors(Request $r)
    {
        $period = ReportPeriod::fromRequest($r, 'this_fy');
        [$from, $to] = $period->range();
        $rows = DB::table('vendors as v')->join('users as u', 'u.id', '=', 'v.user_id')->leftJoin('vendor_categories as c', 'c.id', '=', 'v.vendor_category_id')
            ->whereNull('v.deleted_at')->get(['v.id', 'v.vendor_id as code', 'u.name', 'c.name as trade'])
            ->map(function ($v) use ($from, $to) {
                $wos = DB::table('work_orders')->where('vendor_id', $v->id)->whereNull('deleted_at')->whereNotIn('status', ['cancelled', 'draft']);
                $woIds = (clone $wos)->pluck('id');
                $ra = DB::table('ra_bills')->whereIn('work_order_id', $woIds)->whereNotIn('status', ['draft', 'rejected']);
                $raPeriod = (clone $ra)->whereBetween('period_to', [$from, $to]);
                $approved = (clone $ra)->whereIn('status', ['accounts_verified', 'partially_paid', 'paid']);   // booked by accounts = payable

                return (object) ['id' => $v->id, 'code' => $v->code, 'name' => $v->name, 'trade' => $v->trade,
                    'work_orders' => $woIds->count(), 'wo_value' => (float) (clone $wos)->sum('value'),
                    'ra_count' => (clone $raPeriod)->count(), 'certified' => (float) (clone $raPeriod)->sum('gross_amount'),
                    'retention' => (float) (clone $ra)->sum('retention_amount'), 'tds' => (float) (clone $raPeriod)->sum('tds_amount'),
                    'paid' => (float) DB::table('subcontract_payments')->whereIn('work_order_id', $woIds)->whereBetween('payment_date', [$from, $to])->sum('amount'),
                    'due' => (float) (clone $approved)->selectRaw('COALESCE(SUM(net_payable - paid_amount), 0) d')->value('d'),
                    'pending' => (clone $ra)->whereNotIn('status', ['accounts_verified', 'partially_paid', 'paid'])->count(),
                    'progress' => (float) (clone $wos)->sum('value') > 0 ? round((float) (clone $ra)->sum('gross_amount') / (float) (clone $wos)->sum('value') * 100) : null];
            })->filter(fn ($x) => $x->work_orders > 0 || $x->paid > 0)->sortByDesc('wo_value')->values();

        return view('admin.reports.contractor_statement', compact('period', 'rows'));
    }
}
