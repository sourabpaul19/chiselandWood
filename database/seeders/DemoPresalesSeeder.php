<?php

namespace Database\Seeders;

use App\Models\Estimate;
use App\Models\EstimateVersion;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\RateItem;
use App\Services\EstimateCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo pre-sales data: rate library with history, customer master details, decision makers,
 * lead-screen fields, tenders (GO / pending / NO-GO), versioned estimates and a quotation.
 * Run: php artisan db:seed --class=DemoPresalesSeeder   (skips if the rate library already has data)
 */
class DemoPresalesSeeder extends Seeder
{
    public function run(): void
    {
        if (RateItem::exists()) {
            $this->command?->info('Pre-sales demo data already present.');

            return;
        }
        $calc = app(EstimateCalculator::class);
        $user = fn ($email) => DB::table('users')->where('email', $email)->value('id');
        $admin = $user('admin@test.com');
        $director = $user('director@test.com') ?? $admin;
        $sales = $user('sales@test.com') ?? $admin;
        $code = fn ($n) => DB::table('cost_codes')->where('name', $n)->value('id');
        $vendor = fn ($i) => DB::table('inventory_vendors')->orderBy('id')->skip($i)->value('id');

        /* ---------------- Rate library (with a year of history) ---------------- */
        // [name, type, uom, rate now, cost code, wastage, spec, [history factors oldest->newest], inventory item id]
        $rates = [
            ['BWP plywood 18mm', 'material', 'sheet', 3300, 'Furniture', 5, 'Greenply BWP, IS:710, 8x4 ft', [0.92, 0.95, 1.0], 1],
            ['MR plywood 12mm', 'material', 'sheet', 1950, 'Furniture', 5, 'Century MR, 8x4 ft', [0.94, 1.0], 2],
            ['Laminate 1mm matte', 'material', 'sheet', 1100, 'Furniture', 8, 'Merino matte, 8x4 ft', [0.96, 1.0], 5],
            ['Teak veneer 4mm', 'material', 'sheet', 3200, 'Furniture', 10, 'Greenply natural teak', [0.9, 0.97, 1.0], 4],
            ['Soft-close hinge', 'material', 'nos', 245, 'Hardware', 0, 'Hettich 110°, clip-on', [0.95, 1.0], 6],
            ['Telescopic channel 18"', 'material', 'pair', 440, 'Hardware', 0, 'Hafele, 45 kg', [1.0], 7],
            ['Vitrified tile 600x600', 'material', 'sq.ft', 68, 'Flooring', 7, 'Kajaria glazed vitrified, matt', [0.9, 0.96, 1.0], null],
            ['Gypsum board 12.5mm', 'material', 'sq.ft', 38, 'False Ceiling', 5, 'Saint-Gobain Gyproc with GI framing', [0.95, 1.0], null],
            ['Royale emulsion', 'material', 'litre', 520, 'Painting', 3, 'Asian Paints Royale, 2 coats', [0.93, 1.0], 11],
            ['Modular switch & socket point', 'material', 'point', 650, 'Electrical', 0, 'Legrand Myrius, incl. box & plate', [1.0], null],
            ['LED panel 15W', 'material', 'nos', 780, 'Electrical', 0, 'Philips slim round, 4000K', [1.05, 1.0], null],
            ['Carpenter', 'labour', 'man-day', 1100, 'Labour', 0, 'Skilled, 8 hours', [0.91, 1.0], null],
            ['Painter', 'labour', 'man-day', 900, 'Labour', 0, 'Skilled, 8 hours', [0.94, 1.0], null],
            ['Electrician', 'labour', 'man-day', 1000, 'Labour', 0, 'Licensed, 8 hours', [1.0], null],
            ['Helper', 'labour', 'man-day', 650, 'Labour', 0, 'Unskilled, 8 hours', [0.92, 1.0], null],
            ['Tile laying labour', 'labour', 'sq.ft', 22, 'Labour', 0, 'Incl. levelling & grouting', [0.9, 1.0], null],
            ['Wardrobe fabrication (factory)', 'subcontract', 'sq.ft', 950, 'Furniture', 0, 'Carcass + shutters, laminate finish, excl. hardware', [0.95, 1.0], null],
            ['Modular kitchen carcass', 'subcontract', 'r.ft', 4200, 'Furniture', 0, 'BWP carcass, acrylic shutters', [0.97, 1.0], null],
            ['Gypsum ceiling (supply & fix)', 'subcontract', 'sq.ft', 95, 'False Ceiling', 0, 'Incl. framing, jointing, primer', [0.92, 1.0], null],
            ['UPVC window', 'subcontract', 'sq.ft', 520, 'UPVC', 0, 'Fenesta, sliding, 5mm glass', [1.0], null],
            ['Scaffolding hire', 'equipment', 'day', 450, 'Equipment', 0, 'Up to 12 ft, per set', [1.0], null],
            ['Tempo delivery (city)', 'transport', 'trip', 1800, 'Transport', 0, 'Kolkata city, one way', [0.9, 1.0], null],
            ['Debris removal', 'transport', 'trip', 2500, 'Transport', 0, 'Incl. loading', [1.0], null],
        ];
        $rateIds = [];
        foreach ($rates as $k => [$name, $type, $uom, $rate, $cc, $wst, $spec, $hist, $inv]) {
            $r = RateItem::create(['name' => $name, 'type' => $type, 'uom' => $uom, 'current_rate' => $rate, 'cost_code_id' => $code($cc),
                'wastage_pct' => $wst, 'specification' => $spec, 'inventory_item_id' => $inv, 'gst_rate' => $type === 'material' ? 18 : null, 'status' => 'active']);
            $n = count($hist);
            foreach ($hist as $i => $f) {
                $r->history()->create(['rate' => round($rate * $f, 2), 'effective_from' => now()->subMonths(($n - 1 - $i) * 4 + 1)->toDateString(),
                    'source' => $i === $n - 1 ? 'quote' : 'manual', 'inventory_vendor_id' => $type === 'material' ? $vendor($k % 4) : null,
                    'vendor_name' => $type === 'labour' ? 'Labour contractor - Biswas & Sons' : null, 'user_id' => $admin,
                    'note' => $i === 0 ? 'Opening rate' : ($f < 1 ? 'Revised' : 'Current market rate')]);
            }
            if ($type === 'material' && $k % 3 === 0) {   // a competing vendor quote
                $r->history()->create(['rate' => round($rate * 1.04, 2), 'effective_from' => now()->subDays(20)->toDateString(), 'source' => 'quote',
                    'inventory_vendor_id' => $vendor(($k + 1) % 4), 'user_id' => $admin, 'note' => 'Alternate vendor quote']);
                $r->update(['current_rate' => $rate]); // keep the cheaper rate current
            }
            $rateIds[$name] = $r->id;
        }

        /* ---------------- Customer master + decision makers ---------------- */
        $clients = [
            'priya.agarwal@example.com' => ['trade_name' => 'Agarwal Group', 'customer_type' => 'Corporate', 'industry' => 'Corporate office', 'pan' => 'AAACA1234K',
                'credit_limit' => 1500000, 'payment_terms_days' => 30, 'tds_applicable' => true, 'tds_rate' => 2, 'gst_treatment' => 'registered', 'rating' => 'A', 'payment_behaviour' => 'prompt'],
            'neha.kapoor@example.com' => ['customer_type' => 'Corporate', 'industry' => 'F&B', 'credit_limit' => 500000, 'payment_terms_days' => 15, 'gst_treatment' => 'registered', 'rating' => 'B', 'payment_behaviour' => 'average'],
            'rohan.mukherjee@example.com' => ['customer_type' => 'Individual', 'industry' => 'Residential', 'payment_terms_days' => 7, 'gst_treatment' => 'unregistered', 'rating' => 'B', 'payment_behaviour' => 'prompt'],
            'kavita.singh@example.com' => ['customer_type' => 'Architect / PMC', 'industry' => 'Real estate', 'credit_limit' => 800000, 'payment_terms_days' => 45, 'gst_treatment' => 'registered', 'rating' => 'C', 'payment_behaviour' => 'slow'],
        ];
        foreach ($clients as $email => $fields) {
            $cid = DB::table('clients as c')->join('users as u', 'u.id', '=', 'c.user_id')->where('u.email', $email)->value('c.id');
            if (!$cid) {
                continue;
            }
            DB::table('clients')->where('id', $cid)->update($fields + ['relationship_owner_id' => $sales]);
            if ($email === 'priya.agarwal@example.com') {
                DB::table('client_sites')->insert([
                    ['client_id' => $cid, 'label' => 'Salt Lake corporate office', 'address' => 'Plot 14, Sector V, Salt Lake', 'city' => 'Kolkata', 'state' => 'WB', 'pincode' => '700091',
                        'contact_name' => 'Ramesh Jha (Admin)', 'contact_phone' => '9830012345', 'created_at' => now(), 'updated_at' => now()],
                    ['client_id' => $cid, 'label' => 'Durgapur warehouse', 'address' => 'City Centre Industrial Area', 'city' => 'Durgapur', 'state' => 'WB', 'pincode' => '713216',
                        'contact_name' => null, 'contact_phone' => null, 'created_at' => now(), 'updated_at' => now()],
                ]);
                foreach ([['Priya Agarwal', 'Managing Director', 'Director', true, true, 'high'], ['Vinod Agarwal', 'Chairman', 'Chairman', true, false, 'high'],
                    ['Sumit Dey', 'Purchase Head', 'Purchase Head', true, false, 'medium'], ['Ar. Nandini Roy', 'Consulting architect', 'Architect', false, false, 'high'],
                    ['Ramesh Jha', 'Admin manager', 'Admin / Facilities', false, false, 'low']] as [$n, $d, $role, $dm, $primary, $inf]) {
                    DB::table('contacts')->insert(['contactable_type' => \App\Models\Client::class, 'contactable_id' => $cid, 'name' => $n, 'designation' => $d,
                        'decision_role' => $role, 'is_decision_maker' => $dm, 'is_primary' => $primary, 'influence' => $inf,
                        'phone' => '98' . random_int(30000000, 39999999), 'email' => strtolower(str_replace([' ', '.'], ['.', ''], $n)) . '@agarwalgroup.example',
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        /* ---------------- Lead-screen fields ---------------- */
        $src = fn ($n) => DB::table('lead_sources')->where('name', $n)->value('id');
        $leadFields = [
            'Ritwik Mitra' => ['project_name' => 'Mitra residence - 3BHK turnkey', 'sector' => 'Residential', 'estimated_value' => 1180000, 'probability' => 60,
                'competition' => 'One independent designer', 'next_action' => 'Discuss revised wardrobe price', 'referred_by' => 'Ar. Nandini Roy', 'lead_source_id' => $src('Architect'),
                'expected_completion_date' => now()->addMonths(4)->startOfMonth()],
            'Sunita Jha' => ['project_name' => 'Sunita Boutique fit-out', 'sector' => 'Retail', 'estimated_value' => 2340000, 'probability' => 70,
                'competition' => 'Shop-fit contractor from Burrabazar', 'next_action' => 'Share trial-room 3D view', 'lead_source_id' => $src('BNI'), 'referred_by' => 'BNI Kolkata chapter'],
            'Kunal Shah' => ['project_name' => 'WorkNest co-working, 4,200 sq ft', 'sector' => 'Corporate office', 'estimated_value' => 3600000, 'probability' => 40,
                'competition' => 'Two corporate fit-out firms', 'next_action' => 'Submit tender', 'lead_source_id' => $src('Tender')],
            'Farhan Qureshi' => ['project_name' => 'Qureshi Kitchen restaurant', 'sector' => 'F&B', 'estimated_value' => 1500000, 'probability' => 25, 'next_action' => 'Send 3D render pricing'],
            'Debjani Saha' => ['project_name' => 'Saha 2BHK makeover', 'sector' => 'Residential', 'estimated_value' => 500000, 'probability' => 30],
            'Gaurav Malhotra' => ['sector' => 'Corporate office', 'estimated_value' => 2800000, 'probability' => 100, 'lead_source_id' => $src('Existing Client')],
            'Meera Iyer' => ['sector' => 'Residential', 'estimated_value' => 450000, 'probability' => 100, 'lead_source_id' => $src('Instagram')],
            'Tanmoy Halder' => ['sector' => 'Residential', 'estimated_value' => 300000, 'probability' => 0],
            'Shreya Pal' => ['sector' => 'Residential', 'estimated_value' => 600000, 'probability' => 0, 'lead_source_id' => $src('Architect')],
        ];
        foreach ($leadFields as $name => $f) {
            DB::table('leads')->where('name', $name)->update(array_filter($f, fn ($v) => $v !== null));
        }
        $sunita = Lead::where('name', 'Sunita Jha')->first();
        if ($sunita) {
            foreach ([['Sunita Jha', 'Owner', 'Owner', true, 'high'], ['Rakesh Jha', 'Partner', 'Finance Head', true, 'high'], ['Ar. Pooja Sen', 'Retail designer', 'Architect', false, 'medium']] as [$n, $d, $role, $dm, $inf]) {
                $c = $sunita->contacts()->create(['name' => $n, 'designation' => $d, 'decision_role' => $role, 'is_decision_maker' => $dm, 'influence' => $inf, 'phone' => '98' . random_int(30000000, 39999999)]);
                if ($n === 'Rakesh Jha') {
                    DB::table('leads')->where('id', $sunita->id)->update(['decision_maker_id' => $c->id]);
                }
            }
        }

        /* ---------------- Tenders ---------------- */
        $kunal = Lead::where('name', 'Kunal Shah')->first();
        $t1 = \App\Models\Tender::create(['title' => 'WorkNest co-working interior fit-out', 'reference_no' => 'WN/INT/2026/04', 'lead_id' => $kunal?->id,
            'client_name' => 'WorkNest Co-working Pvt Ltd', 'location' => 'Sector V, Salt Lake', 'tender_value' => 3600000, 'submission_deadline' => now()->addDays(5)->setTime(15, 0),
            'pre_bid_date' => now()->subDays(6), 'emd_amount' => 72000, 'emd_mode' => 'Online', 'emd_status' => 'paid', 'security_deposit_pct' => 5, 'validity_days' => 90,
            'payment_terms' => '20% advance against BG, monthly RA bills, 5% retention for 12 months', 'expected_margin_pct' => 18, 'competition' => 'Two corporate fit-out firms',
            'risk_level' => 'medium', 'risk_notes' => "LD at 0.5% per week, capped at 5%.\n10-week schedule including a festive month.", 'probability' => 40,
            'decision' => 'go', 'decision_reason' => 'Good fit with our office portfolio, client is funded, margin achievable with factory-made workstations.',
            'decided_by' => $director, 'decided_at' => now()->subDays(4), 'status' => 'open', 'owner_user_id' => $sales, 'created_by' => $sales]);
        \App\Models\Tender::create(['title' => 'Hotel Aurora - 40 guest rooms refurbishment', 'reference_no' => 'HA/PROC/112', 'client_name' => 'Aurora Hospitality Ltd', 'location' => 'Digha',
            'tender_value' => 9500000, 'submission_deadline' => now()->addDays(12)->setTime(12, 0), 'emd_amount' => 190000, 'emd_mode' => 'Bank guarantee', 'emd_status' => 'pending',
            'validity_days' => 120, 'payment_terms' => '10% advance, 80% RA bills, 10% retention', 'expected_margin_pct' => 15, 'risk_level' => 'high',
            'risk_notes' => 'Site 180 km away - needs camp labour. Client has delayed payments to past contractors.', 'probability' => 25, 'decision' => 'pending', 'status' => 'open',
            'owner_user_id' => $sales, 'created_by' => $sales]);
        \App\Models\Tender::create(['title' => 'Municipal library reading hall', 'reference_no' => 'KMC/LIB/77', 'client_name' => 'Kolkata Municipal Corporation', 'location' => 'Behala',
            'tender_value' => 1400000, 'submission_deadline' => now()->subDays(3), 'emd_amount' => 28000, 'emd_mode' => 'DD', 'emd_status' => 'not_required', 'expected_margin_pct' => 8,
            'risk_level' => 'high', 'probability' => 10, 'decision' => 'no_go', 'decision_reason' => 'L1 tender with 8% margin and a 180-day payment cycle - not worth the working capital.',
            'decided_by' => $director, 'decided_at' => now()->subDays(10), 'status' => 'dropped', 'owner_user_id' => $sales, 'created_by' => $sales]);

        /* ---------------- Estimates ---------------- */
        $line = function (EstimateVersion $v, array $rows) use ($rateIds) {
            foreach ($rows as $i => $r) {
                [$wbs, $wbsName, $name, $qty, $uom, $mat, $lab, $sub, $trn, $rateName] = $r + [9 => null];
                $rate = $rateName ? RateItem::find($rateIds[$rateName] ?? 0) : null;
                $v->items()->create(['sort' => $i + 1, 'wbs_code' => $wbs, 'wbs_name' => $wbsName, 'cost_code_id' => $rate?->cost_code_id ?? DB::table('wbs_template_items')->where('code', $wbs)->value('cost_code_id'),
                    'rate_item_id' => $rate?->id, 'name' => $name, 'specification' => $rate?->specification, 'quantity' => $qty, 'uom' => $uom,
                    'material_rate' => $mat, 'wastage_pct' => $rate && $rate->type === 'material' ? $rate->wastage_pct : 0, 'labour_rate' => $lab,
                    'subcontract_rate' => $sub, 'transport_rate' => $trn, 'markup_pct' => $v->margin_pct]);
            }
        };
        $mkEstimate = function (array $attrs, array $pcts) {
            $e = Estimate::create($attrs + ['status' => 'draft']);
            $v = $e->versions()->create($pcts + ['version_no' => 1, 'reason' => 'First estimate', 'status' => 'draft', 'created_by' => $attrs['owner_user_id']]);
            $e->update(['current_version_id' => $v->id]);

            return [$e, $v];
        };
        $pcts = ['site_overhead_pct' => 5, 'corporate_overhead_pct' => 4, 'contingency_pct' => 3, 'margin_pct' => 20];
        $approve = function (EstimateVersion $v, int $by, string $comment, $when) use ($sales) {
            $rule = DB::table('approval_rules')->where('document_type', 'estimate')->value('id');
            $step = DB::table('approval_rule_steps')->where('approval_rule_id', $rule)->first();
            $req = \App\Models\ApprovalRequest::create(['document_type' => 'estimate', 'document_id' => $v->id, 'title' => 'Estimate ' . $v->estimate->estimate_no . ' V' . $v->version_no . ' · ' . $v->estimate->title,
                'amount' => $v->selling_value, 'company_id' => $v->estimate->company_id, 'approval_rule_id' => $rule,
                'steps' => [['sequence' => 1, 'role_id' => $step?->access_role_id, 'user_id' => null, 'label' => $step?->label ?? 'Director pricing sign-off']],
                'current_step' => 1, 'status' => $by ? 'approved' : 'pending', 'requested_by' => $sales, 'decided_at' => $by ? $when : null]);
            $req->forceFill(['created_at' => $when->copy()->subHours(5)])->save();
            \App\Models\ApprovalAction::create(['approval_request_id' => $req->id, 'step' => 0, 'user_id' => $sales, 'action' => 'submitted']);
            if ($by) {
                \App\Models\ApprovalAction::create(['approval_request_id' => $req->id, 'step' => 1, 'user_id' => $by, 'action' => 'approved', 'comment' => $comment]);
            }
        };

        // 1. Ritwik Mitra 3BHK: V1 superseded, V2 approved (final) and quoted
        $ritwik = Lead::where('name', 'Ritwik Mitra')->first();
        [$e1, $v1] = $mkEstimate(['title' => '3BHK turnkey interior - Mitra residence', 'lead_id' => $ritwik?->id, 'site_location' => 'Hindustan Park, Kolkata',
            'area_sqft' => 1450, 'owner_user_id' => $sales, 'created_by' => $sales], $pcts);
        $rows = [
            ['WBS-05', 'Flooring', 'Vitrified tiles - living & dining', 520, 'sq.ft', 68, 22, 0, 4, 'Vitrified tile 600x600'],
            ['WBS-06', 'False Ceiling', 'Gypsum false ceiling with cove - living', 380, 'sq.ft', 0, 0, 95, 0, 'Gypsum ceiling (supply & fix)'],
            ['WBS-03', 'Electrical', 'New light & switch points', 28, 'point', 650, 250, 0, 0, 'Modular switch & socket point'],
            ['WBS-03', 'Electrical', 'LED panels - living & bedrooms', 18, 'nos', 780, 150, 0, 0, 'LED panel 15W'],
            ['WBS-07', 'Painting', 'Royale emulsion - all rooms', 3600, 'sq.ft', 9, 7, 0, 0, null],
            ['WBS-09', 'Furniture', 'Wardrobes - 3 bedrooms (laminate)', 210, 'sq.ft', 0, 0, 950, 30, 'Wardrobe fabrication (factory)'],
            ['WBS-09', 'Furniture', 'Modular kitchen - L shape with tall unit', 18, 'r.ft', 0, 0, 4200, 120, 'Modular kitchen carcass'],
            ['WBS-09', 'Furniture', 'TV unit with back panel', 1, 'nos', 22000, 8000, 0, 1500, null],
            ['WBS-10', 'Furnishing', 'Curtains & blinds', 1, 'lot', 48000, 4000, 0, 1000, null],
            ['WBS-12', 'Handover', 'Deep cleaning & debris removal', 1, 'lot', 0, 6000, 0, 5000, 'Debris removal'],
        ];
        $line($v1, $rows);
        $calc->renumber($v1);
        $calc->recalc($v1);
        $v1->update(['status' => 'superseded', 'locked_at' => now()->subDays(8)]);
        $v1->forceFill(['created_at' => now()->subDays(12)])->save();

        $v2 = $e1->versions()->create($pcts + ['version_no' => 2, 'reason' => 'Client asked for 10% off wardrobes - switched wardrobe shutters to 0.8mm laminate and dropped blinds in bedroom 3.',
            'status' => 'draft', 'created_by' => $sales]);
        $rows[5] = ['WBS-09', 'Furniture', 'Wardrobes - 3 bedrooms (0.8mm laminate)', 210, 'sq.ft', 0, 0, 860, 30, 'Wardrobe fabrication (factory)'];
        $rows[8] = ['WBS-10', 'Furnishing', 'Curtains & blinds (excl. bedroom 3 blinds)', 1, 'lot', 41000, 3500, 0, 1000, null];
        $line($v2, $rows);
        $calc->renumber($v2);
        $calc->recalc($v2);
        $v2->forceFill(['created_at' => now()->subDays(8)])->save();
        $approve($v2->fresh('estimate'), $director, 'Margin is fine at this level. Approved.', now()->subDays(7));
        $v2->update(['status' => 'approved', 'is_final' => true, 'locked_at' => now()->subDays(7)]);
        $e1->update(['current_version_id' => $v2->id, 'approved_version_id' => $v2->id, 'status' => 'quoted']);

        $q = new Quotation(['estimate_id' => $e1->id, 'estimate_version_id' => $v2->id, 'lead_id' => $ritwik?->id, 'company_id' => $e1->company_id,
            'to_name' => 'Ritwik Mitra', 'to_address' => 'Hindustan Park, Kolkata 700029', 'to_state' => 'WB', 'subject' => 'Quotation for 3BHK turnkey interior - Mitra residence',
            'quotation_date' => now()->subDays(6), 'valid_until' => now()->addDays(24), 'gst_rate' => 18, 'show_rates' => true, 'discount_amount' => 10000,
            'status' => 'sent', 'sent_at' => now()->subDays(6), 'created_by' => $sales]
            + (new \ReflectionMethod(\App\Http\Controllers\Admin\QuotationController::class, 'defaults'))->invoke(new \App\Http\Controllers\Admin\QuotationController(), $e1));
        $q->setRelation('version', $v2);
        $q->recalculate();
        $q->save();

        // 2. Sunita Boutique: V1 waiting for Director approval
        [$e2, $s1] = $mkEstimate(['title' => 'Boutique fit-out - Park Street', 'lead_id' => $sunita?->id, 'site_location' => 'Park Street, Kolkata', 'area_sqft' => 900,
            'owner_user_id' => $sales, 'created_by' => $sales], ['site_overhead_pct' => 6, 'corporate_overhead_pct' => 4, 'contingency_pct' => 2, 'margin_pct' => 22]);
        $line($s1, [
            ['WBS-02', 'Civil', 'Trial room partitions (block work + plaster)', 160, 'sq.ft', 85, 60, 0, 5, null],
            ['WBS-05', 'Flooring', 'Vitrified tiles - shop floor', 820, 'sq.ft', 68, 22, 0, 4, 'Vitrified tile 600x600'],
            ['WBS-06', 'False Ceiling', 'Gypsum ceiling with LED profile coves', 900, 'sq.ft', 0, 0, 95, 0, 'Gypsum ceiling (supply & fix)'],
            ['WBS-03', 'Electrical', 'Track lights & LED profile', 1, 'lot', 165000, 35000, 0, 2000, null],
            ['WBS-09', 'Furniture', 'Display racks - wall mounted', 64, 'r.ft', 0, 0, 3400, 80, null],
            ['WBS-09', 'Furniture', 'Cash counter with storage', 1, 'nos', 0, 0, 68000, 2500, null],
            ['WBS-09', 'Furniture', 'Trial rooms - 3 nos with mirrors', 3, 'nos', 0, 0, 52000, 1500, null],
            ['WBS-07', 'Painting', 'Royale emulsion walls', 2400, 'sq.ft', 9, 7, 0, 0, null],
        ]);
        $calc->renumber($s1);
        $calc->recalc($s1);
        $approve($s1->fresh('estimate'), 0, '', now()->subHours(20));
        $s1->update(['status' => 'in_approval', 'locked_at' => now()->subHours(20)]);
        $e2->update(['status' => 'in_approval']);

        // 3. WorkNest tender: draft estimate in progress
        [$e3, $w1] = $mkEstimate(['title' => 'WorkNest co-working interior fit-out', 'lead_id' => $kunal?->id, 'tender_id' => $t1->id, 'site_location' => 'Sector V, Salt Lake',
            'area_sqft' => 4200, 'owner_user_id' => $sales, 'created_by' => $sales], ['site_overhead_pct' => 6, 'corporate_overhead_pct' => 4, 'contingency_pct' => 3, 'margin_pct' => 18]);
        $line($w1, [
            ['WBS-05', 'Flooring', 'Carpet tiles - work area', 3100, 'sq.ft', 85, 12, 0, 3, null],
            ['WBS-06', 'False Ceiling', 'Grid ceiling 2x2 with lights', 3600, 'sq.ft', 0, 0, 88, 0, null],
            ['WBS-09', 'Furniture', 'Linear workstations', 60, 'nos', 0, 0, 14500, 250, null],
            ['WBS-09', 'Furniture', 'Meeting room tables', 2, 'nos', 0, 0, 42000, 1500, null],
            ['WBS-11', 'MEP', 'Data & power points', 70, 'point', 900, 300, 0, 0, null],
        ]);
        $calc->renumber($w1);
        $calc->recalc($w1);

        $this->command?->info('Pre-sales demo data added: ' . count($rates) . ' rates, 3 tenders, 3 estimates, 1 quotation.');
    }
}
