<?php

namespace Database\Seeders;

use App\Models\BillingMilestone;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Estimate;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Variation;
use App\Services\ContractService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Demo contracts:
 *  1. Mitra residence - quotation accepted, client created, contract signed and the project generated automatically
 *     (WBS + budget from the estimate, billing schedule, procurement plan, team).
 *  2. Agarwal office fit-out - contract on the existing project with variations, linked invoices and alerts.
 *  3. Mukherjee 3BHK - contract on the existing project, behind schedule (amber).
 * Run: php artisan db:seed --class=DemoContractsSeeder (skips if contracts exist)
 */
class DemoContractsSeeder extends Seeder
{
    public function run(): void
    {
        if (Contract::exists()) {
            $this->command?->info('Contracts already present.');

            return;
        }
        $user = fn ($e) => User::where('email', $e)->value('id');
        $pm = $user('pm@test.com');
        $director = $user('director@test.com');
        $sales = $user('sales@test.com');

        /* ---------- 1. Full automation: quotation -> client -> contract -> project ---------- */
        $estimate = Estimate::where('title', 'like', '%Mitra residence%')->first();
        $quote = $estimate ? Quotation::where('estimate_id', $estimate->id)->first() : null;
        if ($quote) {
            $lead = Lead::where('name', 'Ritwik Mitra')->first();
            $u = User::firstOrCreate(['email' => 'ritwik.mitra@example.com'], ['name' => 'Ritwik Mitra', 'password' => Hash::make('password'),
                'role' => 'client', 'status' => 'active', 'must_change_password' => false]);
            $client = Client::firstOrCreate(['user_id' => $u->id], ['company_name' => null, 'phone' => '9830045678', 'address' => 'Hindustan Park, Kolkata',
                'pincode' => '700029', 'client_state' => 'WB', 'status' => 'active', 'customer_type' => 'Individual', 'industry' => 'Residential',
                'gst_treatment' => 'unregistered', 'payment_terms_days' => 7, 'rating' => 'B', 'payment_behaviour' => 'prompt', 'relationship_owner_id' => $sales]);
            if (!$client->client_id) {
                $client->update(['client_id' => 'CLINT' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT)]);
            }
            $estimate->update(['client_id' => $client->id]);
            $quote->update(['client_id' => $client->id, 'status' => 'accepted', 'responded_at' => now()->subDays(3), 'response_note' => 'Signed work order received']);
            $lead?->update(['client_id' => $client->id]);

            $contract = Contract::create([
                'title' => $estimate->title, 'contract_type' => 'work_order', 'client_reference' => 'WO/MITRA/2611', 'client_id' => $client->id,
                'lead_id' => $lead?->id, 'quotation_id' => $quote->id, 'estimate_id' => $estimate->id, 'estimate_version_id' => $quote->estimate_version_id,
                'company_id' => $estimate->company_id, 'contract_date' => now()->subDays(2), 'start_date' => now()->addDays(5), 'completion_date' => now()->addDays(95),
                'contract_value' => $quote->subtotal, 'gst_rate' => 18, 'advance_pct' => 40, 'retention_pct' => 5, 'retention_release_days' => 180,
                'ld_pct_per_week' => 0.5, 'ld_cap_pct' => 5, 'warranty_months' => 12, 'payment_terms_days' => 7,
                'payment_terms' => collect($quote->payment_schedule)->map(fn ($r) => $r['percent'] . '% ' . $r['milestone'])->implode("\n"),
                'variation_rules' => $quote->variation_terms, 'allow_variation_before_approval' => false, 'status' => 'draft', 'created_by' => $sales,
            ]);
            $project = app(ContractService::class)->createProject($contract, ['project_type_id' => DB::table('project_types')->where('name', 'Residential')->value('id'),
                'project_manager_id' => $pm, 'project_director_id' => $director,
                'staff_ids' => DB::table('staff')->orderBy('id')->limit(2)->pluck('id')->all()]);
            $project->update(['risk_level' => 'low']);
            $lead?->update(['converted_by' => $sales]);
        }

