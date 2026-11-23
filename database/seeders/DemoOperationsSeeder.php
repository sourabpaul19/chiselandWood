<?php

namespace Database\Seeders;

use App\Models\AmcContract;
use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\Bom;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\ProductionOrder;
use App\Models\Project;
use App\Models\ServiceTicket;
use App\Models\Staff;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AssetService;
use App\Services\ManufacturingService;
use App\Services\ServiceDesk;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Demo operations (Phase 7A):
 *  - asset register reconciled to the books (opening WDV ₹6.5L at 1 Apr 2026), a track saw bought in September,
 *    April-September depreciation run (replaces the manual journal), services and moves
 *  - warranties for completed projects, an AMC, service requests at every stage (one past its response time)
 *  - factory: two BOMs, kitchen units made and dispatched to the Mitra site, wardrobes in production, a stock order short of plywood
 * Run: php artisan db:seed --class=DemoOperationsSeeder (skips if assets exist)
 */
class DemoOperationsSeeder extends Seeder
{
    public function run(): void
    {
        if (Asset::withTrashed()->withoutGlobalScope('company')->exists()) {
            $this->command?->info('Operations demo data already present.');

            return;
        }
        $company = (int) DB::table('companies')->where('is_default', true)->value('id');
        $u = fn ($e) => User::where('email', $e)->firstOrFail();
        $staff = fn ($e) => Staff::where('user_id', $u($e)->id)->first();
        $acc = $u('accounts@test.com');
        Auth::setUser($acc);
        $central = StockService::defaultWarehouseId();
        $factory = ManufacturingService::factoryId();
        $ec = Warehouse::where('code', 'EC-PARK')->value('id');
        $hdfc = DB::table('accounts')->where('system_key', 'bank')->value('id');

        DB::transaction(function () use ($company, $u, $staff, $acc, $central, $factory, $ec, $hdfc) {
            /* ================= Assets ================= */
            $mk = function ($name, $cat, $model, $serial, $bought, $cost, $wdv, $where, $custodian = null, $extra = []) use ($company) {
                $c = config('assets.categories.' . $cat);

                return Asset::create(array_merge(['company_id' => $company, 'name' => $name, 'category' => $cat, 'make_model' => $model, 'serial_no' => $serial, 'purchase_date' => $bought,
                    'cost' => $cost, 'opening_wdv' => $wdv, 'opening_date' => '2026-04-01', 'depreciation_rate' => $c['rate'], 'maintenance_interval_days' => $c['maintenance_days'],
                    'custodian_staff_id' => $custodian?->id, 'status' => 'in_use'], $where, $extra));
            };
            $wh = fn ($id) => ['warehouse_id' => $id];
            $site = fn ($pid) => ['project_id' => $pid, 'status' => 'at_site'];
            $saw = $mk('Sliding panel saw', 'machinery', 'Felder K 700 S', 'FK7-22-1184', '2022-08-18', 380000, 240000, $wh($factory), null, ['supplier' => 'Felder India', 'next_maintenance_on' => '2026-11-18']);
            $mk('Edge banding machine', 'factory_equipment', 'Holz-Her Streamer 1057', 'HH-1057-3302', '2024-01-22', 210000, 160000, $wh($factory), null, ['supplier' => 'Holz-Her', 'warranty_until' => '2027-01-21', 'next_maintenance_on' => '2026-12-20']);
            $ace = $mk('Delivery van', 'vehicles', 'Tata Ace Gold', 'WB-19-AK-4471', '2019-11-05', 520000, 120000, $wh($central), $staff('vikram.das@example.com'), ['next_maintenance_on' => '2026-11-07']);
            $mk('Design workstations (3)', 'computers', 'Dell Precision 3660', 'DL-3660-x3', '2023-04-10', 210000, 45000, $wh($ec), $staff('ananya.sen@example.com'));
            $kit = $mk('Cordless power tool kit', 'tools', 'Bosch GSR 18V + GKS 190', 'BSH-KIT-0921', '2024-05-14', 62000, 38000, $site(2), $staff('vikram.das@example.com'), ['next_maintenance_on' => '2027-02-01']);
            $mk('Laser level & moisture meter', 'site_equipment', 'Bosch GLL 3-80 + Protimeter', 'GLL-380-551', '2025-01-08', 30000, 22000, $site(1), $staff('ananya.sen@example.com'), ['warranty_until' => '2027-01-07', 'next_maintenance_on' => '2027-01-08']);
            $mk('Office furniture - Park Street', 'furniture', 'Workstations, chairs, conference table', null, '2018-06-01', 180000, 25000, $wh($ec));
            // Bought after go-live - capitalised from HDFC
            $mk('Track saw with rail', 'tools', 'Festool TS 55 FEBQ', 'FT-55-776120', '2026-09-12', 115000, 115000, $wh($factory), null,
                ['opening_date' => '2026-09-12', 'supplier' => 'Toolsvilla', 'invoice_ref' => 'TV/2026/8812', 'warranty_until' => '2029-09-11', 'capitalise_now' => true, 'bank_account_id' => $hdfc,
                    'next_maintenance_on' => '2027-03-11']);
            AssetEvent::create(['asset_id' => $saw->id, 'type' => 'maintenance', 'event_date' => '2026-08-20', 'summary' => 'Blade sharpened, rails cleaned and lubricated', 'cost' => 3200, 'vendor' => 'Felder service', 'user_id' => $acc->id]);
            AssetEvent::create(['asset_id' => $ace->id, 'type' => 'maintenance', 'event_date' => '2026-07-10', 'summary' => 'Periodic service, brake pads replaced', 'cost' => 6800, 'vendor' => 'Tata Motors - Howrah', 'user_id' => $acc->id]);
            AssetEvent::create(['asset_id' => $kit->id, 'type' => 'transfer', 'event_date' => '2026-09-05', 'summary' => 'Moved from Central Warehouse to Agarwal Enterprises Office Fit-out (Vikram Das)', 'user_id' => $acc->id]);
            // The manual H1 depreciation journal is replaced by a run through the register
            JournalEntry::withoutGlobalScope('company')->where('is_manual', true)->where('narration', 'like', 'Depreciation on furniture, tools & equipment%')->get()->each(function ($e) {
                $e->lines()->delete();
                $e->delete();
            });
            app(AssetService::class)->depreciation(Carbon::parse('2026-04-01'), Carbon::parse('2026-09-30'), true, $company);

            /* ================= After-sales ================= */
            $desk = app(ServiceDesk::class);
            $desk->syncWarranties();
            $ghosh = DB::table('clients')->where('id', 3)->first();
            $amc = AmcContract::create(['company_id' => $company, 'client_id' => 3, 'project_id' => 3, 'starts_on' => '2026-08-01', 'ends_on' => '2027-07-31', 'value' => 18000, 'visits_included' => 2,
                'scope' => 'Two preventive visits: hinge and channel adjustment, gas strut check, shutter alignment, polish touch-up. Parts charged at cost.', 'status' => 'active']);
            $vikram = $staff('vikram.das@example.com');
            $rahul = $staff('rahul.dutta@example.com');
            $at = fn ($d) => Carbon::parse($d);
            // 1. AMC - fixed and closed with feedback
            $t1 = $desk->open(['company_id' => $company, 'client_id' => 3, 'project_id' => 3, 'category' => 'hardware', 'priority' => 'medium', 'title' => 'Soft-close hinges not closing fully (tall unit)',
                'description' => 'Two doors of the tall pantry unit bounce back instead of closing softly.'], 'phone');
            $desk->assign($t1, $vikram, null);
            $desk->visit($t1, ['visit_date' => '2026-10-12', 'hours' => 1.5, 'notes' => 'Replaced two soft-close hinges and adjusted all four doors.', 'outcome' => 'resolved', 'warehouse_id' => $central,
                'parts' => [['inventory_item_id' => 6, 'quantity' => 2]]], $vikram);
            $desk->feedback($t1->fresh(), 5, 'Quick and neat. Thank you!');
            $t1->forceFill(['created_at' => $at('2026-10-10 05:00'), 'sla_due_at' => $at('2026-10-13 05:00'), 'resolved_at' => $at('2026-10-12 09:30'), 'closed_at' => $at('2026-10-13 04:00')])->saveQuietly();
            // 2. Warranty - drawer channel fixed, waiting for the client's feedback
            $t2 = $desk->open(['company_id' => $company, 'client_id' => 3, 'project_id' => 3, 'category' => 'hardware', 'priority' => 'medium', 'title' => 'Cutlery drawer channel jammed',
                'description' => 'The drawer below the hob gets stuck halfway.'], 'portal');
            $desk->assign($t2, $rahul, null);
            $desk->visit($t2, ['visit_date' => today()->subDays(2)->toDateString(), 'hours' => 1, 'notes' => 'Channel bent - replaced the telescopic channel pair and realigned the drawer.', 'outcome' => 'resolved',
                'warehouse_id' => $central, 'parts' => [['inventory_item_id' => 7, 'quantity' => 1]]], $rahul);
            $t2->forceFill(['created_at' => now()->subDays(4), 'sla_due_at' => now()->subDays(1), 'resolved_at' => now()->subDays(2)])->saveQuietly();
            // 3. Warranty - visit scheduled
            $t3 = $desk->open(['company_id' => $company, 'client_id' => 6, 'project_id' => 6, 'category' => 'carpentry', 'priority' => 'medium', 'title' => 'Reception counter laminate lifting at the edge',
                'description' => 'Front edge of the reception counter - laminate has lifted about 10 cm.'], 'phone');
            $desk->assign($t3, $vikram, today()->addDays(2)->toDateString());
            // 4. Chargeable, high priority, past its response time and not assigned
            $t4 = $desk->open(['company_id' => $company, 'client_id' => 4, 'project_id' => 4, 'category' => 'electrical', 'priority' => 'high', 'title' => 'Pendant lights over the counter flickering',
                'description' => 'Three pendant lights over the café counter flicker in the evening rush.'], 'phone');
            $t4->forceFill(['created_at' => now()->subHours(30), 'sla_due_at' => now()->subHours(6)])->saveQuietly();

            /* ================= Factory ================= */
            $stock = app(StockService::class);
            $newItem = function ($name, $sku, $unit, $buy, $sell, $hsn) {
                $id = DB::table('inventory_items')->insertGetId(['name' => $name, 'sku' => $sku, 'unit_id' => $unit, 'purchase_price' => $buy, 'standard_rate' => $buy, 'selling_price' => $sell,
                    'gst_rate' => 18, 'hsn_code' => $hsn, 'stocks' => 0, 'status' => 'active', 'minimum_stock' => 0, 'created_at' => now(), 'updated_at' => now()]);

                return $id;
            };
            $edge = $newItem('PVC edge band 22mm x 1mm (50 m roll)', 'CW-EDG-22', 2, 650, 850, '3916');
            $screw = $newItem('Confirmat screws 7x50 (box of 100)', 'CW-HW-SCR-7', 2, 180, 240, '7318');
            $wardrobe = $newItem('Wardrobe 3-door 7 ft, laminate finish (made in-house)', 'CW-FG-WRD-3D7', 2, 0, 0, '9403');
            $baseUnit = $newItem('Kitchen base unit 600 mm, prelam (made in-house)', 'CW-FG-KBU-600', 2, 0, 0, '9403');
            foreach ([[$edge, 12], [$screw, 15]] as [$id, $q]) {
                $stock->receive($id, $factory, $q, (float) DB::table('inventory_items')->where('id', $id)->value('purchase_price'), 'opening', ['reference_type' => 'opening', 'note' => 'Opening stock - factory']);
            }
            foreach ([[1, 10], [3, 6], [5, 10], [6, 60], [7, 24], [8, 30], [12, 8]] as [$id, $q]) {
                $avail = InventoryItem::find($id)->stockAt($central);
                if ($avail > 0) {
                    $stock->transfer($id, $central, $factory, min($q, $avail), ['reference_type' => 'factory_stocking', 'note' => 'Stock moved to the factory']);
                }
            }
            $bom = function ($product, $name, $ovh, $margin, $items, $ops) {
                $b = Bom::create(['product_item_id' => $product, 'name' => $name, 'overhead_pct' => $ovh, 'target_margin_pct' => $margin, 'is_active' => true]);
                foreach ($items as $k => [$id, $q, $scrap]) {
                    $b->items()->create(['inventory_item_id' => $id, 'quantity' => $q, 'scrap_pct' => $scrap, 'sort' => $k]);
                }
                foreach ($ops as $k => [$n, $ws, $h, $r]) {
                    $b->operations()->create(['sequence' => $k + 1, 'name' => $n, 'workstation' => $ws, 'hours' => $h, 'rate_per_hour' => $r]);
                }
                $c = $b->costing();
                DB::table('inventory_items')->where('id', $product)->update(['purchase_price' => $c['cost'], 'standard_rate' => $c['cost'], 'selling_price' => $c['price']]);

                return $b;
            };
            $bWard = $bom($wardrobe, '7 ft 3-door wardrobe, BWP carcass, laminate shutters', 10, 35,
                [[1, 3.5, 8], [5, 4, 5], [$edge, 1, 0], [6, 6, 0], [8, 3, 0], [$screw, 1, 0], [12, 1, 0]],
                [['Panel cutting', 'Sliding panel saw', 3, 350], ['Edge banding', 'Edge bander', 2, 350], ['Drilling & carcass assembly', 'Assembly bay', 6, 300], ['Shutters & hardware fitting', 'Assembly bay', 2, 300], ['QC & packing', 'Dispatch', 1, 250]]);
            $bBase = $bom($baseUnit, '600 mm kitchen base unit, prelam MDF, one drawer', 10, 32,
                [[3, 1.2, 8], [$edge, 0.3, 0], [6, 2, 0], [7, 1, 0], [8, 2, 0], [$screw, 0.3, 0], [12, 0.25, 0]],
                [['Panel cutting', 'Sliding panel saw', 1, 350], ['Edge banding', 'Edge bander', 0.75, 350], ['Assembly & drawer fitting', 'Assembly bay', 2, 300], ['QC & packing', 'Dispatch', 0.5, 250]]);

            $mfg = app(ManufacturingService::class);
            Auth::setUser($u('purchase@test.com'));
            // Kitchen base units for the Mitra residence: made, passed QC, dispatched to the site store
            $o1 = $mfg->create(['bom_id' => $bBase->id, 'quantity' => 4, 'project_id' => 8, 'planned_start' => '2026-11-02', 'planned_end' => '2026-11-07', 'notes' => 'Mitra kitchen - base run, white prelam']);
            $mfg->issue($o1->fresh('bom.items'));
            foreach ($o1->jobCards as $k => $j) {
                $mfg->updateJob($j->fresh('order'), ['status' => 'in_progress', 'worker_name' => ['Sukumar', 'Bablu', 'Sukumar', 'Ratan'][$k] ?? 'Ratan']);
                $mfg->updateJob($j->fresh('order'), ['status' => 'done', 'actual_hours' => round((float) $j->planned_hours * [1.1, 0.9, 1.15, 1.0][$k], 2)]);
            }
            $mfg->qc($o1->fresh('bom'), 4, 0, 'Alignment, edge banding and drawer run checked. All four OK.', $u('purchase@test.com'));
            $mfg->dispatch($o1->fresh(), (int) Warehouse::where('code', 'SITE-MITRA')->value('id'), Carbon::parse('2026-11-09'));
            $o1->forceFill(['completed_at' => Carbon::parse('2026-11-07 11:00')])->saveQuietly();
            // Wardrobes for the Mitra residence: in production, first two operations done
            $o2 = $mfg->create(['bom_id' => $bWard->id, 'quantity' => 2, 'project_id' => 8, 'planned_start' => '2026-11-10', 'planned_end' => '2026-11-20', 'notes' => 'Master and kids bedroom, frosty white interior']);
            $mfg->issue($o2->fresh('bom.items'));
            foreach ($o2->jobCards->take(2) as $k => $j) {
                $mfg->updateJob($j->fresh('order'), ['status' => 'in_progress', 'worker_name' => ['Sukumar', 'Bablu'][$k]]);
                $mfg->updateJob($j->fresh('order'), ['status' => 'done', 'actual_hours' => round((float) $j->planned_hours * [1.05, 1.2][$k], 2)]);
            }
            $j3 = $o2->jobCards()->skip(2)->first();
            $mfg->updateJob($j3->fresh('order'), ['status' => 'in_progress', 'worker_name' => 'Sukumar']);
            // Display wardrobes for the experience centre: planned, short of plywood
            $mfg->create(['bom_id' => $bWard->id, 'quantity' => 3, 'project_id' => null, 'planned_start' => today()->addDays(3)->toDateString(), 'planned_end' => today()->addDays(14)->toDateString(),
                'notes' => 'Display units for the Park Street experience centre']);
            Auth::setUser($acc);
        });
        $this->command?->info('Operations demo data seeded.');
    }
}
