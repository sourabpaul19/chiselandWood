<?php

namespace Database\Seeders;

use App\Models\ApiToken;
use App\Models\CatalogueSave;
use App\Models\InventoryItem;
use App\Models\Partner;
use App\Models\PartnerRequest;
use App\Models\RetailOrder;
use App\Models\Scheme;
use App\Models\User;
use App\Models\WalkIn;
use App\Models\Warehouse;
use App\Services\RetailService;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Demo retail & partners (Phase 7B):
 *  - catalogue: 8 experience-centre products (sofa, beds, dining, lights...) stocked at EC Park Street + dealer hardware from the central store
 *  - an experience-centre salesperson (ec@test.com), 13 walk-ins across the whole funnel (two lost), counter sales delivered / installed / paid
 *  - dealers: Sharma Home Decor (portal, Howrah) and Patna Furnishing House (Bihar - IGST, overdue), schemes, a credit return
 *  - architects / contractor: Priya Nair (portal, referred sales, commission part paid, BOQ and requests), Arjun Kapoor, Mondal Interiors
 *  - an API token for the website form
 * Run: php artisan db:seed --class=DemoRetailSeeder (skips if partners exist)
 */
class DemoRetailSeeder extends Seeder
{
    public function run(): void
    {
        if (Partner::withoutGlobalScope('company')->exists()) {
            $this->command?->info('Retail demo data already present.');

            return;
        }
        $company = (int) DB::table('companies')->where('is_default', true)->value('id');
        $acc = User::where('email', 'accounts@test.com')->firstOrFail();
        $karan = User::where('email', 'sales@test.com')->firstOrFail();
        Auth::setUser($acc);
        $svc = app(RetailService::class);
        $stock = app(StockService::class);
        $central = StockService::defaultWarehouseId();
        $ec = Warehouse::where('code', 'EC-PARK')->value('id');
        $bank = (int) DB::table('accounts')->where('system_key', 'bank')->value('id');
        $now = now();
        $d = fn ($s) => Carbon::parse($s);

        DB::transaction(function () use ($company, $acc, $karan, $svc, $stock, $central, $ec, $bank, $now, $d) {
            /* ---------- catalogue ---------- */
            $cat = function ($name) use ($now) {
                return DB::table('inventory_categories')->where('name', $name)->value('id')
                    ?? DB::table('inventory_categories')->insertGetId(['name' => $name, 'slug' => Str::slug($name), 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            };
            foreach ([1 => 'Plywood', 2 => 'Plywood', 3 => 'MDF', 4 => 'Veneer', 5 => 'Laminates', 6 => 'Hinges', 7 => 'Channels', 8 => 'Handles', 9 => 'Hardware', 10 => 'Locks & Fittings',
                         11 => 'Paints', 12 => 'Adhesives', 13 => 'Tiles', 14 => 'Electrical', 15 => 'Hardware', 16 => 'Hardware', 17 => 'Bedroom'] as $id => $c) {
                InventoryItem::whereKey($id)->whereNull('inventory_category_id')->update(['inventory_category_id' => $cat($c)]);
            }
            InventoryItem::whereIn('id', [6, 7, 8, 9, 10])->update(['is_catalogue' => true]);
            $piece = (int) DB::table('inventory_units')->where('name', 'Piece')->value('id');
            $products = [
                // sku, name, category, mrp, cost, hsn, qty at EC, warranty, description
                ['CW-RT-SOF-3T', 'Kaath 3-seater teak sofa', 'Living Room', 58000, 36000, '9401', 4, 36, 'Solid Burma teak frame, high-resilience foam, removable linen covers. 2100 x 880 x 820 mm.'],
                ['CW-RT-CFT-WN', 'Walnut-finish coffee table', 'Living Room', 16500, 9800, '9403', 6, 12, 'Rubberwood with walnut veneer top, tapered legs. 1100 x 600 x 420 mm.'],
                ['CW-RT-BED-QS', 'Sheesham queen bed with storage', 'Bedroom', 42000, 27000, '9403', 3, 36, 'Solid sheesham, hydraulic lift-up storage. For a 1500 x 2000 mm mattress.'],
                ['CW-RT-DIN-6T', 'Six-seater teak dining set', 'Dining', 64000, 41000, '9403', 2, 36, 'Teak table 1800 x 900 mm with six cushioned chairs.'],
                ['CW-RT-LGT-RP', 'Rattan pendant light', 'Lighting', 4800, 2600, '9405', 20, 12, 'Hand-woven rattan shade 450 mm, E27 holder, 1.2 m adjustable cord.'],
                ['CW-RT-LGT-FL', 'Brass floor lamp', 'Lighting', 9200, 5400, '9405', 8, 12, 'Antique brass stem, linen drum shade, 1650 mm tall.'],
                ['CW-RT-SDT-MW', 'Mango wood side table', 'Living Room', 6400, 3500, '9403', 10, 12, 'Solid mango wood, natural oil finish. 450 x 450 x 550 mm.'],
                ['CW-RT-BKS-5', 'Bookshelf 5-tier, oak finish', 'Living Room', 18500, 11000, '9403', 5, 24, 'Engineered wood with oak veneer, five shelves. 900 x 350 x 1800 mm.'],
            ];
            $it = [];
            foreach ($products as $i => [$sku, $name, $c, $mrp, $cost, $hsn, $qty, $war, $desc]) {
                $item = InventoryItem::create(['unit_id' => $piece, 'inventory_category_id' => $cat($c), 'name' => $name, 'sku' => $sku, 'hsn_code' => $hsn, 'description' => $desc,
                    'stocks' => 0, 'purchase_price' => $cost, 'standard_rate' => $cost, 'selling_price' => $mrp, 'gst_rate' => 18, 'status' => 'active', 'is_catalogue' => true,
                    'barcode' => '89060012' . str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT), 'warranty_months' => $war, 'lead_time_days' => 21, 'minimum_stock' => 1]);
                $stock->receive($item->id, $ec, $qty, $cost, 'opening', ['note' => 'Experience centre opening stock']);
                $it[$sku] = $item->id;
            }
            [$sofa, $coffee, $bed, $dining, $pendant, $lamp, $side, $shelf] = array_values($it);
            [$hinge, $channel, $handle, $strut, $lock] = [6, 7, 8, 9, 10];

            /* ---------- people ---------- */
            $role = fn ($k) => DB::table('access_roles')->where('key', $k)->value('id');
            $ecUser = User::where('email', 'ec@test.com')->first() ?? User::forceCreate(['name' => 'Riya Banerjee', 'email' => 'ec@test.com', 'password' => Hash::make('password'), 'role' => 'admin',
                'status' => 'active', 'access_role_id' => $role('retail_sales'), 'default_company_id' => $company, 'must_change_password' => false]);
            // she works here, so she is also an employee (payroll, leave, attendance) - not just a login
            if (!\App\Models\Staff::where('user_id', $ecUser->id)->exists()) {
                \App\Models\Staff::create(['user_id' => $ecUser->id, 'company_id' => $company, 'department_id' => DB::table('departments')->where('name', 'like', 'Sales%')->value('id'),
                    'employee_type_id' => DB::table('employee_types')->where('name', 'Full Time')->value('id'), 'designation' => 'Experience Centre Sales Executive',
                    'date_of_joining' => '2026-08-01', 'phone' => '9830077001', 'work_location' => 'Experience Centre, Park Street', 'status' => 'active']);
            }
            $portal = fn ($name, $email, $type) => User::forceCreate(['name' => $name, 'email' => $email, 'password' => Hash::make('password'), 'role' => $type, 'status' => 'active', 'must_change_password' => false]);

            $sharma = Partner::create(['company_id' => $company, 'type' => 'dealer', 'name' => 'Manoj Sharma', 'firm' => 'Sharma Home Decor', 'phone' => '9830012345', 'email' => 'sharma.decor@example.com',
                'gstin' => '19ABCPS1234K1Z5', 'state' => 'WB', 'city' => 'Howrah', 'address' => '17 G.T. Road, Howrah 711101', 'discount_pct' => 12, 'credit_limit' => 300000, 'credit_days' => 30,
                'user_id' => $portal('Manoj Sharma', 'sharma.decor@example.com', 'dealer')->id, 'status' => 'active']);
            $patna = Partner::create(['company_id' => $company, 'type' => 'dealer', 'name' => 'Rakesh Sinha', 'firm' => 'Patna Furnishing House', 'phone' => '9431054321',
                'gstin' => '10AAKFP4321M1Z2', 'state' => 'BR', 'city' => 'Patna', 'address' => 'Boring Road, Patna 800001', 'discount_pct' => 10, 'credit_limit' => 200000, 'credit_days' => 45, 'status' => 'active']);
            $priya = Partner::create(['company_id' => $company, 'type' => 'architect', 'name' => 'Priya Nair', 'firm' => 'Studio Kaath', 'phone' => '9830098765', 'email' => 'priya.architect@example.com',
                'state' => 'WB', 'city' => 'Kolkata', 'address' => 'Hindustan Park, Kolkata 700029', 'commission_pct' => 5, 'user_id' => $portal('Priya Nair', 'priya.architect@example.com', 'architect')->id, 'status' => 'active']);
            $arjun = Partner::create(['company_id' => $company, 'type' => 'architect', 'name' => 'Arjun Kapoor', 'firm' => 'AK Design Lab', 'phone' => '9007011122', 'state' => 'WB', 'city' => 'Kolkata', 'commission_pct' => 4, 'status' => 'active']);
            $mondal = Partner::create(['company_id' => $company, 'type' => 'contractor', 'name' => 'Bablu Mondal', 'firm' => 'Mondal Interiors', 'phone' => '9875012300', 'state' => 'WB', 'city' => 'Barasat', 'commission_pct' => 3, 'status' => 'active']);

            Scheme::create(['name' => 'Festive dealer booster', 'partner_type' => 'dealer', 'starts_on' => '2026-10-01', 'ends_on' => '2026-12-31', 'target_value' => 200000, 'bonus_pct' => 2,
                'description' => 'Buy ₹2 lakh (before GST) this quarter and get 2% back as a credit note.', 'is_active' => true]);
            Scheme::create(['name' => 'Architect referral club', 'partner_type' => 'architect', 'starts_on' => '2026-09-01', 'ends_on' => '2027-03-31', 'target_value' => 300000, 'bonus_pct' => 1.5,
                'description' => 'Refer ₹3 lakh of sales and earn an extra 1.5% on all of it.', 'is_active' => true]);

            /* ---------- walk-ins & counter sales ---------- */
            $walk = fn ($a) => WalkIn::create($a + ['company_id' => $company, 'created_by' => $ecUser->id]);
            $sell = function (WalkIn $w = null, array $head, array $lines, array $flow) use ($svc, $ec, $ecUser, $d) {
                $o = $svc->save($head + ['channel' => 'counter', 'customer_state' => 'WB', 'warehouse_id' => $ec, 'salesperson_id' => $w?->salesperson_id ?? $ecUser->id, 'walk_in_id' => $w?->id,
                    'customer_name' => $w?->name, 'customer_phone' => $w?->phone], $lines);
                if ($w) {
                    $w->update(['retail_order_id' => $o->id]);
                }
                foreach ($flow as $step => $v) {
                    match ($step) {
                        'confirm' => $svc->confirm($o->fresh()),
                        'pay' => array_map(fn ($p) => $svc->pay($o->fresh(), ['payment_date' => $p[0], 'amount' => $p[1] === 'all' ? $o->fresh()->balance() : $p[1], 'mode' => $p[2], 'reference' => $p[3] ?? null]), $v),
                        'dispatch' => $svc->dispatch($o->fresh('items'), ['dispatched_on' => $v, 'vehicle_no' => 'WB-02-AK-' . rand(1000, 9999)]),
                        'deliver' => $svc->deliver($o->fresh(), $d($v)),
                        'install' => $svc->install($o->fresh(), $d($v)),
                    };
                }

                return $o->fresh();
            };

            $w1 = $walk(['visit_date' => '2026-09-12', 'name' => 'Sneha Das', 'phone' => '9831100001', 'city' => 'Ballygunge', 'source' => 'walk_in', 'salesperson_id' => $ecUser->id,
                'categories' => ['Living Room'], 'budget' => 90000, 'requirement' => 'Sofa and coffee table for a new 3BHK living room.']);
            $sell($w1, ['order_date' => '2026-09-14', 'delivery_address' => 'Flat 4B, Ballygunge Place, Kolkata'], [['inventory_item_id' => $sofa, 'quantity' => 1, 'discount_pct' => 5], ['inventory_item_id' => $coffee, 'quantity' => 1, 'discount_pct' => 5]],
                ['confirm' => 1, 'pay' => [['2026-09-14', 30000, 'UPI', 'UPI-428811'], ['2026-09-20', 'all', 'Card', 'CARD-7781']], 'dispatch' => '2026-09-20', 'deliver' => '2026-09-21']);
            $w1->update(['stage' => 'feedback', 'feedback_rating' => 5, 'feedback_comment' => 'Lovely finish, delivery team was careful.']);

            $w2 = $walk(['visit_date' => '2026-09-25', 'name' => 'Amit Ghosh', 'phone' => '9831100002', 'city' => 'Salt Lake', 'source' => 'architect', 'partner_id' => $priya->id, 'salesperson_id' => $ecUser->id,
                'categories' => ['Bedroom'], 'budget' => 70000, 'requirement' => 'Queen bed with storage and two side tables, assembled at home.']);
            $sell($w2, ['order_date' => '2026-09-26', 'partner_id' => $priya->id, 'installation_required' => true, 'delivery_address' => 'CK-112, Salt Lake Sector II'],
                [['inventory_item_id' => $bed, 'quantity' => 1, 'discount_pct' => 0], ['inventory_item_id' => $side, 'quantity' => 2, 'discount_pct' => 0]],
                ['confirm' => 1, 'pay' => [['2026-09-26', 'all', 'NEFT', 'UTR-HDFC-55120']], 'dispatch' => '2026-10-03', 'deliver' => '2026-10-04', 'install' => '2026-10-04']);
            $w2->update(['stage' => 'feedback', 'feedback_rating' => 4, 'feedback_comment' => 'Good bed, installation took a little long.']);

            $w3 = $walk(['visit_date' => '2026-10-18', 'name' => 'Rakesh Jain', 'phone' => '9831100003', 'city' => 'Alipore', 'source' => 'online', 'salesperson_id' => $karan->id,
                'categories' => ['Dining'], 'budget' => 75000, 'requirement' => 'Six-seater teak dining set, delivery after Diwali.', 'next_follow_up' => today()->toDateString()]);
            $sell($w3, ['order_date' => '2026-10-19', 'delivery_address' => '8 Alipore Road'], [['inventory_item_id' => $dining, 'quantity' => 1, 'discount_pct' => 3]],
                ['confirm' => 1, 'pay' => [['2026-10-19', 25000, 'Card', 'CARD-9902']]]);

            $w4 = $walk(['visit_date' => '2026-11-02', 'name' => 'Paromita Sen', 'phone' => '9831100004', 'city' => 'Behala', 'source' => 'referral', 'referral_name' => 'Sneha Das', 'salesperson_id' => $ecUser->id,
                'categories' => ['Living Room', 'Lighting'], 'budget' => 30000, 'requirement' => 'Bookshelf for the study and a reading lamp.', 'next_follow_up' => today()->subDay()->toDateString()]);
            $sell($w4, ['order_date' => '2026-11-03'], [['inventory_item_id' => $shelf, 'quantity' => 1, 'discount_pct' => 0], ['inventory_item_id' => $lamp, 'quantity' => 1, 'discount_pct' => 0]], []);

            $w10 = $walk(['visit_date' => '2026-10-07', 'name' => 'Tanya Bose', 'phone' => '9831100010', 'city' => 'New Town', 'source' => 'architect', 'partner_id' => $arjun->id, 'salesperson_id' => $karan->id,
                'categories' => ['Lighting'], 'budget' => 35000, 'requirement' => 'Pendant lights over the island and a floor lamp.']);
            $tanya = $sell($w10, ['order_date' => '2026-10-08', 'partner_id' => $arjun->id], [['inventory_item_id' => $pendant, 'quantity' => 4, 'discount_pct' => 0], ['inventory_item_id' => $lamp, 'quantity' => 1, 'discount_pct' => 0]],
                ['confirm' => 1, 'pay' => [['2026-10-08', 'all', 'UPI', 'UPI-551902']], 'dispatch' => '2026-10-09', 'deliver' => '2026-10-10']);
            $svc->return($tanya->fresh('items.item'), [$tanya->items->firstWhere('inventory_item_id', $pendant)->id => 1], 'refund', 'UPI', $bank, 'One shade arrived with a broken weave - customer chose a refund.');

            $w11 = $walk(['visit_date' => '2026-11-06', 'name' => 'Kunal Shah', 'phone' => '9831100011', 'city' => 'Lake Town', 'source' => 'repeat', 'salesperson_id' => $ecUser->id,
                'categories' => ['Living Room'], 'requirement' => 'Two side tables to match the sofa bought last year.']);
            $sell($w11, ['order_date' => '2026-11-06'], [['inventory_item_id' => $side, 'quantity' => 2, 'discount_pct' => 0]],
                ['confirm' => 1, 'pay' => [['2026-11-06', 'all', 'Cash']], 'dispatch' => '2026-11-07', 'deliver' => '2026-11-07']);

            $walk(['visit_date' => '2026-11-09', 'name' => 'Debasish Roy', 'phone' => '9831100005', 'city' => 'Dum Dum', 'source' => 'walk_in', 'salesperson_id' => $karan->id, 'stage' => 'selection',
                'categories' => ['Bedroom'], 'budget' => 50000, 'requirement' => 'Liked the sheesham bed; wants it in a lighter finish.', 'next_follow_up' => today()->addDay()->toDateString()]);
            $walk(['visit_date' => '2026-11-12', 'name' => 'Farah Khan', 'phone' => '9831100006', 'city' => 'Park Circus', 'source' => 'online', 'salesperson_id' => $ecUser->id, 'stage' => 'requirement',
                'categories' => ['Dining', 'Lighting'], 'budget' => 90000, 'requirement' => 'Dining set and pendant lights for a new flat, possession in January.', 'next_follow_up' => today()->addDays(2)->toDateString()]);
            $walk(['visit_date' => today()->toDateString(), 'name' => 'Joy Dutta', 'phone' => '9831100007', 'source' => 'walk_in', 'salesperson_id' => $ecUser->id, 'stage' => 'visited']);
            $walk(['visit_date' => '2026-10-21', 'name' => 'Ishita Paul', 'phone' => '9831100008', 'city' => 'Garia', 'source' => 'walk_in', 'salesperson_id' => $karan->id, 'stage' => 'lost',
                'categories' => ['Living Room'], 'budget' => 35000, 'requirement' => '3-seater sofa under ₹35,000.', 'lost_reason' => 'Price - wanted a sofa under ₹35,000.']);
            $walk(['visit_date' => '2026-10-28', 'name' => 'Mohan Lal', 'phone' => '9831100009', 'city' => 'Howrah', 'source' => 'dealer', 'salesperson_id' => $ecUser->id, 'stage' => 'lost',
                'categories' => ['Bedroom'], 'requirement' => 'King bed.', 'lost_reason' => 'Bought elsewhere - needed delivery in 3 days.']);
            $walk(['visit_date' => '2026-11-10', 'name' => 'Nisha Agarwal', 'phone' => '9831100012', 'city' => 'Rajarhat', 'source' => 'architect', 'partner_id' => $priya->id, 'salesperson_id' => $ecUser->id,
                'stage' => 'selection', 'categories' => ['Living Room', 'Lighting'], 'budget' => 120000, 'requirement' => 'Full living room for Priya Nair\'s Rajarhat project.', 'next_follow_up' => today()->toDateString()]);
            $walk(['visit_date' => '2026-11-14', 'name' => 'Sourav Mitra', 'phone' => '9831100013', 'source' => 'referral', 'referral_name' => 'Amit Ghosh', 'salesperson_id' => $karan->id, 'stage' => 'requirement',
                'categories' => ['Bedroom'], 'requirement' => 'Two beds for the parents\' room and guest room.', 'next_follow_up' => today()->addDays(3)->toDateString()]);

            /* ---------- dealer orders ---------- */
            $dealer = function (Partner $p, string $date, array $lines, ?string $dispatch, int $wh, array $pay = []) use ($svc) {
                $o = $svc->save(['channel' => 'dealer', 'partner_id' => $p->id, 'customer_name' => $p->firm, 'customer_phone' => $p->phone, 'customer_gstin' => $p->gstin, 'customer_state' => $p->state,
                    'delivery_address' => $p->address, 'warehouse_id' => $wh, 'order_date' => $date, 'on_credit' => true], $lines);
                if ($dispatch) {
                    $svc->confirm($o->fresh());
                    $svc->dispatch($o->fresh('items'), ['dispatched_on' => $dispatch, 'vehicle_no' => 'WB-11-C-' . rand(1000, 9999), 'lr_no' => 'LR' . rand(10000, 99999)]);
                    $svc->deliver($o->fresh(), Carbon::parse($dispatch)->addDay());
                }
                foreach ($pay as [$pd, $amt, $ref]) {
                    $svc->pay($o->fresh(), ['payment_date' => $pd, 'amount' => $amt, 'mode' => 'NEFT', 'reference' => $ref]);
                }

                return $o->fresh();
            };
            $patnaOrder = $dealer($patna, '2026-09-20', [['inventory_item_id' => $hinge, 'quantity' => 150], ['inventory_item_id' => $lock, 'quantity' => 30], ['inventory_item_id' => $strut, 'quantity' => 20]], '2026-09-22', $central);
            $s1 = $dealer($sharma, '2026-10-10', [['inventory_item_id' => $hinge, 'quantity' => 100], ['inventory_item_id' => $channel, 'quantity' => 40], ['inventory_item_id' => $handle, 'quantity' => 60]], '2026-10-12', $central,
                [['2026-11-05', 40000, 'UTR-SBI-77812']]);
            $svc->return($s1->fresh('items.item'), [$s1->items->firstWhere('inventory_item_id', $handle)->id => 10], 'credit', null, null, 'Ten handles in the wrong finish (matte instead of gloss).');
            $dealer($sharma, '2026-11-08', [['inventory_item_id' => $coffee, 'quantity' => 2], ['inventory_item_id' => $side, 'quantity' => 4]], '2026-11-10', $ec);
            $dealer($sharma, today()->toDateString(), [['inventory_item_id' => $hinge, 'quantity' => 50], ['inventory_item_id' => $strut, 'quantity' => 10]], null, $central)
                ->update(['notes' => 'Placed on the dealer portal.']);

            /* ---------- commission payout, requests, saved lists ---------- */
            $svc->payout($priya->fresh(), ['payout_date' => '2026-11-01', 'amount' => 2000, 'mode' => 'NEFT', 'reference' => 'UTR-HDFC-60231', 'bank_account_id' => $bank, 'note' => 'September referral (Amit Ghosh) - part']);

            PartnerRequest::create(['partner_id' => $priya->id, 'type' => 'quotation', 'project_name' => 'Rajarhat 3BHK', 'client_name' => 'Nisha Agarwal', 'status' => 'open',
                'details' => 'Client prefers a lighter teak tone if possible.',
                'items' => [['item_id' => $sofa, 'sku' => 'CW-RT-SOF-3T', 'name' => 'Kaath 3-seater teak sofa', 'qty' => 1], ['item_id' => $coffee, 'sku' => 'CW-RT-CFT-WN', 'name' => 'Walnut-finish coffee table', 'qty' => 1],
                    ['item_id' => $pendant, 'sku' => 'CW-RT-LGT-RP', 'name' => 'Rattan pendant light', 'qty' => 3]]]);
            PartnerRequest::create(['partner_id' => $priya->id, 'type' => 'sample', 'project_name' => 'Rajarhat 3BHK', 'details' => 'Teak and walnut finish swatches.', 'status' => 'done',
                'response' => 'Swatch box couriered on 12 Nov (Blue Dart 7781 2231).', 'handled_by' => $ecUser->id]);
            PartnerRequest::create(['partner_id' => $mondal->id, 'type' => 'design_help', 'project_name' => 'Barasat clinic reception', 'details' => 'Need a 3D of the reception desk and waiting area.', 'status' => 'in_progress',
                'response' => 'Design team will share the first view by 20 Nov.', 'handled_by' => $karan->id]);
            CatalogueSave::create(['user_id' => $priya->user_id, 'inventory_item_id' => $shelf, 'quantity' => 2]);
            CatalogueSave::create(['user_id' => $priya->user_id, 'inventory_item_id' => $lamp, 'quantity' => 1]);
            CatalogueSave::create(['user_id' => $sharma->user_id, 'inventory_item_id' => $channel, 'quantity' => 25]);

            /* ---------- API token for the website ---------- */
            ApiToken::issue('Website enquiry form', $karan, ['leads.create', 'walk_ins.create']);
        });

        $this->command?->info('Retail demo: ' . RetailOrder::count() . ' orders, ' . WalkIn::count() . ' walk-ins, ' . Partner::count() . ' partners.');
    }
}