        /* ---------- 2. Agarwal office fit-out (existing project) ---------- */
        $p2 = Project::where('name', 'Agarwal Enterprises Office Fit-out')->first();
        if ($p2) {
            $c2 = Contract::create([
                'title' => $p2->name, 'contract_type' => 'agreement', 'client_reference' => 'AE/ADMIN/PO-4471', 'client_id' => $p2->client_id, 'project_id' => $p2->id,
                'company_id' => $p2->company_id, 'contract_date' => $p2->start_date->copy()->subDays(10), 'start_date' => $p2->start_date, 'completion_date' => $p2->estimated_end_date,
                'contract_value' => 2800000, 'gst_rate' => 18, 'advance_pct' => 30, 'retention_pct' => 5, 'retention_release_days' => 365,
                'ld_pct_per_week' => 0.5, 'ld_cap_pct' => 5, 'security_deposit_pct' => 5, 'performance_guarantee_amount' => 140000,
                'pg_expiry_date' => now()->addDays(40), 'insurance_policy' => 'CAR/ICICI/2026/77812', 'insurance_expiry_date' => now()->addDays(18),
                'warranty_months' => 12, 'payment_terms_days' => 30, 'payment_terms' => "30% advance\n60% monthly running bills\n10% on handover",
                'variation_rules' => 'Additional work priced at BOQ rates or mutually agreed rates; written approval from the Admin Head required before execution, except urgent safety items.',
                'allow_variation_before_approval' => true, 'status' => 'active', 'created_by' => $sales,
            ]);
            $p2->update(['contract_id' => $c2->id, 'contract_value' => 2800000, 'retention_pct' => 5, 'advance_pct' => 30, 'project_manager_id' => $pm,
                'project_director_id' => $director, 'sector' => 'Corporate office', 'expected_margin_pct' => 18, 'risk_level' => 'medium']);
            $sInv = DB::table('service_invoices')->where('client_id', $p2->client_id)->where('is_final', 1)->value('id');
            $pInv = DB::table('invoices')->where('client_id', $p2->client_id)->where('is_final', 1)->value('id');
            DB::table('service_invoices')->where('id', $sInv)->update(['project_id' => $p2->id]);
            DB::table('invoices')->where('id', $pInv)->update(['project_id' => $p2->id]);
            foreach ([['Advance', 30, $c2->contract_date, 'paid', 'service', $sInv], ['Running bill 1 - civil & ceiling', 20, now()->subDays(20), 'invoiced', 'product', $pInv],
                ['Running bill 2 - furniture delivery', 25, now()->subDays(4), 'due', null, null], ['Running bill 3 - installation', 15, now()->addDays(25), 'planned', null, null],
                ['Handover', 10, $p2->estimated_end_date, 'planned', null, null]] as $i => [$name, $pct, $due, $status, $type, $inv]) {
                BillingMilestone::create(['contract_id' => $c2->id, 'project_id' => $p2->id, 'sequence' => $i + 1, 'milestone' => $name, 'percent' => $pct,
                    'amount' => 2800000 * $pct / 100, 'due_date' => $due, 'status' => $status, 'invoice_type' => $type, 'invoice_id' => $inv]);
            }
            $v1 = Variation::create(['contract_id' => $c2->id, 'project_id' => $p2->id, 'company_id' => $c2->company_id, 'title' => 'Additional glass cabin for the CFO',
                'description' => "Frameless 12mm toughened glass cabin, 10x12 ft, with blinds and 2 data points.\nRequested at the site review meeting.",
                'reason' => 'client_request', 'requested_by_name' => 'Sumit Dey (Purchase Head)', 'requested_on' => now()->subDays(26), 'amount' => 160000,
                'cost_estimate' => 124000, 'time_impact_days' => 7, 'status' => 'approved', 'client_approved' => true, 'client_approval_ref' => 'Email 21-Oct from Sumit Dey',
                'approved_at' => now()->subDays(22), 'created_by' => $pm]);
            $v2 = Variation::create(['contract_id' => $c2->id, 'project_id' => $p2->id, 'company_id' => $c2->company_id, 'title' => 'Acoustic panels in the conference room',
                'description' => 'Fabric-wrapped acoustic panels, 380 sq ft, NRC 0.8.', 'reason' => 'specification_change', 'requested_by_name' => 'Ar. Nandini Roy',
                'requested_on' => now()->subDays(3), 'amount' => 85000, 'cost_estimate' => 66000, 'time_impact_days' => 3, 'status' => 'pending',
                'client_approved' => true, 'client_approval_ref' => 'Architect instruction AI-07', 'execution_allowed' => false, 'created_by' => $pm]);
            $v3 = Variation::create(['contract_id' => $c2->id, 'project_id' => $p2->id, 'company_id' => $c2->company_id, 'title' => 'Pantry counter dropped',
                'reason' => 'omission', 'requested_by_name' => 'Priya Agarwal', 'requested_on' => now()->subDays(15), 'amount' => -42000, 'time_impact_days' => 0,
                'status' => 'approved', 'client_approved' => true, 'approved_at' => now()->subDays(12), 'created_by' => $pm]);
            $this->approval($v1, [$pm, $director], 'approved', now()->subDays(22), $sales);
            $this->approval($v3, [$pm], 'approved', now()->subDays(12), $sales);
            $this->approval($v2, [], 'pending', now()->subDays(2), $sales);
            $p2->update(['revised_end_date' => $c2->revisedCompletion()]);
        }

