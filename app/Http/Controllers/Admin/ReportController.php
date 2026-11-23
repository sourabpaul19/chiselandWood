<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FinanceControls;
use App\Services\Reports\Financials;
use App\Support\Access;
use App\Support\ReportPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Reports home: every report once, grouped by purpose, each with a live headline number.
 * Cards the person cannot open (by their role's permissions) are not shown.
 * Phase 8 clean-up: the old invoice-only P&L, balance sheet, cash flow, receivables, ageing, GST liability, revenue trend and
 * financial summary pages now redirect to the ledger-based reports listed here.
 */
class ReportController extends Controller
{
    public function index(FinanceControls $fc)
    {
        $fy = ReportPeriod::preset('this_fy');
        $from = $fy->from->toDateString();
        $today = now()->toDateString();
        $fin = Financials::summary($from, $today);
        $open = $fc->openInvoices()->filter(fn ($r) => $r->due > 0.009);
        $lowStock = DB::table('inventory_items')->whereNull('deleted_at')->where('status', 'active')->whereColumn('stocks', '<=', 'minimum_stock')->count();
        $billsOwed = (float) DB::table('vendor_bills')->whereNull('deleted_at')->whereIn('status', ['approved', 'partially_paid', 'paid'])->selectRaw('COALESCE(SUM(net_payable - paid_amount), 0) v')->value('v');
        $contractorDue = (float) DB::table('ra_bills')->whereIn('status', ['accounts_verified', 'partially_paid'])->selectRaw('COALESCE(SUM(net_payable - paid_amount), 0) v')->value('v');
        $gstMonth = ReportPeriod::preset('last_month');
        $outputGstLastMonth = (float) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('a.system_key', ['output_cgst', 'output_sgst', 'output_igst'])->whereBetween('e.entry_date', $gstMonth->range())->sum(DB::raw('l.credit - l.debit'));
        $fyLabel = ReportPeriod::fyLabel(now());
        $m = fn ($v) => inr_short($v);
        $count = fn ($q) => (string) $q;

        // [route, icon, title, what it answers, headline label, headline value]
        $groups = [
            'Profit & financial statements' => [
                ['admin.financials.profit-loss', 'fa-scale-balanced', 'Profit & loss', 'Income and expenses from the books, by group, for any period or company.', "Net profit $fyLabel", $m($fin['net_profit'])],
                ['admin.financials.balance-sheet', 'fa-building-columns', 'Balance sheet', 'Assets, liabilities and equity - including stock and advances - on any date.', 'Stock in the books', $m(Financials::stockValue())],
                ['admin.financials.trial-balance', 'fa-list-ol', 'Trial balance', 'Every account\'s opening, movements and closing balance.', 'Accounts', $count(DB::table('accounts')->count())],
                ['admin.reports.monthly_profit', 'fa-chart-column', 'Monthly profit', 'Revenue, cost and profit month by month.', 'Gross margin', number_format($fin['gross_margin'], 1) . '%'],
                ['admin.reports.year_comparison', 'fa-code-compare', 'Year comparison', 'This financial year against last, month for month.', "Revenue $fyLabel", $m($fin['net_revenue'])],
                ['admin.project-pl.index', 'fa-compass-drafting', 'Project P&L', 'Budget, actual and forecast margin for every project.', 'Live projects', $count(DB::table('projects')->whereNull('deleted_at')->count())],
                ['admin.reports.expense_category', 'fa-receipt', 'Expenses by category', 'Day-to-day expenses by category, against the last period.', "Overheads $fyLabel", $m($fin['expenses'])],
            ],
            'Cash & receivables' => [
                ['admin.collections.index', 'fa-hand-holding-dollar', 'Collections & ageing', 'Who owes what - project, product and retail invoices - by age, with statements.', 'Due now', $m($open->sum('due'))],
                ['admin.cash-flow.index', 'fa-money-bill-trend-up', 'Cash-flow forecast', 'Expected money in and out over the next 13 weeks.', 'Over 30 days late', $m($open->where('days', '>', 30)->sum('due'))],
                ['admin.bank-book.index', 'fa-money-bill-transfer', 'Bank & cash book', 'Money in and out of each bank and cash account, with running balance.', 'Bank accounts', $count(DB::table('accounts')->where('is_bank', 1)->count())],
                ['admin.reports.profit.client', 'fa-users', 'Profit by client', 'Which product clients bring in the most profit.', 'Clients billed', $count(DB::table('invoices')->where('is_final', 1)->distinct()->count('client_id'))],
            ],
            'Sales & clients' => [
                ['admin.reports.lead_sources', 'fa-bullseye', 'Lead source analytics', 'Which sources bring the biggest, best-margin jobs - and which waste time.', 'Open leads', $count(DB::table('leads')->whereNull('deleted_at')->whereNull('converted_at')->count())],
                ['admin.retail.index', 'fa-store', 'Experience centre', 'Walk-in funnel, conversion, ticket size, categories and salespeople.', 'Walk-ins', $count(DB::table('walk_ins')->count())],
            ],
            'GST & tax' => [
                ['admin.reports.sales_register', 'fa-file-invoice', 'Sales register', 'Every tax invoice, advance bill, credit note and retail return, with the GST split.', 'Output GST last month', $m($outputGstLastMonth)],
                ['admin.reports.purchase_register', 'fa-file-import', 'Purchase register', 'Every supplier bill with input GST and TDS.', 'Supplier bills', $count(DB::table('vendor_bills')->whereNull('deleted_at')->count())],
                ['admin.gst-summary.index', 'fa-percent', 'GST summary', 'Output GST less input credit, month by month, from the books.', "Collected $fyLabel", $m($fin['gst_collected'])],
                ['admin.reports.gstr1', 'fa-file-lines', 'GSTR-1', 'Outward supplies: B2B, B2C, credit notes, HSN and rate summary.', 'Return', 'GSTR-1'],
                ['admin.reports.gst.wise', 'fa-layer-group', 'Rate-wise sales', 'Taxable value and tax by GST slab.', 'Billed incl. GST', $m($fin['sales_incl_gst'])],
                ['admin.tds.index', 'fa-landmark', 'TDS', 'TDS deducted on contractors, suppliers and salaries, and what is still to deposit.', 'Sections', '194C · 194Q · 192'],
            ],
            'Suppliers, contractors & stock' => [
                ['admin.reports.supplier_performance', 'fa-truck-fast', 'Supplier performance', 'Spend, on-time delivery and what we owe each supplier.', 'Owed to suppliers', $m($billsOwed)],
                ['admin.reports.contractor_statement', 'fa-helmet-safety', 'Contractor statement', 'Work orders, RA bills, retention, TDS and dues per contractor.', 'Due to contractors', $m($contractorDue)],
                ['admin.reports.inventory.valuation', 'fa-boxes-stacked', 'Inventory valuation', 'Stock value at FIFO cost, by item and category.', 'Value', $m(Financials::stockValue())],
                ['admin.reports.low.stock', 'fa-triangle-exclamation', 'Low stock & reorder', 'Items at or below minimum with suggested reorder quantities.', 'Items to reorder', $count($lowStock)],
                ['admin.reports.profit.product', 'fa-ranking-star', 'Profit by product', 'Best and worst earning products, with margins.', 'Basis', 'FIFO cost'],
                ['admin.reports.stock.aging', 'fa-clock-rotate-left', 'Stock ageing', 'How long stock on hand has been sitting.', 'Basis', 'FIFO batches'],
                ['admin.reports.dead.stock', 'fa-box-archive', 'Dead stock', 'Items that have not moved.', 'Window', '90 days'],
                ['admin.reports.daily.closing', 'fa-calendar-day', 'Daily stock closing', 'Opening, movements and closing stock for any day.', 'Date', now()->format('d M')],
            ],
            'People' => [
                ['admin.payroll.index', 'fa-wallet', 'Payroll', 'Monthly salary runs: gross, deductions, PF, ESI, TDS and net pay.', 'Employees', $count(DB::table('staff')->whereNull('deleted_at')->where('status', 'active')->count())],
                ['admin.hr.attendance', 'fa-calendar-check', 'Attendance register', 'Present, leave and loss-of-pay days per person per month.', 'Month', now()->format('M Y')],
            ],
        ];

        // only what this person may open
        $u = auth()->user();
        $groups = collect($groups)->map(fn ($cards) => array_values(array_filter($cards, function ($c) use ($u) {
            if (!Route::has($c[0])) {
                return false;
            }
            $perm = Access::permissionForRoute($c[0], 'GET');

            return $perm === null || $u->hasPermission($perm);
        })))->filter()->all();

        return view('admin.reports.index', compact('groups', 'fyLabel'));
    }
}
