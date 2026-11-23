<?php

namespace Database\Seeders;

use App\Models\ApprovalRequest;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryVendor;
use App\Models\MaterialIndent;
use App\Models\MaterialMovement;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Rfq;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Models\Warehouse;
use App\Services\ApprovalService;
use App\Services\ProcurementService;
use App\Services\StockService;
use App\Services\ThreeWayMatch;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Demo procurement / stock / payables, run through the real services as the right people:
 *  - locations: experience centre + site stores; supplier profiles; allowed wastage per category
 *  - Mitra project: indent (over budget, approved) -> RFQ to 3 vendors -> award L1 -> PO approved -> GRN with rejects
 *    -> issue to site beyond plan (wastage alert) -> vendor bill with a three-way mismatch
 *  - Agarwal project: transfer to site store, issue, return; an indent waiting for approval
 *  - an older PO billed, matched, approved and part paid
 * Run: php artisan db:seed --class=DemoProcurementSeeder (skips if indents exist)
 */
class DemoProcurementSeeder extends Seeder
{
    public function run(): void
    {
        if (MaterialIndent::exists()) {
            $this->command?->info('Procurement demo data already present.');

            return;
        }
        $as = fn ($email) => Auth::setUser(User::where('email', $email)->firstOrFail());
        $approvals = app(ApprovalService::class);
        $proc = app(ProcurementService::class);
        $stock = app(StockService::class);
        $central = StockService::defaultWarehouseId();
        $company = DB::table('companies')->where('is_default', true)->value('id');
        $mitra = Project::where('name', 'like', '%Mitra residence%')->first();
        $agarwal = Project::where('name', 'Agarwal Enterprises Office Fit-out')->first();

        /* ---------- Locations ---------- */
        $wh = fn ($code, $name, $type, $project = null, $addr = null) => Warehouse::firstOrCreate(['code' => $code], ['company_id' => $company, 'name' => $name, 'type' => $type,
            'project_id' => $project, 'address' => $addr, 'status' => 'active', 'manager_user_id' => User::where('email', 'pm@test.com')->value('id')]);
        $wh('EC-PARK', 'Experience Centre, Park Street', 'experience_centre', null, '42 Park Street, Kolkata');
        $siteMitra = $mitra ? $wh('SITE-MITRA', 'Site store - Mitra residence', 'site', $mitra->id, 'Hindustan Park, Kolkata') : null;
        $siteAgarwal = $agarwal ? $wh('SITE-AGRWL', 'Site store - Agarwal office', 'site', $agarwal->id, 'Camac Street, Kolkata') : null;
        $wh('TRANSIT', 'Goods in transit', 'transit');

        /* ---------- Allowed wastage + items the estimates need ---------- */
        foreach (['Plywood' => 5, 'MDF' => 5, 'Veneer' => 10, 'Laminates' => 8, 'Paints' => 3, 'Hinges' => 1, 'Channels' => 1] as $cat => $pct) {
            DB::table('inventory_categories')->where('name', $cat)->update(['allowed_wastage_pct' => $pct]);
        }
        $surfaces = DB::table('inventory_categories')->where('name', 'Surfaces')->value('id');
        $tilesCat = DB::table('inventory_categories')->insertGetId(['name' => 'Tiles', 'slug' => 'tiles', 'parent_id' => $surfaces, 'status' => 'active', 'allowed_wastage_pct' => 7, 'created_at' => now(), 'updated_at' => now()]);
        $elecCat = DB::table('inventory_categories')->insertGetId(['name' => 'Electrical', 'slug' => 'electrical', 'parent_id' => null, 'status' => 'active', 'allowed_wastage_pct' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $sqft = DB::table('inventory_units')->where('name', 'like', 'Square%')->value('id')
            ?? DB::table('inventory_units')->insertGetId(['name' => 'Square Feet', 'short_name' => 'sq.ft', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $pcs = DB::table('inventory_units')->where('name', 'Piece')->value('id');
        $mk = function ($name, $sku, $unit, $cat, $parent, $price, $gst, $hsn) {
            $id = DB::table('inventory_items')->insertGetId(['name' => $name, 'sku' => $sku, 'unit_id' => $unit, 'brand_id' => DB::table('inventory_brands')->value('id'),
                'description' => $name, 'stocks' => 0, 'purchase_price' => $price, 'standard_rate' => $price, 'selling_price' => round($price * 1.3), 'gst_rate' => $gst,
                'discount_type' => 'percent', 'discount_value' => 0, 'minimum_stock' => 0, 'reorder_point' => 0, 'hsn_code' => $hsn, 'lead_time_days' => 5,
                'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('inventory_item_category')->insert([['inventory_item_id' => $id, 'inventory_category_id' => $parent, 'type' => 'category'],
                ['inventory_item_id' => $id, 'inventory_category_id' => $cat, 'type' => 'sub_category']]);
            DB::table('warehouse_stock')->insert(['warehouse_id' => StockService::defaultWarehouseId(), 'inventory_item_id' => $id, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        };
        $tile = $mk('Kajaria Vitrified Tile 600x600 (matt)', 'TIL-KAJ-6060', $sqft, $tilesCat, $surfaces, 66, 18, '6907');
        $led = $mk('Philips Slim LED Panel 15W', 'ELE-PHL-15W', $pcs, $elecCat, $elecCat, 760, 18, '9405');
        DB::table('rate_items')->where('name', 'Vitrified tile 600x600')->update(['inventory_item_id' => $tile]);
        DB::table('rate_items')->where('name', 'LED panel 15W')->update(['inventory_item_id' => $led]);
        DB::table('inventory_items')->whereIn('id', [1, 2, 5])->update(['reorder_point' => 20, 'max_stock' => 120, 'lead_time_days' => 4]);

        /* ---------- Supplier profiles ---------- */
        $profiles = [
            ['pan' => 'AAACG4521K', 'credit_days' => 30, 'grade' => 'A', 'quality_rating' => 5, 'delivery_rating' => 4, 'price_rating' => 4, 'credit_rating' => 5, 'bank_name' => 'HDFC Bank', 'bank_account' => '50200012345678', 'ifsc' => 'HDFC0000045'],
            ['pan' => 'AABCH7731L', 'credit_days' => 21, 'grade' => 'B', 'quality_rating' => 4, 'delivery_rating' => 4, 'price_rating' => 3, 'credit_rating' => 4, 'bank_name' => 'ICICI Bank', 'bank_account' => '001405503321', 'ifsc' => 'ICIC0000014', 'tds_applicable' => true, 'tds_rate' => 0.1],
            ['pan' => 'AAFCK2208M', 'credit_days' => 15, 'grade' => 'B', 'quality_rating' => 4, 'delivery_rating' => 3, 'price_rating' => 5, 'credit_rating' => 3, 'bank_name' => 'State Bank of India', 'bank_account' => '38811122233', 'ifsc' => 'SBIN0001234'],
            ['pan' => 'ABDPM9134Q', 'credit_days' => 7, 'grade' => 'C', 'quality_rating' => 3, 'delivery_rating' => 2, 'price_rating' => 4, 'credit_rating' => 2, 'bank_name' => 'Axis Bank', 'bank_account' => '917020045678912', 'ifsc' => 'UTIB0000102'],
        ];
        foreach (InventoryVendor::orderBy('id')->get() as $i => $v) {
            if (isset($profiles[$i])) {
                $v->update($profiles[$i] + ['gst_treatment' => 'registered', 'approval_status' => 'approved']);
            }
        }
        $vendors = InventoryVendor::orderBy('id')->get();

        if ($mitra && $siteMitra) {
            /* ---------- 1. Indent (PM) - over budget on tiles ---------- */
            $as('pm@test.com');
            $wbsFloor = DB::table('project_wbs')->where('project_id', $mitra->id)->where('name', 'Flooring')->value('id');
            $planTile = DB::table('procurement_plan_items')->where('project_id', $mitra->id)->where('name', 'like', 'Vitrified%')->first();
            $planLed = DB::table('procurement_plan_items')->where('project_id', $mitra->id)->where('name', 'like', 'LED%')->first();
            $ind = MaterialIndent::create(['company_id' => $company, 'project_id' => $mitra->id, 'wbs_id' => $wbsFloor, 'warehouse_id' => $siteMitra->id,
                'required_by' => today()->addDays(6), 'priority' => 'urgent', 'notes' => 'Living & dining flooring + light fittings. Matt finish only.',
                'over_budget_reason' => 'Client extended tiles into the balcony (approx 40 sq ft) - variation to follow.', 'status' => 'draft']);
            $ind->items()->create(['inventory_item_id' => $tile, 'procurement_plan_item_id' => $planTile?->id, 'description' => 'Kajaria Vitrified Tile 600x600 (matt)', 'quantity' => 600, 'uom' => 'sq.ft', 'estimated_rate' => 66]);
            $ind->items()->create(['inventory_item_id' => $led, 'procurement_plan_item_id' => $planLed?->id, 'description' => 'Philips Slim LED Panel 15W', 'quantity' => 18, 'uom' => 'nos', 'estimated_rate' => 760]);
            $ind = $proc->evaluate($ind);
            $req = $approvals->submit('indent', $ind->fresh('project'));
            $as('director@test.com');   // PM raised it, so the Director (Super Admin override not needed - Director holds no PM role) approves via override path
            if ($req) {
                $approvals->decide($req, User::where('email', 'admin@test.com')->first(), 'approved', 'Balcony extension agreed with client - go ahead.');
            }

            /* ---------- 2. RFQ to 3 vendors, award L1 ---------- */
            $as('purchase@test.com');
            $ind->refresh()->load('items');
            $rfq = Rfq::create(['company_id' => $company, 'title' => 'Tiles & LED panels - Mitra residence', 'indent_id' => $ind->id, 'project_id' => $mitra->id,
                'warehouse_id' => $siteMitra->id, 'quote_due_date' => today()->subDay(), 'required_by' => $ind->required_by, 'status' => 'sent',
                'terms' => "Rates exclusive of GST.\nDelivery to site, unloading included.\nQuote valid for 30 days."]);
            foreach ($ind->items as $it) {
                $rfq->items()->create(['inventory_item_id' => $it->inventory_item_id, 'indent_item_id' => $it->id, 'description' => $it->description, 'quantity' => $it->quantity, 'uom' => $it->uom]);
            }
            $rfq->load('items');
            $quotes = [[$vendors[0], [64, 745], 1500, 4, 30, '1 year manufacturing defects'], [$vendors[1], [61, 770], 2500, 7, 21, '1 year'], [$vendors[2], [67, 735], 0, 3, 15, '6 months']];
            foreach ($quotes as [$v, $rates, $freight, $days, $credit, $warranty]) {
                $rv = $rfq->vendors()->create(['inventory_vendor_id' => $v->id, 'status' => 'quoted', 'freight' => $freight, 'delivery_days' => $days, 'credit_days' => $credit,
                    'warranty' => $warranty, 'valid_until' => today()->addDays(25)]);
                foreach ($rfq->items as $k => $ri) {
                    $rv->quotes()->create(['rfq_item_id' => $ri->id, 'rate' => $rates[$k], 'gst_rate' => 18]);
                }
                $rv->setRelation('rfq', $rfq);
                $rv->recalc();
            }
            $rfq->update(['status' => 'quotes_in']);
            $rfq->load(['vendors.vendor', 'items.item', 'indent.items']);
            $l1 = $proc->lowest($rfq);
            $po = $proc->award($rfq, $l1, null);

            /* ---------- 3. PO approval (Purchase raised -> Director signs off above ₹1 lakh if needed) ---------- */
            $po->load('vendor');
            $preq = $approvals->submit('purchase_order', $po);
            if ($preq) {
                $approvals->decide($preq, User::where('email', 'admin@test.com')->first(), 'approved', 'L1 vendor, rates in line with the rate library.');
            }

            /* ---------- 4. GRN into the site store: 590 accepted, 10 rejected (chipped) ---------- */
            $as('pm@test.com');
            $po->refresh()->load('items');
            $grn = GoodsReceipt::create(['receipt_number' => 'GR-' . now()->format('YmdHis'), 'purchase_order_id' => $po->id, 'vendor_id' => $po->vendor_id,
                'warehouse_id' => $siteMitra->id, 'challan_no' => 'DC/2611/0447', 'receipt_date' => today()->subDays(1), 'created_by' => Auth::id()]);
            foreach ($po->items as $pi) {
                $acc = $pi->inventory_item_id === $tile ? 590 : (float) $pi->quantity;
                $rej = $pi->inventory_item_id === $tile ? 10 : 0;
                GoodsReceiptItem::create(['goods_receipt_id' => $grn->id, 'purchase_order_item_id' => $pi->id, 'inventory_item_id' => $pi->inventory_item_id,
                    'received_quantity' => $acc, 'rejected_quantity' => $rej, 'unit_cost' => $pi->unit_price, 'selling_price' => $pi->unit_price * 1.3, 'total' => $acc * $pi->unit_price]);
                $pi->increment('received_quantity', $acc);
                InventoryItem::where('id', $pi->inventory_item_id)->increment('stocks', $acc);
                StockTransaction::create(['inventory_item_id' => $pi->inventory_item_id, 'type' => 'IN', 'quantity' => $acc, 'reference_type' => 'goods_receipt',
                    'reference_id' => $grn->id, 'note' => 'Goods Receipt #' . $grn->receipt_number]);
                InventoryBatch::create(['inventory_item_id' => $pi->inventory_item_id, 'quantity' => $acc, 'remaining_quantity' => $acc, 'unit_cost' => $pi->unit_price,
                    'selling_price' => $pi->unit_price * 1.3, 'reference_type' => 'goods_receipt', 'reference_id' => $grn->id]);
            }
            $po->update(['status' => 'partially_received']);

            /* ---------- 5. Issue to site - tiles beyond plan (wastage alert) ---------- */
            $issue = MaterialMovement::create(['company_id' => $company, 'type' => 'issue', 'movement_date' => today(), 'from_warehouse_id' => $siteMitra->id,
                'project_id' => $mitra->id, 'wbs_id' => $wbsFloor, 'cost_code_id' => DB::table('project_wbs')->where('id', $wbsFloor)->value('cost_code_id'),
                'indent_id' => $ind->id, 'received_by' => 'Bablu Mondal (tile mason)', 'purpose' => 'Living, dining & balcony flooring']);
            $stock->postMovement($issue, [['inventory_item_id' => $tile, 'quantity' => 575, 'note' => 'Incl. balcony'], ['inventory_item_id' => $led, 'quantity' => 12]]);
            $back = MaterialMovement::create(['company_id' => $company, 'type' => 'return', 'movement_date' => today(), 'from_warehouse_id' => $siteMitra->id,
                'to_warehouse_id' => $siteMitra->id, 'project_id' => $mitra->id, 'wbs_id' => $wbsFloor, 'purpose' => 'Uncut boxes returned to site store']);
            $stock->postMovement($back, [['inventory_item_id' => $tile, 'quantity' => 5]]);

            /* ---------- 6. Vendor bill for 600 sq ft while 590 were accepted -> mismatch ---------- */
            $as('accounts@test.com');
            $bill = VendorBill::create(['company_id' => $company, 'inventory_vendor_id' => $po->vendor_id, 'vendor_invoice_no' => 'INV/26-27/1184', 'vendor_invoice_date' => today(),
                'purchase_order_id' => $po->id, 'project_id' => $mitra->id, 'due_date' => today()->addDays($po->vendor->credit_days ?? 30), 'freight' => (float) $po->freight,
                'tds_rate' => $po->vendor->tds_applicable ? (float) $po->vendor->tds_rate : 0, 'status' => 'draft']);
            foreach ($po->items as $pi) {
                $bill->items()->create(['purchase_order_item_id' => $pi->id, 'inventory_item_id' => $pi->inventory_item_id, 'description' => InventoryItem::find($pi->inventory_item_id)->name,
                    'quantity' => $pi->quantity, 'rate' => $pi->unit_price, 'gst_rate' => $pi->gst_rate, 'amount' => round($pi->quantity * $pi->unit_price, 2)]);
            }
            $this->totals($bill);
            app(ThreeWayMatch::class)->run($bill);
        }

        /* ---------- Agarwal: transfer to site store, issue, return; pending indent ---------- */
        if ($agarwal && $siteAgarwal) {
            $as('pm@test.com');
            $tr = MaterialMovement::create(['company_id' => $company, 'type' => 'transfer', 'movement_date' => today()->subDays(5), 'from_warehouse_id' => $central,
                'to_warehouse_id' => $siteAgarwal->id, 'project_id' => $agarwal->id, 'purpose' => 'Workstation carcass material']);
            $stock->postMovement($tr, [['inventory_item_id' => 1, 'quantity' => 12], ['inventory_item_id' => 5, 'quantity' => 8]]);
            $is = MaterialMovement::create(['company_id' => $company, 'type' => 'issue', 'movement_date' => today()->subDays(4), 'from_warehouse_id' => $siteAgarwal->id,
                'project_id' => $agarwal->id, 'wbs_id' => DB::table('project_wbs')->where('project_id', $agarwal->id)->where('name', 'Furniture')->value('id'),
                'received_by' => 'Ratan Das (carpenter)', 'purpose' => 'Workstations - bay 1']);
            $stock->postMovement($is, [['inventory_item_id' => 1, 'quantity' => 10], ['inventory_item_id' => 5, 'quantity' => 8]]);
            $ret = MaterialMovement::create(['company_id' => $company, 'type' => 'return', 'movement_date' => today()->subDays(1), 'from_warehouse_id' => $siteAgarwal->id,
                'to_warehouse_id' => $siteAgarwal->id, 'project_id' => $agarwal->id, 'purpose' => 'Offcut sheet returned']);
            $stock->postMovement($ret, [['inventory_item_id' => 1, 'quantity' => 1]]);
            $wst = MaterialMovement::create(['company_id' => $company, 'type' => 'wastage', 'movement_date' => today()->subDays(2), 'from_warehouse_id' => $central,
                'purpose' => 'Laminate sheets cracked in storage']);
            $stock->postMovement($wst, [['inventory_item_id' => 5, 'quantity' => 2]]);

            $as('sales@test.com');
            $ind2 = MaterialIndent::create(['company_id' => $company, 'project_id' => $agarwal->id, 'warehouse_id' => $siteAgarwal->id, 'required_by' => today()->addDays(10),
                'priority' => 'normal', 'notes' => 'Second bay workstations.', 'status' => 'draft']);
            $ind2->items()->create(['inventory_item_id' => 1, 'description' => 'Greenply BWP Plywood 18mm (8x4)', 'quantity' => 30, 'uom' => 'sheet', 'estimated_rate' => 3300]);
            $ind2->items()->create(['inventory_item_id' => 6, 'description' => 'Hettich Soft-Close Hinge', 'quantity' => 120, 'uom' => 'nos', 'estimated_rate' => 245]);
            $ind2 = $proc->evaluate($ind2);
            $ind2->update(['over_budget_reason' => 'Agarwal project has no procurement plan (created before C&W OS) - quantities from the workstation drawing.']);
            $approvals->submit('indent', $ind2->fresh('project'));
        }

        /* ---------- Older PO 1: billed, matched, approved, part paid ---------- */
        $po1 = PurchaseOrder::with('items', 'vendor')->where('status', 'received')->orderBy('id')->first();
        if ($po1) {
            $as('accounts@test.com');
            $b = VendorBill::create(['company_id' => $company, 'inventory_vendor_id' => $po1->vendor_id, 'vendor_invoice_no' => 'GPL/2026/0611', 'vendor_invoice_date' => $po1->order_date ?? today()->subDays(140),
                'purchase_order_id' => $po1->id, 'project_id' => $po1->project_id, 'due_date' => today()->subDays(5), 'status' => 'draft', 'tds_rate' => 0]);
            foreach ($po1->items as $pi) {
                $b->items()->create(['purchase_order_item_id' => $pi->id, 'inventory_item_id' => $pi->inventory_item_id, 'description' => InventoryItem::find($pi->inventory_item_id)->name,
                    'quantity' => $pi->quantity, 'rate' => $pi->unit_price, 'gst_rate' => $pi->gst_rate ?: 18, 'amount' => round($pi->quantity * $pi->unit_price, 2)]);
            }
            $this->totals($b);
            app(ThreeWayMatch::class)->run($b);
            $r = $approvals->submit('vendor_bill', $b->fresh('vendor'));
            if ($r) {
                $approvals->decide($r, User::where('email', 'admin@test.com')->first(), 'approved', 'Matched with GRN.');
            }
            $b->refresh();
            $pay = VendorPayment::create(['company_id' => $company, 'inventory_vendor_id' => $b->inventory_vendor_id, 'payment_date' => today()->subDays(2), 'amount' => 100000,
                'mode' => 'NEFT', 'reference' => 'HDFCN26111498765', 'notes' => 'Part payment']);
            $pay->allocations()->create(['vendor_bill_id' => $b->id, 'amount' => 100000]);
            $b->refreshPaid();
        }

        Auth::logout();
        $this->command?->info('Procurement demo added: ' . MaterialIndent::count() . ' indents, ' . Rfq::count() . ' RFQ, ' . VendorBill::count() . ' vendor bills, '
            . MaterialMovement::count() . ' stock movements.');
    }

    private function totals(VendorBill $bill): void
    {
        $intra = gst_type_for($bill->vendor->inventory_vendor_state) === 'cgst_sgst';
        $taxable = (float) $bill->items()->sum('amount');
        $tax = round((float) $bill->items()->get()->sum(fn ($i) => (float) $i->amount * (float) $i->gst_rate / 100), 2);
        $total = round($taxable + $tax + (float) $bill->freight, 2);
        $tds = round($taxable * (float) $bill->tds_rate / 100, 2);
        $bill->update(['taxable_amount' => $taxable, 'cgst' => $intra ? $tax / 2 : 0, 'sgst' => $intra ? $tax / 2 : 0, 'igst' => $intra ? 0 : $tax, 'total' => $total,
            'tds_amount' => $tds, 'net_payable' => round($total - $tds, 2)]);
    }
}
