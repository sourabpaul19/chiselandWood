<?php

namespace Database\Seeders;

use App\Services\FifoService;
use App\Services\LedgerService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo data for every admin module.
 *
 * Run:  php artisan db:seed --class=DemoDataSeeder
 *
 * Safe to run once: it stops if the `demo_data_seeded` setting exists.
 * Every demo login uses the password "password".
 */
class DemoDataSeeder extends Seeder
{
    private string $password;
    private int $adminId;

    public function run(): void
    {
        if (DB::table('settings')->where('key', 'demo_data_seeded')->exists()) {
            $this->command?->warn('Demo data already seeded - skipping.');
            return;
        }

        $this->password = Hash::make('password');
        $this->adminId  = DB::table('users')->where('role', 'admin')->value('id')
            ?? DB::table('users')->insertGetId($this->user('Admin', 'admin@test.com', 'admin', 200));

        DB::transaction(function () {
            $this->settings();
            $m      = $this->masters();
            $staff  = $this->staff($m);
            $client = $this->clients();
            $vendor = $this->vendors($m);
            $iv     = $this->inventoryVendors($m);
            $items  = $this->inventory($m, $iv);
            $this->leads($m, $staff);
            $proj   = $this->projects($m, $client, $staff, $vendor);
            $this->tasks($m, $proj, $staff);
            $this->comments($proj, $client, $staff);
            $this->documents($proj, $client);
            $this->call(DemoVendorDocumentsSeeder::class);
            $this->purchasing($iv, $items);
            $inv    = $this->invoices($client, $items);
            $this->creditNote($inv, $client);
            $this->serviceInvoices($client);
            $this->expenses($m);

            foreach ($client as $c) {
                LedgerService::recalculate($c['id']);
            }

            DB::table('settings')->insert([
                'key' => 'demo_data_seeded', 'value' => now()->toDateTimeString(),
                'group' => 'system', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->call(DemoTaskCollaborationSeeder::class);
        $this->call(DemoLeadActivitySeeder::class);
        $this->call(DemoTeamSeeder::class);
        $this->call(DemoPresalesSeeder::class);
        $this->call(DemoContractsSeeder::class);
        $this->call(DemoProcurementSeeder::class);
        $this->call(DemoSiteSeeder::class);
        $this->call(DemoFinanceSeeder::class);
        $this->call(DemoPeopleSeeder::class);
        $this->call(DemoOperationsSeeder::class);
        $this->call(DemoRetailSeeder::class);

        $this->command?->info('Demo data seeded. All demo logins use the password "password".');
    }

    /* ------------------------------------------------------------------ helpers */

    private function at(int $daysAgo): Carbon
    {
        return now()->subDays($daysAgo)->setTime(11, 0);
    }

    private function ts(int $daysAgo): array
    {
        $t = $this->at($daysAgo);
        return ['created_at' => $t, 'updated_at' => $t];
    }

    private function user(string $name, string $email, string $role, int $daysAgo): array
    {
        return [
            'name' => $name, 'email' => $email, 'password' => $this->password ?? Hash::make('password'),
            'role' => $role, 'status' => 'active', 'email_verified_at' => $this->at($daysAgo),
        ] + $this->ts($daysAgo);
    }

    /** Insert simple name/status lookup rows, reusing any that already exist. */
    private function lookup(string $table, array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $ids[$name] = DB::table($table)->where('name', $name)->value('id')
                ?? DB::table($table)->insertGetId(['name' => $name, 'status' => 'active'] + $this->ts(200));
        }
        return $ids;
    }

    private function split(float $gst, string $type): array
    {
        return $type === 'cgst_sgst' ? [$gst / 2, $gst / 2, 0.0] : [0.0, 0.0, $gst];
    }

    /* ------------------------------------------------------------------ settings & masters */

    private function settings(): void
    {
        $defaults = [
            ['site_name', 'ChiselWood Office Portal', 'general'],
            ['admin_email', 'admin@test.com', 'general'],
            ['company_name', 'ChiselWood Interiors Pvt. Ltd.', 'general'],
            ['company_address', '42 Park Street, 3rd Floor, Kolkata', 'general'],
            ['company_state', 'WB', 'general'],
            ['pincode', '700016', 'general'],
            ['gst_rate', '18', 'tax'],
            ['gstin', '19AAHCC4821K1Z3', 'tax'],
            ['cess', '0', 'tax'],
            ['invoice_prefix', 'INV-', 'invoice'],
            ['invoice_footer', 'Thank you for choosing ChiselWood Interiors. Goods once sold will be taken back only as per our return policy.', 'invoice'],
        ];
        foreach ($defaults as [$key, $value, $group]) {
            // Never overwrite settings the user has already configured.
            if (!DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert(compact('key', 'value', 'group') + $this->ts(200));
            }
        }
    }

    private function masters(): array
    {
        return [
            'dept'       => DB::table('departments')->pluck('id', 'name')->all() ?: $this->lookup('departments', [
                'Accounts & Finance Department', 'HR & Administration', 'Interior Design Department', 'Sales & Business Development',
            ]),
            'emptype'    => $this->lookup('employee_types', ['Full Time', 'Part Time', 'Contract']),
            'leadSource' => $this->lookup('lead_sources', ['Website', 'Facebook', 'Instagram', 'Referral', 'Walk-in', 'Google Ads']),
            'leadStatus' => $this->lookup('lead_statuses', ['New', 'Ongoing', 'Converted', 'Lost']),
            'projType'   => $this->lookup('project_types', ['Residential', 'Commercial', 'Office', 'Modular Kitchen', 'Renovation']),
            'projStatus' => $this->lookup('project_statuses', ['Planning', 'In Progress', 'On Hold', 'Completed']),
            'taskStatus' => $this->lookup('task_statuses', ['To Do', 'In Progress', 'Review', 'Done']),
            'priority'   => $this->lookup('task_priorities', ['Low', 'Medium', 'High', 'Urgent']),
            'vendorCat'  => $this->lookup('vendor_categories', ['Carpentry', 'Electrical', 'Plumbing', 'Painting', 'False Ceiling']),
            'ivCat'      => $this->lookup('inventory_vendor_categories', ['Plywood & Boards', 'Hardware & Fittings', 'Laminates & Veneers', 'Paints & Adhesives']),
            'expCat'     => $this->lookup('expense_categories', ['Office Rent', 'Salaries', 'Transport', 'Utilities', 'Marketing', 'Office Supplies', 'Site Expenses']),
        ];
    }

    /* ------------------------------------------------------------------ people */

    private function staff(array $m): array
    {
        $d = $m['dept'];
        $design = $d['Interior Design Department'] ?? reset($d);
        $rows = [
            ['Ananya Sen', 'ananya.sen@example.com', $design, 'Full Time', 'Senior Interior Designer', 'Space planning, AutoCAD, SketchUp', '65000'],
            ['Rahul Dutta', 'rahul.dutta@example.com', $design, 'Full Time', 'Project Manager', 'Site coordination, Budgeting', '72000'],
            ['Moumita Roy', 'moumita.roy@example.com', $design, 'Full Time', '3D Visualizer', '3ds Max, V-Ray, Lumion', '40000'],
            ['Arjun Bose', 'arjun.bose@example.com', $d['Sales & Business Development'] ?? $design, 'Full Time', 'Sales Executive', 'Client handling, Negotiation', '35000'],
            ['Sneha Chatterjee', 'sneha.chatterjee@example.com', $d['Accounts & Finance Department'] ?? $design, 'Full Time', 'Accountant', 'Tally, GST filing', '38000'],
            ['Vikram Das', 'vikram.das@example.com', $design, 'Part Time', 'Site Supervisor', 'Carpentry supervision, Quality checks', '22000'],
            ['Pooja Nandi', 'pooja.nandi@example.com', $d['HR & Administration'] ?? $design, 'Full Time', 'HR Executive', 'Recruitment, Payroll', '30000'],
        ];

        $out = [];
        foreach ($rows as $i => [$name, $email, $dept, $type, $desig, $skills, $salary]) {
            $uid = DB::table('users')->insertGetId($this->user($name, $email, 'staff', 190 - $i));
            $sid = DB::table('staff')->insertGetId([
                'user_id' => $uid, 'staff_id' => 'STF-TMP-' . $uid, 'phone' => '98300' . str_pad((string) (41200 + $i * 37), 5, '0', STR_PAD_LEFT),
                'department_id' => $dept, 'employee_type_id' => $m['emptype'][$type], 'designation' => $desig,
                'skills' => $skills, 'salary' => $salary, 'notes' => null, 'status' => 'active',
            ] + $this->ts(190 - $i));
            DB::table('staff')->where('id', $sid)->update(['staff_id' => 'STF' . str_pad((string) $sid, 5, '0', STR_PAD_LEFT)]);
            $out[] = ['id' => $sid, 'user_id' => $uid, 'name' => $name];
        }
        return $out;
    }

    private function clients(): array
    {
        $rows = [
            ['Rohan Mukherjee', 'rohan.mukherjee@example.com', null, '9831012345', '14 Lake Road, Ballygunge, Kolkata', 'WB', '700019', null, 'WhatsApp', '10-15 Lakh', 'Prefers warm wood tones and hidden storage.'],
            ['Priya Agarwal', 'priya.agarwal@example.com', 'Agarwal Enterprises', '9830098765', '7 Camac Street, Kolkata', 'WB', '700017', '19AAKFA3172M1Z8', 'Email', '25-30 Lakh', 'Corporate office for 40 seats.'],
            ['Sanjay Ghosh', 'sanjay.ghosh@example.com', null, '9874455661', 'BL-12, Sector II, Salt Lake, Kolkata', 'WB', '700091', null, 'Phone', '4-5 Lakh', 'Modular kitchen with tall unit.'],
            ['Neha Kapoor', 'neha.kapoor@example.com', 'Kapoor Cafe LLP', '9437012233', 'Plot 88, Saheed Nagar, Bhubaneswar', 'OR', '751007', '21AAMFK8812Q1Z4', 'WhatsApp', '15-20 Lakh', 'Industrial-style cafe, 45 covers.'],
            ['Amit Banerjee', 'amit.banerjee@example.com', null, '9903344556', '22 GT Road, Howrah', 'WB', '711101', null, 'Phone', '8-10 Lakh', 'Old villa renovation, heritage features to retain.'],
            ['Kavita Singh', 'kavita.singh@example.com', 'Singh Associates', '9431055667', 'Main Road, Lalpur, Ranchi', 'JH', '834001', '20AAQFS5521L1Z2', 'Email', '6-8 Lakh', 'Law firm reception and waiting area.'],
        ];

        $out = [];
        foreach ($rows as $i => [$name, $email, $company, $phone, $addr, $state, $pin, $gstin, $comm, $budget, $notes]) {
            $uid = DB::table('users')->insertGetId($this->user($name, $email, 'client', 180 - $i * 5));
            $cid = DB::table('clients')->insertGetId([
                'user_id' => $uid, 'client_id' => 'CLINT-TMP-' . $uid, 'status' => 'active', 'company_name' => $company,
                'phone' => $phone, 'address' => $addr, 'client_state' => $state, 'pincode' => $pin, 'gstin' => $gstin,
                'preferred_communication' => $comm, 'budget_range' => $budget, 'notes' => $notes,
            ] + $this->ts(180 - $i * 5));
            DB::table('clients')->where('id', $cid)->update(['client_id' => 'CLINT' . str_pad((string) $cid, 5, '0', STR_PAD_LEFT)]);
            $out[] = ['id' => $cid, 'user_id' => $uid, 'name' => $name, 'state' => $state];
        }
        return $out;
    }

    private function vendors(array $m): array
    {
        $c = $m['vendorCat'];
        $rows = [
            ['Kolkata Woodcraft Works', 'Bapi Mondal', $c['Carpentry'], 'WB', '700039', '19AAGFK2231B1Z6'],
            ['Ray Electricals', 'Subrata Ray', $c['Electrical'], 'WB', '700029', null],
            ['Das Plumbing Services', 'Gopal Das', $c['Plumbing'], 'WB', '700034', null],
            ['ColorCraft Painters', 'Imran Sheikh', $c['Painting'], 'WB', '711102', '19AAHFC7710D1Z1'],
            ['SkyLine Ceilings', 'Rakesh Jha', $c['False Ceiling'], 'JH', '834002', '20AAJFS9910E1Z9'],
            ['Bhubaneswar Fabricators', 'Manas Patra', $c['Carpentry'], 'OR', '751010', null],
        ];
        $out = [];
        foreach ($rows as $i => [$name, $person, $cat, $state, $pin, $gstin]) {
            $email = Str::slug($name, '.') . '@example.com';
            $uid = DB::table('users')->insertGetId($this->user($name, $email, 'vendor', 185 - $i));
            $vid = DB::table('vendors')->insertGetId([
                'vendor_id' => 'VND-TMP-' . $uid, 'user_id' => $uid, 'contact_person' => $person,
                'phone' => '98310' . (22100 + $i * 211), 'email' => $email, 'address' => "Workshop {$i}, {$state}",
                'vendor_category_id' => $cat, 'status' => 'active', 'pincode' => $pin, 'vendor_state' => $state, 'gstin' => $gstin,
            ] + $this->ts(185 - $i));
            DB::table('vendors')->where('id', $vid)->update(['vendor_id' => 'CNT' . str_pad((string) $vid, 5, '0', STR_PAD_LEFT)]);
            $out[] = $vid;
        }
        return $out;
    }

    private function inventoryVendors(array $m): array
    {
        $c = $m['ivCat'];
        $rows = [
            ['Kolkata Timber Mart', 'Ashok Jain', $c['Plywood & Boards'], 'WB', '700007', '19AACFK4410A1Z5', 'Net 30', 5],
            ['Bengal Hardware House', 'Faizal Ahmed', $c['Hardware & Fittings'], 'WB', '700001', '19AABFB6620C1Z2', 'Net 15', 4],
            ['Ranchi Ply Traders', 'Manoj Sahu', $c['Laminates & Veneers'], 'JH', '834001', '20AADFR3390F1Z7', 'Advance 50%', 4],
            ['Eastern Paints & Chemicals', 'Debasish Pal', $c['Paints & Adhesives'], 'WB', '700046', '19AAEFE1180G1Z4', 'Net 30', 3],
        ];
        $out = [];
        foreach ($rows as $i => [$name, $person, $cat, $state, $pin, $gstin, $terms, $rating]) {
            $email = Str::slug($name, '.') . '@example.com';
            $uid = DB::table('users')->insertGetId($this->user($name, $email, 'inventory_vendor', 188 - $i));
            $id = DB::table('inventory_vendors')->insertGetId([
                'inventory_vendor_id' => 'IVND-TMP-' . $uid, 'user_id' => $uid, 'contact_person' => $person,
                'phone' => '98361' . (30400 + $i * 173), 'email' => $email, 'address' => "Godown {$i}, {$state}",
                'inventory_vendor_state' => $state, 'inventory_vendor_category_id' => $cat, 'pincode' => $pin,
                'gstin' => $gstin, 'payment_terms' => $terms, 'rating' => $rating, 'status' => 'active',
            ] + $this->ts(188 - $i));
            DB::table('inventory_vendors')->where('id', $id)->update(['inventory_vendor_id' => 'SUP' . str_pad((string) $id, 5, '0', STR_PAD_LEFT)]);
            $out[] = ['id' => $id, 'state' => $state];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ inventory */

    private function inventory(array $m, array $iv): array
    {
        $units = [];
        foreach ([['Sheet', 'sht'], ['Piece', 'pcs'], ['Litre', 'ltr'], ['Kilogram', 'kg'], ['Pair', 'pr']] as [$n, $s]) {
            $units[$s] = DB::table('inventory_units')->insertGetId(['name' => $n, 'short_name' => $s, 'status' => 'active'] + $this->ts(200));
        }
        $brands = [];
        foreach (['Greenply', 'Century', 'Merino', 'Hettich', 'Hafele', 'Ebco', 'Asian Paints', 'Pidilite'] as $b) {
            $brands[$b] = DB::table('inventory_brands')->insertGetId(['name' => $b, 'slug' => Str::slug($b), 'status' => 'active'] + $this->ts(200));
        }
        $cats = [];
        $tree = ['Boards' => ['Plywood', 'MDF', 'Veneer'], 'Surfaces' => ['Laminates'], 'Hardware' => ['Hinges', 'Channels', 'Handles', 'Locks & Fittings'], 'Finishes' => ['Paints', 'Adhesives']];
        foreach ($tree as $parent => $children) {
            $pid = DB::table('inventory_categories')->insertGetId(['name' => $parent, 'slug' => Str::slug($parent), 'parent_id' => null, 'status' => 'active'] + $this->ts(200));
            $cats[$parent] = $pid;
            foreach ($children as $child) {
                $cats[$child] = DB::table('inventory_categories')->insertGetId(['name' => $child, 'slug' => Str::slug($child), 'parent_id' => $pid, 'status' => 'active'] + $this->ts(200));
            }
        }

        // key => [name, sku, unit, brand, parent, sub, purchase, selling (GST incl.), gst, opening, min, vendor index, discount %]
        $rows = [
            'ply18'   => ['Greenply BWP Plywood 18mm (8x4)', 'CW-PLY-BWP-18', 'sht', 'Greenply', 'Boards', 'Plywood', 2800, 3600, 18, 60, 15, 0, 0],
            'ply12'   => ['Century MR Plywood 12mm (8x4)', 'CW-PLY-MR-12', 'sht', 'Century', 'Boards', 'Plywood', 1650, 2150, 18, 50, 15, 0, 0],
            'mdf18'   => ['Century Prelam MDF 18mm (8x4)', 'CW-MDF-PL-18', 'sht', 'Century', 'Boards', 'MDF', 1900, 2500, 18, 40, 10, 0, 0],
            'veneer'  => ['Greenply Teak Veneer 4mm (8x4)', 'CW-VEN-TEAK-4', 'sht', 'Greenply', 'Boards', 'Veneer', 3200, 4300, 18, 25, 30, 2, 0],
            'lam'     => ['Merino Matte Laminate 1mm (8x4)', 'CW-LAM-MER-1', 'sht', 'Merino', 'Surfaces', 'Laminates', 1100, 1550, 18, 80, 20, 2, 5],
            'hinge'   => ['Hettich Soft-Close Hinge 110Â°', 'CW-HW-HIN-SC', 'pcs', 'Hettich', 'Hardware', 'Hinges', 210, 320, 18, 400, 100, 1, 0],
            'channel' => ['Hafele Telescopic Channel 18"', 'CW-HW-CHN-18', 'pr', 'Hafele', 'Hardware', 'Channels', 380, 560, 18, 150, 40, 1, 0],
            'handle'  => ['Ebco Aluminium Profile Handle 12"', 'CW-HW-HDL-12', 'pcs', 'Ebco', 'Hardware', 'Handles', 140, 230, 18, 250, 50, 1, 0],
            'strut'   => ['Hafele Lift-Up Gas Strut', 'CW-HW-GAS-LU', 'pcs', 'Hafele', 'Hardware', 'Locks & Fittings', 450, 650, 18, 60, 15, 1, 0],
            'lock'    => ['Hettich Drawer Lock', 'CW-HW-LCK-DR', 'pcs', 'Hettich', 'Hardware', 'Locks & Fittings', 180, 280, 18, 0, 20, 1, 0],
            'paint'   => ['Asian Paints Royale Emulsion', 'CW-PNT-ROY-1L', 'ltr', 'Asian Paints', 'Finishes', 'Paints', 520, 720, 18, 200, 40, 3, 0],
            'glue'    => ['Fevicol SH Adhesive', 'CW-ADH-FEV-1K', 'kg', 'Pidilite', 'Finishes', 'Adhesives', 290, 390, 18, 120, 25, 3, 0],
        ];

        $items = [];
        foreach ($rows as $key => [$name, $sku, $unit, $brand, $parent, $sub, $buy, $sell, $gst, $open, $min, $vIdx, $disc]) {
            $id = DB::table('inventory_items')->insertGetId([
                'unit_id' => $units[$unit], 'brand_id' => $brands[$brand], 'name' => $name, 'sku' => $sku,
                'description' => "{$brand} {$sub} - demo stock item", 'stocks' => $open, 'purchase_price' => $buy,
                'selling_price' => $sell, 'status' => 'active', 'gst_rate' => $gst, 'discount_type' => 'percent',
                'discount_value' => $disc, 'minimum_stock' => $min, 'vendor_id' => $iv[$vIdx]['id'],
            ] + $this->ts(170));
            DB::table('inventory_item_category')->insert([
                ['inventory_item_id' => $id, 'inventory_category_id' => $cats[$parent], 'type' => 'category'],
                ['inventory_item_id' => $id, 'inventory_category_id' => $cats[$sub], 'type' => 'sub_category'],
            ]);
            if ($open > 0) {
                DB::table('inventory_batches')->insert([
                    'inventory_item_id' => $id, 'quantity' => $open, 'remaining_quantity' => $open, 'unit_cost' => $buy,
                    'selling_price' => $sell, 'reference_type' => 'opening', 'reference_id' => null,
                ] + $this->ts(170));
                DB::table('stock_transactions')->insert([
                    'inventory_item_id' => $id, 'type' => 'IN', 'quantity' => $open, 'reference_type' => 'opening',
                    'reference_id' => null, 'note' => 'Opening stock',
                ] + $this->ts(170));
            }
            $items[$key] = ['id' => $id, 'sku' => $sku, 'price' => $sell, 'gst' => $gst, 'disc' => $disc];
        }
        return $items;
    }

    /* ------------------------------------------------------------------ CRM */

    private function leads(array $m, array $staff): void
    {
        $src = $m['leadSource'];
        $st  = $m['leadStatus'];
        $rows = [
            ['Debjani Saha', 'Website', 'Residential', 'New', 4, '500000', 'Wants a 2BHK makeover in New Town.', 2],
            ['Ritwik Mitra', 'Instagram', 'Residential', 'Ongoing', 18, '1200000', 'Site visit done, awaiting quotation approval.', 3],
            ['Sunita Jha', 'Referral', 'Commercial', 'Ongoing', 25, '2200000', 'Boutique store in Park Street, referred by Priya Agarwal.', 5],
            ['Kunal Shah', 'Google Ads', 'Office', 'New', 2, '1800000', 'Co-working space, 60 seats.', 1],
            ['Meera Iyer', 'Facebook', 'Modular Kitchen', 'Converted', 160, '450000', 'Converted - kitchen project.', null],
            ['Tanmoy Halder', 'Walk-in', 'Renovation', 'Lost', 70, '300000', 'Budget mismatch, went with local carpenter.', null],
            ['Farhan Qureshi', 'Website', 'Commercial', 'Ongoing', 9, '1500000', 'Restaurant fit-out, needs 3D renders first.', 4],
            ['Ishita Basu', 'Instagram', 'Residential', 'New', 1, '800000', 'Saw our Ballygunge project reel.', 3],
            ['Gaurav Malhotra', 'Referral', 'Office', 'Converted', 120, '2800000', 'Converted - Agarwal Enterprises office.', null],
            ['Shreya Pal', 'Google Ads', 'Residential', 'Lost', 45, '600000', 'Postponed to next year.', null],
            ['Abhishek Rao', 'Facebook', 'Modular Kitchen', 'Ongoing', 12, '380000', 'Comparing two layout options.', 6],
        ];
        $next = (int) DB::table('leads')->max('id') + 1;
        foreach ($rows as $i => [$name, $source, $type, $status, $ago, $budget, $notes, $followIn]) {
            $sales = $staff[$i % 2 === 0 ? 3 : 0]['id']; // Arjun (sales) or Ananya (design)
            DB::table('leads')->insert([
                'lead_id' => 'LEAD' . str_pad((string) ($next + $i), 5, '0', STR_PAD_LEFT), 'name' => $name,
                'email' => Str::slug($name, '.') . '@example.com', 'phone' => '97480' . (10000 + $i * 731),
                'lead_source_id' => $src[$source], 'lead_type' => $type, 'inquiry_date' => $this->at($ago)->toDateString(),
                'budget_expectation' => $budget, 'lead_status_id' => $st[$status], 'notes' => $notes,
                'follow_up_date' => $followIn ? now()->addDays($followIn)->setTime(11, 30) : null,
                'staff_id' => $sales, 'status' => in_array($status, ['Lost']) ? 'inactive' : 'active',
            ] + $this->ts($ago));
        }
    }

    /* ------------------------------------------------------------------ projects */

    private function projects(array $m, array $c, array $s, array $v): array
    {
        $t = $m['projType'];
        $st = $m['projStatus'];
        // [name, client idx, type, status, start ago, est duration days, budget, actual cost, progress, location, staff idx, vendor idx]
        $rows = [
            ['Mukherjee 3BHK Interior', 0, 'Residential', 'In Progress', 100, 150, 1450000, 820000, 60, 'Ballygunge, Kolkata', [0, 1, 5], [0, 1, 3]],
            ['Agarwal Enterprises Office Fit-out', 1, 'Office', 'In Progress', 70, 120, 2800000, 960000, 35, 'Camac Street, Kolkata', [1, 2, 5], [0, 1, 4]],
            ['Ghosh Modular Kitchen', 2, 'Modular Kitchen', 'Completed', 165, 45, 420000, 398000, 100, 'Salt Lake, Kolkata', [0, 5], [0, 2]],
            ['Kapoor Cafe Interiors', 3, 'Commercial', 'Planning', 20, 90, 1800000, 0, 10, 'Saheed Nagar, Bhubaneswar', [0, 2], [5]],
            ['Banerjee Villa Renovation', 4, 'Renovation', 'On Hold', 85, 120, 950000, 210000, 25, 'GT Road, Howrah', [1, 5], [2, 3]],
            ['Singh Associates Reception', 5, 'Commercial', 'Completed', 140, 40, 650000, 612000, 100, 'Lalpur, Ranchi', [1, 2], [4]],
            ['Mukherjee Guest Room Makeover', 0, 'Residential', 'Planning', 5, 30, 300000, 0, 0, 'Ballygunge, Kolkata', [2], []],
        ];
        $out = [];
        foreach ($rows as [$name, $ci, $type, $status, $ago, $dur, $budget, $cost, $progress, $loc, $staffIdx, $vendorIdx]) {
            $start = $this->at($ago);
            $done  = $status === 'Completed';
            $pid = DB::table('projects')->insertGetId([
                'project_id' => 'PRJ-TMP-' . Str::random(6), 'name' => $name, 'client_id' => $c[$ci]['id'],
                'project_type_id' => $t[$type], 'project_status_id' => $st[$status], 'start_date' => $start->toDateString(),
                'estimated_end_date' => $start->copy()->addDays($dur)->toDateString(),
                'actual_end_date' => $done ? $start->copy()->addDays($dur + 5)->toDateString() : null,
                'estimated_budget' => $budget, 'actual_cost' => $cost ?: null, 'location' => $loc, 'progress' => $progress,
                'notes' => "Demo project for {$c[$ci]['name']}.", 'status' => 'active',
            ] + $this->ts($ago));
            DB::table('projects')->where('id', $pid)->update(['project_id' => 'PRJ' . str_pad((string) $pid, 5, '0', STR_PAD_LEFT)]);
            DB::table('client_project')->insert(['client_id' => $c[$ci]['id'], 'project_id' => $pid] + $this->ts($ago));
            foreach ($staffIdx as $si) {
                DB::table('project_staff')->insert(['project_id' => $pid, 'staff_id' => $s[$si]['id']] + $this->ts($ago));
            }
            foreach ($vendorIdx as $vi) {
                DB::table('project_vendor')->insert(['project_id' => $pid, 'vendor_id' => $v[$vi]]);
            }
            $out[] = ['id' => $pid, 'name' => $name, 'client' => $ci, 'ago' => $ago, 'status' => $status];
        }
        return $out;
    }

    private function tasks(array $m, array $p, array $s): void
    {
        $ts = $m['taskStatus'];
        $pr = $m['priority'];
        // [title, project idx, staff idx, priority, status, start ago, due offset days, done?]
        $rows = [
            ['Finalize living room 3D renders', 0, 2, 'High', 'Done', 95, 10, true],
            ['Wardrobe carcass fabrication', 0, 5, 'High', 'In Progress', 40, 35, false],
            ['Electrical conduit layout check', 0, 1, 'Medium', 'Review', 20, 12, false],
            ['Order teak veneer for TV unit', 0, 1, 'Urgent', 'To Do', 3, 5, false],
            ['Workstation layout approval', 1, 0, 'High', 'Done', 65, 7, true],
            ['False ceiling grid installation', 1, 5, 'Medium', 'In Progress', 25, 20, false],
            ['Conference room acoustic panels', 1, 2, 'Low', 'To Do', 5, 30, false],
            ['Kitchen handover & snag list', 2, 5, 'Medium', 'Done', 120, 5, true],
            ['Cafe mood board presentation', 3, 0, 'High', 'In Progress', 10, 4, false],
            ['Cafe site measurement', 3, 2, 'Medium', 'Done', 18, 3, true],
            ['Structural assessment report', 4, 1, 'Urgent', 'Review', 60, -10, false],
            ['Reception desk polishing', 5, 5, 'Low', 'Done', 100, 6, true],
            ['Guest room concept sketches', 6, 0, 'Medium', 'To Do', 2, 10, false],
            ['Collect payment follow-up docs', 1, 1, 'Medium', 'In Progress', 7, 3, false],
        ];
        foreach ($rows as $i => [$title, $pi, $si, $prio, $status, $ago, $dueIn, $done]) {
            $start = $this->at($ago);
            // A negative offset means the task is already overdue relative to today.
            $due   = $dueIn < 0 ? now()->addDays($dueIn) : $start->copy()->addDays($dueIn);
            $tid = DB::table('tasks')->insertGetId([
                'task_id' => 'TASK' . str_pad((string) ((int) DB::table('tasks')->max('id') + 1), 5, '0', STR_PAD_LEFT),
                'title' => $title, 'project_id' => $p[$pi]['id'], 'assigned_to' => $s[$si]['user_id'],
                'priority_id' => $pr[$prio], 'status_id' => $ts[$status], 'start_date' => $start->toDateString(),
                'due_date' => $due->toDateString(), 'actual_due_date' => $done ? $due->copy()->subDay()->toDateString() : null,
                'description' => "{$title} for {$p[$pi]['name']}.", 'documents' => null, 'status' => 'active',
            ] + $this->ts($ago));
            DB::table('task_user')->insert(['task_id' => $tid, 'user_id' => $s[$si]['user_id']] + $this->ts($ago));
        }
    }

    private function comments(array $p, array $c, array $s): void
    {
        $threads = [
            [0, 'admin', 'Living room renders shared - please review the TV unit options A and B.', 'client', 'Option B looks great, but can we make the shelves walnut?', 90],
            [0, 'staff', 'Wardrobe carcass 70% done. Shutters arrive next week.', 'client', 'Thanks! Please share photos when the shutters are fitted.', 15],
            [1, 'admin', 'Workstation layout v3 attached. 42 seats with 2 cabins.', 'client', 'Approved. Please proceed with procurement.', 60],
            [2, 'admin', 'Kitchen handed over. Warranty card for hinges & channels emailed.', 'client', 'Very happy with the finish, thank you team!', 118],
            [3, 'staff', 'Mood board v1 ready - industrial theme with exposed brick.', 'client', 'Love it. Can we add more greenery near the windows?', 8],
        ];
        foreach ($threads as [$pi, $role, $msg, $replyRole, $reply, $ago]) {
            $uid = $role === 'admin' ? $this->adminId : $s[0]['user_id'];
            $parent = DB::table('project_comments')->insertGetId([
                'project_id' => $p[$pi]['id'], 'user_id' => $uid, 'user_type' => $role, 'comment' => $msg, 'parent_id' => null,
            ] + $this->ts($ago));
            DB::table('project_comments')->insert([
                'project_id' => $p[$pi]['id'], 'user_id' => $c[$p[$pi]['client']]['user_id'], 'user_type' => $replyRole,
                'comment' => $reply, 'parent_id' => $parent,
            ] + $this->ts($ago - 1));
        }
    }

    private function documents(array $p, array $c): void
    {
        $docs = [
            [0, 'Quotation - Mukherjee 3BHK', true, 98],
            [0, 'Work Agreement - Mukherjee 3BHK', true, 96],
            [1, 'Quotation - Agarwal Office Fit-out', true, 68],
            [1, 'Design Approval Form - Office Layout v3', false, 58],
            [3, 'Proposal - Kapoor Cafe Interiors', false, 15],
            [2, 'Handover Certificate - Ghosh Kitchen', true, 118],
        ];
        foreach ($docs as $i => [$pi, $title, $signed, $ago]) {
            $path = 'documents/demo-' . Str::slug($title) . '.pdf';
            Storage::disk('public')->put($path, self::pdf($title));
            $signedPath = null;
            if ($signed) {
                $signedPath = 'documents/signed/demo-' . Str::slug($title) . '-signed.pdf';
                Storage::disk('public')->put($signedPath, self::pdf($title . ' (signed by client)'));
            }
            DB::table('documents')->insert([
                'project_id' => $p[$pi]['id'], 'user_id' => $c[$p[$pi]['client']]['user_id'], 'title' => $title,
                'file_path' => $path, 'is_signed' => $signed, 'signed_file_path' => $signedPath,
            ] + $this->ts($ago));
        }
    }

    /** Minimal one-page PDF so document links open. */
    public static function pdf(string $text): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 18 Tf 72 720 Td (ChiselWood Interiors) Tj 0 -32 Td /F1 13 Tf ({$text}) Tj 0 -24 Td /F1 10 Tf (Demo document generated by DemoDataSeeder) Tj ET";
        $objs = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $out = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $n => $o) {
            $offsets[] = strlen($out);
            $out .= ($n + 1) . " 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $out .= sprintf("%010d 00000 n \n", $off);
        }
        return $out . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    /* ------------------------------------------------------------------ purchasing */

    private function purchasing(array $iv, array $items): void
    {
        $company = 'WB';
        // [inv vendor idx, ordered ago, expected in, status, lines [item, qty, rate (GST incl.), received qty], GRN ago]
        $orders = [
            [0, 150, 7, 'received', [['ply18', 40, 3300, 40], ['ply12', 30, 1950, 30]], 145],
            [1, 90, 10, 'partially_received', [['hinge', 300, 245, 300], ['channel', 100, 440, 60], ['lock', 80, 210, 80]], 85],
            [2, 14, 10, 'approved', [['veneer', 20, 3700, 0], ['mdf18', 25, 2180, 0]], null],
            [0, 3, 15, 'draft', [['lam', 50, 1280, 0]], null],
            [3, 40, 5, 'cancelled', [['paint', 100, 610, 0]], null],
        ];

        foreach ($orders as $n => [$vi, $ago, $expIn, $status, $lines, $grnAgo]) {
            $vendor = $iv[$vi];
            $gstType = $vendor['state'] === $company ? 'cgst_sgst' : 'igst';
            $poNo = 'PO-' . $this->at($ago)->format('Ymd') . sprintf('%06d', 100000 + $n);
            $poId = DB::table('purchase_orders')->insertGetId([
                'po_number' => $poNo, 'vendor_id' => $vendor['id'], 'order_date' => $this->at($ago)->toDateString(),
                'expected_delivery_date' => $this->at($ago - $expIn)->toDateString(), 'status' => $status,
                'notes' => $status === 'cancelled' ? 'Cancelled - vendor could not meet delivery date.' : null,
                'created_by' => $this->adminId, 'gst_type' => $gstType,
            ] + $this->ts($ago));

            $tot = ['subtotal' => 0, 'taxable_amount' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
            $poLines = [];
            foreach ($lines as [$key, $qty, $rate, $recv]) {
                $it = $items[$key];
                $line = $qty * $rate;
                $taxable = $line / (1 + $it['gst'] / 100);
                [$cg, $sg, $ig] = $this->split($line - $taxable, $gstType);
                $poItemId = DB::table('purchase_order_items')->insertGetId([
                    'purchase_order_id' => $poId, 'inventory_item_id' => $it['id'], 'hsn' => $it['sku'], 'quantity' => $qty,
                    'unit_price' => $rate, 'gst_rate' => $it['gst'], 'item_subtotal' => $line, 'taxable_amount' => round($taxable, 2),
                    'gst_type' => $gstType, 'cgst' => round($cg, 2), 'sgst' => round($sg, 2), 'igst' => round($ig, 2),
                    'total' => $line, 'received_quantity' => $recv,
                ] + $this->ts($ago));
                $tot['subtotal'] += $line;
                $tot['taxable_amount'] += $taxable;
                $tot['cgst'] += $cg;
                $tot['sgst'] += $sg;
                $tot['igst'] += $ig;
                $poLines[] = [$poItemId, $it, $recv, $rate];
            }
            DB::table('purchase_orders')->where('id', $poId)->update([
                'subtotal' => round($tot['subtotal'], 2), 'taxable_amount' => round($tot['taxable_amount'], 2),
                'cgst' => round($tot['cgst'], 2), 'sgst' => round($tot['sgst'], 2), 'igst' => round($tot['igst'], 2),
                'tax_amount' => round($tot['cgst'] + $tot['sgst'] + $tot['igst'], 2), 'total_amount' => round($tot['subtotal'], 2),
            ]);

            if ($grnAgo === null) {
                continue;
            }

            // Goods receipt - mirrors GoodsReceiptController@store
            $grnNo = 'GR-' . $this->at($grnAgo)->format('Ymd') . sprintf('%06d', 100000 + $n);
            $grnId = DB::table('goods_receipts')->insertGetId([
                'receipt_number' => $grnNo, 'purchase_order_id' => $poId, 'vendor_id' => $vendor['id'],
                'receipt_date' => $this->at($grnAgo)->toDateString(), 'created_by' => $this->adminId,
            ] + $this->ts($grnAgo));
            foreach ($poLines as [$poItemId, $it, $recv, $rate]) {
                if ($recv <= 0) {
                    continue;
                }
                DB::table('goods_receipt_items')->insert([
                    'goods_receipt_id' => $grnId, 'purchase_order_item_id' => $poItemId, 'inventory_item_id' => $it['id'],
                    'received_quantity' => $recv, 'unit_cost' => $rate, 'selling_price' => $it['price'], 'total' => $recv * $rate,
                ] + $this->ts($grnAgo));
                DB::table('inventory_items')->where('id', $it['id'])->increment('stocks', $recv, ['purchase_price' => $rate]);
                DB::table('stock_transactions')->insert([
                    'inventory_item_id' => $it['id'], 'type' => 'IN', 'quantity' => $recv, 'reference_type' => 'goods_receipt',
                    'reference_id' => $grnId, 'note' => 'Goods Receipt #' . $grnNo,
                ] + $this->ts($grnAgo));
                DB::table('inventory_batches')->insert([
                    'inventory_item_id' => $it['id'], 'quantity' => $recv, 'remaining_quantity' => $recv, 'unit_cost' => $rate,
                    'selling_price' => $it['price'], 'reference_type' => 'goods_receipt', 'reference_id' => $grnId,
                ] + $this->ts($grnAgo));
            }
        }
    }

    /* ------------------------------------------------------------------ sales */

    private function invoices(array $c, array $items): array
    {
        $fifo = new FifoService();
        // [client idx, ago, final?, invoice discount, lines [item, qty], payments [[days after, % of total, method]]]
        $rows = [
            [2, 150, true, 0, [['ply18', 12], ['lam', 15], ['hinge', 40], ['channel', 12], ['handle', 20]], [[0, 50, 'Bank Transfer'], [20, 50, 'UPI']]],
            [5, 120, true, 500, [['mdf18', 10], ['lam', 10], ['ply12', 8], ['paint', 40]], [[10, 100, 'Cheque']]],
            [0, 90, true, 0, [['ply18', 15], ['ply12', 10], ['hinge', 60], ['strut', 8]], [[5, 40, 'Bank Transfer']]],
            [1, 60, true, 1000, [['ply18', 20], ['mdf18', 12], ['lam', 25], ['handle', 40], ['glue', 15]], [[7, 50, 'Bank Transfer'], [30, 20, 'UPI']]],
            [0, 30, true, 0, [['veneer', 6], ['paint', 30], ['channel', 16], ['lock', 10]], []],
            [3, 12, true, 0, [['lam', 10], ['hinge', 30], ['glue', 8]], []],
            [1, 2, false, 0, [['ply18', 5], ['handle', 10]], []],
        ];

        $out = [];
        foreach ($rows as $n => [$ci, $ago, $final, $invDisc, $lines, $payments]) {
            $client  = $c[$ci];
            $gstType = $client['state'] === 'WB' ? 'cgst_sgst' : 'igst';
            $date    = $this->at($ago);
            $no      = ($final ? 'INV-' : 'DRAFT-') . $date->format('Ymd') . sprintf('%06d', 110000 + $n);

            $invId = DB::table('invoices')->insertGetId([
                'invoice_no' => $no, 'client_id' => $client['id'], 'invoice_date' => $date->toDateString(),
                'subtotal' => 0, 'grand_total' => 0, 'discount' => $invDisc, 'gst_type' => $gstType,
                'payment_status' => 'unpaid', 'status' => 'active', 'is_final' => $final,
            ] + $this->ts($ago));

            $sub = $cg = $sg = $ig = 0;
            $itemRows = [];
            foreach ($lines as [$key, $qty]) {
                $it    = $items[$key];
                $gross = $qty * $it['price'];
                $dAmt  = $gross * $it['disc'] / 100;
                $net   = $gross - $dAmt;
                $taxable = $net * 100 / (100 + $it['gst']);
                [$c1, $s1, $i1] = $this->split($net - $taxable, $gstType);

                $fifoCost = 0;
                if ($final) {
                    $fifoCost = $fifo->consume($it['id'], $qty)['total_cost'];
                    DB::table('inventory_items')->where('id', $it['id'])->decrement('stocks', $qty);
                    DB::table('stock_transactions')->insert([
                        'inventory_item_id' => $it['id'], 'type' => 'OUT', 'quantity' => $qty, 'reference_type' => 'invoice',
                        'reference_id' => $invId, 'note' => 'Invoice #' . $no,
                    ] + $this->ts($ago));
                }
                $rowId = DB::table('invoice_items')->insertGetId([
                    'invoice_id' => $invId, 'inventory_item_id' => $it['id'], 'hsn' => $it['sku'], 'quantity' => $qty,
                    'unit_price' => $it['price'], 'gst_rate' => $it['gst'], 'total_price' => round($net, 2),
                    'discount_type' => 'percent', 'discount_value' => $it['disc'], 'discount_amount' => round($dAmt, 2),
                    'item_subtotal' => round($gross, 2), 'taxable_amount' => round($taxable, 2), 'gst_type' => $gstType,
                    'cgst' => round($c1, 2), 'sgst' => round($s1, 2), 'igst' => round($i1, 2),
                    'fifo_cost' => round($fifoCost, 2), 'profit' => $final ? round($taxable - $fifoCost, 2) : 0,
                ] + $this->ts($ago));
                $itemRows[] = ['id' => $rowId, 'key' => $key, 'qty' => $qty];
                $sub += $taxable;
                $cg += $c1;
                $sg += $s1;
                $ig += $i1;
            }

            $grand = round(max($sub + $cg + $sg + $ig - $invDisc, 0), 2);
            DB::table('invoices')->where('id', $invId)->update([
                'taxable_amount' => round($sub, 2), 'subtotal' => round($sub, 2), 'tax' => round($cg + $sg + $ig, 2),
                'cgst' => round($cg, 2), 'sgst' => round($sg, 2), 'igst' => round($ig, 2), 'grand_total' => $grand,
            ]);

            if (!$final) {
                continue; // drafts have no ledger, stock or payments yet
            }

            DB::table('client_ledgers')->insert([
                'client_id' => $client['id'], 'date' => $date->toDateString(), 'type' => 'invoice',
                'reference_type' => 'invoice', 'reference_id' => $invId, 'debit' => $grand,
            ] + $this->ts($ago));

            $paid = 0;
            foreach ($payments as $k => [$after, $pct, $method]) {
                $amt = $k === count($payments) - 1 && array_sum(array_column($payments, 1)) === 100
                    ? round($grand - $paid, 2)
                    : round($grand * $pct / 100, 2);
                $paid += $amt;
                $pAgo = $ago - $after;
                $pid = DB::table('payments')->insertGetId([
                    'invoice_id' => $invId, 'amount' => $amt, 'due_amount' => round($grand - $paid, 2),
                    'payment_method' => $method, 'payment_date' => $this->at($pAgo)->toDateString(),
                    'receipt_no' => 'RCPT-' . $this->at($pAgo)->format('Ymd') . sprintf('%06d', 120000 + $n * 10 + $k),
                ] + $this->ts($pAgo));
                DB::table('client_ledgers')->insert([
                    'client_id' => $client['id'], 'date' => $this->at($pAgo)->toDateString(), 'type' => 'payment',
                    'reference_type' => 'invoice_payment', 'reference_id' => $pid, 'credit' => $amt,
                ] + $this->ts($pAgo));
            }
            DB::table('invoices')->where('id', $invId)->update([
                'payment_status' => $paid >= $grand ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
            ]);

            $out[] = ['id' => $invId, 'no' => $no, 'client' => $ci, 'ago' => $ago, 'items' => $itemRows, 'grand' => $grand, 'paid' => $paid, 'gst' => $gstType];
        }
        return $out;
    }

    private function creditNote(array $inv, array $c): void
    {
        // Customer returned 2 sheets of 12mm plywood from the 3rd invoice (Rohan Mukherjee).
        $invoice = $inv[2];
        $line = collect($invoice['items'])->firstWhere('key', 'ply12');
        $row  = DB::table('invoice_items')->find($line['id']);
        $qty  = 2;
        $ratio = $qty / $row->quantity;
        $ago  = $invoice['ago'] - 10;

        $sub  = $row->unit_price * $qty;
        $tax  = $row->taxable_amount * $ratio;
        $cg = $row->cgst * $ratio;
        $sg = $row->sgst * $ratio;
        $ig = $row->igst * $ratio;
        $unitCost = $row->fifo_cost / $row->quantity;
        $no = 'CN-' . $this->at($ago)->format('Ymd') . '130001';

        $cnId = DB::table('credit_notes')->insertGetId([
            'credit_note_no' => $no, 'invoice_id' => $invoice['id'], 'client_id' => $c[$invoice['client']]['id'],
            'credit_date' => $this->at($ago)->toDateString(), 'subtotal' => round($sub, 2), 'taxable_amount' => round($tax, 2),
            'cgst' => round($cg, 2), 'sgst' => round($sg, 2), 'igst' => round($ig, 2), 'gst_type' => $invoice['gst'],
            'grand_total' => round($sub, 2), 'reason' => 'Two sheets returned - surplus after wardrobe measurement revision.',
            'status' => 'active', 'locked' => true,
        ] + $this->ts($ago));
        DB::table('credit_note_items')->insert([
            'credit_note_id' => $cnId, 'inventory_item_id' => $row->inventory_item_id, 'quantity' => $qty,
            'unit_price' => $row->unit_price, 'taxable_amount' => round($tax, 2), 'cgst' => round($cg, 2),
            'sgst' => round($sg, 2), 'igst' => round($ig, 2), 'gst_rate' => $row->gst_rate, 'hsn_code' => $row->hsn,
            'fifo_cost' => round($unitCost * $qty, 2), 'profit' => round(($row->unit_price - $unitCost) * $qty, 2),
            'total_price' => round($sub, 2),
        ] + $this->ts($ago));

        DB::table('inventory_items')->where('id', $row->inventory_item_id)->increment('stocks', $qty);
        DB::table('inventory_batches')->insert([
            'inventory_item_id' => $row->inventory_item_id, 'quantity' => $qty, 'remaining_quantity' => $qty,
            'unit_cost' => round($unitCost, 2), 'selling_price' => $row->unit_price, 'reference_type' => 'credit_note',
            'reference_id' => $cnId,
        ] + $this->ts($ago));
        DB::table('stock_transactions')->insert([
            'inventory_item_id' => $row->inventory_item_id, 'type' => 'IN', 'quantity' => $qty, 'reference_type' => 'credit_note',
            'reference_id' => $cnId, 'note' => 'Credit Note #' . $no,
        ] + $this->ts($ago));
    }

    private function serviceInvoices(array $c): void
    {
        // [client idx, ago, final?, lines [name, price GST incl., gst%], payments [[days after, amount|'full', method]]]
        $rows = [
            [2, 160, true, [['Kitchen design consultation', 15000, 18], ['3D visualisation (2 views)', 8000, 18]], [[3, 'full', 'UPI']]],
            [0, 98, true, [['Interior design fee - Phase 1 (concept)', 60000, 18], ['Site measurement & survey', 5000, 18]], [[2, 'full', 'Bank Transfer']]],
            [1, 68, true, [['Office space planning & design fee', 120000, 18], ['Project management fee - Month 1', 35000, 18]], [[5, 100000, 'Bank Transfer']]],
            [5, 135, true, [['Reception design & supervision', 45000, 18]], [[7, 'full', 'Cheque']]],
            [3, 15, true, [['Cafe concept design fee', 75000, 18]], []],
            [0, 25, true, [['Interior design fee - Phase 2 (execution)', 90000, 18]], [[4, 40000, 'UPI']]],
            [4, 1, false, [['Renovation feasibility study', 20000, 18]], []],
        ];
        foreach ($rows as $n => [$ci, $ago, $final, $lines, $payments]) {
            $client  = $c[$ci];
            $gstType = $client['state'] === 'WB' ? 'cgst_sgst' : 'igst';
            $no = ($final ? 'INV-' : 'DRAFT-') . $this->at($ago)->format('Ymd') . sprintf('%06d', 140000 + $n);
            $sid = DB::table('service_invoices')->insertGetId([
                'invoice_no' => $no, 'client_id' => $client['id'], 'invoice_date' => $this->at($ago)->toDateString(),
                'subtotal' => 0, 'grand_total' => 0, 'payment_status' => 'unpaid', 'status' => 'active',
                'gst_type' => $gstType, 'is_final' => $final,
            ] + $this->ts($ago));

            $sub = $cg = $sg = $ig = 0;
            foreach ($lines as [$name, $price, $rate]) {
                $taxable = $price * 100 / (100 + $rate);
                [$c1, $s1, $i1] = $this->split($price - $taxable, $gstType);
                DB::table('service_invoice_items')->insert([
                    'service_invoice_id' => $sid, 'service_name' => $name, 'unit_price' => $price,
                    'taxable_amount' => round($taxable, 2), 'gst_rate' => $rate, 'cgst' => round($c1, 2),
                    'sgst' => round($s1, 2), 'igst' => round($i1, 2), 'total_price' => $price,
                ] + $this->ts($ago));
                $sub += $taxable;
                $cg += $c1;
                $sg += $s1;
                $ig += $i1;
            }
            $grand = round($sub + $cg + $sg + $ig, 2);
            DB::table('service_invoices')->where('id', $sid)->update([
                'taxable_amount' => round($sub, 2), 'subtotal' => round($sub, 2), 'tax' => round($cg + $sg + $ig, 2),
                'cgst' => round($cg, 2), 'sgst' => round($sg, 2), 'igst' => round($ig, 2), 'grand_total' => $grand,
            ]);

            if (!$final) {
                continue;
            }
            DB::table('client_ledgers')->insert([
                'client_id' => $client['id'], 'date' => $this->at($ago)->toDateString(), 'type' => 'service_invoice',
                'reference_type' => 'service_invoice', 'reference_id' => $sid, 'debit' => $grand,
            ] + $this->ts($ago));

            $paid = 0;
            foreach ($payments as $k => [$after, $amount, $method]) {
                $amt = $amount === 'full' ? $grand - $paid : $amount;
                $paid += $amt;
                $pAgo = $ago - $after;
                $pid = DB::table('payments')->insertGetId([
                    'service_invoice_id' => $sid, 'invoice_id' => null, 'amount' => $amt, 'due_amount' => round($grand - $paid, 2),
                    'payment_method' => $method, 'payment_date' => $this->at($pAgo)->toDateString(),
                    'receipt_no' => 'SRV-RCPT-' . $this->at($pAgo)->format('Ymd') . sprintf('%06d', 150000 + $n * 10 + $k),
                ] + $this->ts($pAgo));
                DB::table('client_ledgers')->insert([
                    'client_id' => $client['id'], 'date' => $this->at($pAgo)->toDateString(), 'type' => 'payment',
                    'reference_type' => 'service_payment', 'reference_id' => $pid, 'credit' => $amt,
                ] + $this->ts($pAgo));
            }
            DB::table('service_invoices')->where('id', $sid)->update([
                'payment_status' => $paid >= $grand ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
            ]);
        }
    }

    private function expenses(array $m): void
    {
        $e = $m['expCat'];
        $n = 0;
        // Six months of recurring costs plus a few one-offs.
        for ($month = 5; $month >= 0; $month--) {
            $base = now()->subMonths($month)->startOfMonth();
            $recurring = [
                ['Office Rent', 45000, 'Bank Transfer', 'Park Street office rent', 2],
                ['Salaries', 302000, 'Bank Transfer', 'Monthly staff payroll', 1],
                ['Utilities', 6200 + $month * 340, 'UPI', 'Electricity & internet', 8],
                ['Transport', 4800 + $month * 510, 'Cash', 'Site visits & material transport', 15],
            ];
            foreach ($recurring as [$cat, $amt, $method, $note, $day]) {
                $date = $base->copy()->addDays($day - 1);
                if ($date->isFuture()) {
                    continue;
                }
                $n++;
                DB::table('expenses')->insert([
                    'expense_number' => 'EXP-' . $date->format('Ymd') . sprintf('%04d', $n), 'expense_category_id' => $e[$cat],
                    'expense_date' => $date->toDateString(), 'amount' => $amt, 'payment_method' => $method,
                    'note' => $note . ' - ' . $date->format('M Y'), 'is_approved' => $month > 0, 'created_by' => $this->adminId,
                    'created_at' => $date, 'updated_at' => $date,
                ]);
            }
        }
        $oneOff = [
            ['Marketing', 25000, 'Bank Transfer', 'Instagram & Google Ads campaign', 75],
            ['Office Supplies', 8400, 'UPI', 'Printer toner, stationery, sample boards', 40],
            ['Site Expenses', 12500, 'Cash', 'Debris removal - Banerjee villa', 55],
            ['Marketing', 18000, 'Bank Transfer', 'Interior design expo stall', 20],
        ];
        foreach ($oneOff as [$cat, $amt, $method, $note, $ago]) {
            $n++;
            DB::table('expenses')->insert([
                'expense_number' => 'EXP-' . $this->at($ago)->format('Ymd') . sprintf('%04d', $n), 'expense_category_id' => $e[$cat],
                'expense_date' => $this->at($ago)->toDateString(), 'amount' => $amt, 'payment_method' => $method,
                'note' => $note, 'is_approved' => $ago > 30, 'created_by' => $this->adminId,
            ] + $this->ts($ago));
        }
    }
}
