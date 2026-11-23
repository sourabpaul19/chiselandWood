<?php

namespace Tests\Feature\Erp;

use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\Partner;
use App\Models\RetailOrder;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Services\RetailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Retail sales from POS to return, and the postings they make (perpetual inventory, Phase 8). */
class RetailAccountingTest extends TestCase
{
    private function ec(): int { return Warehouse::where('code', 'EC-PARK')->value('id'); }

    private function sell(array $lines, array $head = []): RetailOrder
    {
        $this->as('accounts@test.com');

        return app(RetailService::class)->save($head + ['channel' => 'counter', 'customer_name' => 'Test Buyer', 'customer_state' => 'WB', 'warehouse_id' => $this->ec(),
            'order_date' => today()->toDateString()], $lines);
    }

    public function test_a_counter_sale_posts_revenue_gst_cost_of_goods_and_stock(): void
    {
        $lamp = InventoryItem::where('sku', 'CW-RT-LGT-FL')->firstOrFail();
        $before = (float) DB::table('warehouse_stock')->where('warehouse_id', $this->ec())->where('inventory_item_id', $lamp->id)->value('quantity');

        $o = $this->sell([['inventory_item_id' => $lamp->id, 'quantity' => 1, 'discount_pct' => 10]]);
        $this->assertEqualsWithDelta(8280, $o->taxable_amount, 0.01);
        $this->assertEqualsWithDelta(8280 * 1.18, $o->grand_total, 0.01);
        $this->assertEquals($o->cgst, $o->sgst);                           // intra-state

        $svc = app(RetailService::class);
        $svc->confirm($o->fresh());
        $svc->dispatch($o->fresh('items'), ['dispatched_on' => today()->toDateString()]);
        $o->refresh();
        $this->assertMatchesRegularExpression('#^RTL/\d\d-\d\d/\d{4}$#', $o->invoice_no);
        $this->assertLessThanOrEqual(16, strlen($o->invoice_no));
        $this->assertEqualsWithDelta($before - 1, (float) DB::table('warehouse_stock')->where('warehouse_id', $this->ec())->where('inventory_item_id', $lamp->id)->value('quantity'), 0.001);

        $sale = JournalEntry::withoutGlobalScope('company')->where('source_type', RetailOrder::class)->where('source_id', $o->id)->firstOrFail();
        $this->assertEqualsWithDelta($o->grand_total, $sale->amount, 0.01);
        $move = StockLedger::where('reference_type', 'retail_order')->where('reference_id', $o->id)->where('type', 'sale')->firstOrFail();
        $cogs = JournalEntry::withoutGlobalScope('company')->where('source_type', StockLedger::class)->where('source_id', $move->id)->with('lines.account')->firstOrFail();
        $this->assertEqualsWithDelta($o->cogs, $cogs->lines->firstWhere('account.system_key', 'cogs')->debit, 0.01);
        $this->assertEqualsWithDelta($o->cogs, $cogs->lines->firstWhere('account.system_key', 'inventory')->credit, 0.01);
    }

    public function test_a_refund_leaves_a_paid_order_settled(): void
    {
        $item = InventoryItem::where('sku', 'CW-RT-SDT-MW')->firstOrFail();
        $svc = app(RetailService::class);
        $o = $this->sell([['inventory_item_id' => $item->id, 'quantity' => 2, 'discount_pct' => 0]]);
        $svc->confirm($o->fresh());
        $svc->dispatch($o->fresh('items'), ['dispatched_on' => today()->toDateString()]);
        $svc->pay($o->fresh(), ['payment_date' => today()->toDateString(), 'amount' => $o->fresh()->grand_total, 'mode' => 'Cash']);
        $o = $o->fresh('items.item');
        $svc->return($o, [$o->items->first()->id => 1], 'refund', 'Cash', null, 'test');
        $this->assertEqualsWithDelta(0, $o->fresh()->balance(), 0.01);
    }

    public function test_dealer_credit_limit_blocks_confirmation(): void
    {
        $patna = Partner::where('firm', 'Patna Furnishing House')->firstOrFail();
        $dining = InventoryItem::where('sku', 'CW-RT-DIN-6T')->firstOrFail();
        $o = $this->sell([['inventory_item_id' => $dining->id, 'quantity' => 3]], ['channel' => 'dealer', 'partner_id' => $patna->id, 'customer_state' => 'BR', 'on_credit' => true]);
        $this->assertGreaterThan(0, $o->igst);                              // inter-state dealer
        $this->expectException(ValidationException::class);
        app(RetailService::class)->confirm($o->fresh());
    }

    public function test_pos_confirm_failure_keeps_nothing(): void
    {
        $patna = Partner::where('firm', 'Patna Furnishing House')->firstOrFail();
        $dining = InventoryItem::where('sku', 'CW-RT-DIN-6T')->firstOrFail();
        $count = RetailOrder::withoutGlobalScope('company')->count();
        $this->as('accounts@test.com')->post('/admin/retail/orders', ['channel' => 'dealer', 'partner_id' => $patna->id, 'customer_name' => 'Patna', 'customer_state' => 'BR',
            'warehouse_id' => $this->ec(), 'order_date' => today()->toDateString(), 'on_credit' => 1, 'confirm' => 1,
            'lines' => [['inventory_item_id' => $dining->id, 'quantity' => 3]]])->assertSessionHasErrors('credit');
        $this->assertSame($count, RetailOrder::withoutGlobalScope('company')->count());
    }

    public function test_salaries_cannot_be_booked_twice_for_a_payroll_month(): void
    {
        $month = DB::table('payroll_runs')->value('month');
        $cat = DB::table('expense_categories')->where('name', 'like', '%alar%')->value('id');
        if (!$month || !$cat) {
            $this->markTestSkipped('No payroll run / salary category in the demo data');
        }
        $this->as('accounts@test.com');
        $this->expectException(ValidationException::class);
        Expense::create(['expense_number' => 'EXP-TEST-1', 'expense_category_id' => $cat, 'expense_date' => $month . '-05', 'amount' => 1000, 'payment_method' => 'cash',
            'approval_status' => 'approved', 'is_approved' => 1]);
    }
}