        /* ---------- 3. Mukherjee 3BHK (existing project, amber) ---------- */
        $p1 = Project::where('name', 'Mukherjee 3BHK Interior')->first();
        if ($p1) {
            $c1 = Contract::create([
                'title' => $p1->name, 'contract_type' => 'work_order', 'client_id' => $p1->client_id, 'project_id' => $p1->id, 'company_id' => $p1->company_id,
                'contract_date' => $p1->start_date->copy()->subDays(5), 'start_date' => $p1->start_date, 'completion_date' => $p1->estimated_end_date,
                'contract_value' => 1450000, 'gst_rate' => 18, 'advance_pct' => 40, 'retention_pct' => 0, 'warranty_months' => 12, 'payment_terms_days' => 7,
                'payment_terms' => "40% advance\n30% on material delivery\n25% on installation\n5% on handover", 'status' => 'active', 'created_by' => $sales,
            ]);
            $p1->update(['contract_id' => $c1->id, 'contract_value' => 1450000, 'advance_pct' => 40, 'project_manager_id' => $pm, 'project_director_id' => $director,
                'sector' => 'Residential', 'expected_margin_pct' => 20, 'rag_status' => 'amber',
                'rag_reason' => 'Wardrobe laminate delayed by the supplier - 10 days behind on carpentry. Alternate supplier engaged.', 'rag_updated_at' => now()->subDays(1), 'rag_updated_by' => $pm]);
            foreach (DB::table('service_invoices')->where('client_id', $p1->client_id)->where('is_final', 1)->pluck('id') as $id) {
                DB::table('service_invoices')->where('id', $id)->update(['project_id' => $p1->id]);
            }
            foreach ([['Advance', 40, $c1->contract_date, 'paid'], ['On material delivery', 30, now()->subDays(9), 'due'], ['On installation', 25, null, 'planned'],
                ['On handover', 5, $p1->estimated_end_date, 'planned']] as $i => [$name, $pct, $due, $status]) {
                BillingMilestone::create(['contract_id' => $c1->id, 'project_id' => $p1->id, 'sequence' => $i + 1, 'milestone' => $name, 'percent' => $pct,
                    'amount' => 1450000 * $pct / 100, 'due_date' => $due, 'status' => $status]);
            }
        }

        $this->command?->info('Demo contracts added: ' . Contract::count() . ' contracts, ' . Variation::count() . ' variations.');
    }

    private function approval(Variation $v, array $approvers, string $status, $when, int $requester): void
    {
        $rule = DB::table('approval_rules')->where('document_type', 'variation')->value('id');
        $steps = DB::table('approval_rule_steps')->where('approval_rule_id', $rule)->orderBy('sequence')->get()
            ->filter(fn ($s) => abs((float) $v->amount) >= (float) $s->min_amount)->values();
        $resolved = $steps->map(fn ($s, $i) => ['sequence' => $i + 1, 'role_id' => $s->access_role_id, 'user_id' => null, 'label' => $s->label])->all();
        $req = \App\Models\ApprovalRequest::create(['document_type' => 'variation', 'document_id' => $v->id, 'title' => 'Variation ' . $v->variation_no . ' · ' . $v->title . ' (' . $v->contract->contract_no . ')',
            'amount' => abs((float) $v->amount), 'company_id' => $v->company_id, 'approval_rule_id' => $rule, 'steps' => $resolved,
            'current_step' => $status === 'pending' ? 1 : count($resolved), 'status' => $status, 'requested_by' => $requester, 'decided_at' => $status === 'pending' ? null : $when]);
        $req->forceFill(['created_at' => $when->copy()->subDays(2)])->save();
        \App\Models\ApprovalAction::create(['approval_request_id' => $req->id, 'step' => 0, 'user_id' => $requester, 'action' => 'submitted']);
        foreach ($approvers as $i => $uid) {
            \App\Models\ApprovalAction::create(['approval_request_id' => $req->id, 'step' => $i + 1, 'user_id' => $uid, 'action' => 'approved',
                'comment' => $i === 0 ? 'Rates checked against BOQ.' : 'OK.']);
        }
    }
}
