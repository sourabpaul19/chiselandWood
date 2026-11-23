<?php

namespace Tests\Feature\Erp;

use App\Models\Partner;
use App\Models\RetailOrder;
use App\Services\FinancialStatements;
use App\Services\Reports\Financials;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The books must always add up, and every sub-ledger must agree with the general ledger. */
class LedgerIntegrityTest extends TestCase
{
    private function gl(string $key): float
    {
        return round((float) DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.system_key', $key)->sum(DB::raw('l.debit - l.credit')), 2);
    }

    public function test_trial_balance_and_every_entry_balance(): void
    {
        $tb = DB::table('journal_lines')->selectRaw('ROUND(SUM(debit),2) d, ROUND(SUM(credit),2) c')->first();
        $this->assertEqualsWithDelta($tb->d, $tb->c, 0.01, 'Trial balance is out');
        $unbalanced = DB::table('journal_lines')->select('journal_entry_id')->groupBy('journal_entry_id')->havingRaw('ABS(SUM(debit) - SUM(credit)) > 0.005')->get()->count();
        $this->assertSame(0, $unbalanced, 'Some journal entries do not balance');
    }

    public function test_balance_sheet_balances(): void
    {
        $bs = app(FinancialStatements::class)->balanceSheet(Carbon::today());
        $this->assertEqualsWithDelta($bs['total_assets'], $bs['total_liabilities'], 1);
    }

    public function test_inventory_in_the_books_equals_fifo_stock_valuation(): void
    {
        $fifo = round((float) DB::table('inventory_batches')->sum(DB::raw('remaining_quantity * unit_cost')), 2);
        $this->assertEqualsWithDelta($fifo, $this->gl('inventory'), 1.0, 'GL inventory does not match the FIFO batches');
    }

    public function test_stock_ledger_matches_store_balances(): void
    {
        $drift = DB::table('warehouse_stock as w')
            ->whereRaw('ABS(w.quantity - (SELECT COALESCE(SUM(qty_in - qty_out),0) FROM stock_ledger s WHERE s.warehouse_id = w.warehouse_id AND s.inventory_item_id = w.inventory_item_id)) > 0.001')
            ->count();
        $this->assertSame(0, $drift);
        $this->assertSame(0, DB::table('warehouse_stock')->where('quantity', '<', -0.001)->count(), 'Negative stock');
    }

    public function test_retail_receivables_and_commission_reconcile(): void
    {
        $sources = [RetailOrder::class, \App\Models\RetailPayment::class, \App\Models\RetailReturn::class];
        $debtors = round((float) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('e.source_type', $sources)->where('a.system_key', 'debtors')->sum(DB::raw('l.debit - l.credit')), 2);
        $orders = RetailOrder::withoutGlobalScope('company')->get();
        $open = round($orders->whereIn('status', RetailOrder::INVOICED)->sum(fn ($o) => $o->balance()) - $orders->whereNotIn('status', RetailOrder::INVOICED)->sum('paid_amount'), 2);
        $this->assertEqualsWithDelta($open, $debtors, 0.01);

        $due = round(Partner::where('type', '!=', 'dealer')->get()->sum(fn ($p) => $p->commissionDue()), 2);
        $this->assertEqualsWithDelta($due, -$this->gl('commission_payable'), 0.01);
    }

    public function test_dashboard_profit_is_the_ledger_profit(): void
    {
        $from = '2026-04-01';
        $to = today()->toDateString();
        $gl = app(FinancialStatements::class)->profitAndLoss(Carbon::parse($from), Carbon::parse($to))['net_profit'];
        $this->assertEqualsWithDelta($gl, Financials::summary($from, $to)['net_profit'], 1);
    }

    public function test_profit_is_additive_across_periods(): void
    {
        $fs = app(FinancialStatements::class);
        $d = fn ($s) => Carbon::parse($s);
        $all = $fs->profitAndLoss($d('2026-04-01'), $d('2026-11-15'))['net_profit'];
        $parts = $fs->profitAndLoss($d('2026-04-01'), $d('2026-08-31'))['net_profit'] + $fs->profitAndLoss($d('2026-09-01'), $d('2026-11-15'))['net_profit'];
        $this->assertEqualsWithDelta($all, $parts, 1);
    }
}
