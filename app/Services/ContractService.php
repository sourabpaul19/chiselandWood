<?php

namespace App\Services;

use App\Models\BillingMilestone;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadStatus;
use App\Models\ProcurementPlanItem;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ProjectWbs;
use App\Models\WbsTemplate;
use Illuminate\Support\Facades\DB;

/**
 * CRM -> Contract -> Project (blueprint §20).
 *
 * Activating a contract creates the project with:
 *   project ID, WBS + budget per line (from the approved estimate), cost codes, billing schedule
 *   (from the quotation's payment schedule), procurement plan (material & subcontract lines), project team,
 *   and marks the lead won / converted.
 */
class ContractService
{
    public function __construct(private EstimateCalculator $calc) {}

    /** @param array $opts project_type_id, project_manager_id, project_director_id, staff_ids[] */
    public function createProject(Contract $contract, array $opts = []): Project
    {
        abort_if($contract->project_id, 422, 'This contract already has a project.');

        return DB::transaction(function () use ($contract, $opts) {
            $version = $contract->estimateVersion()->with('items')->first();
            $lead = $contract->lead;
            $planning = ProjectStatus::where('name', 'Planning')->value('id') ?? ProjectStatus::orderBy('id')->value('id');

            $project = Project::create([
                'company_id' => $contract->company_id,
                'name' => $contract->title,
                'client_id' => $contract->client_id,
                'contract_id' => $contract->id,
                'estimate_id' => $contract->estimate_id,
                // project type is required: chosen one, else matched from the lead's enquiry type, else the first type
                'project_type_id' => ($opts['project_type_id'] ?? null)
                    ?: ($lead?->lead_type ? \App\Models\ProjectType::where('name', $lead->lead_type)->value('id') : null)
                    ?: \App\Models\ProjectType::orderBy('id')->value('id'),
                'project_status_id' => $planning,
                'sector' => $lead?->sector,
                'start_date' => $contract->start_date ?? $contract->contract_date,
                'estimated_end_date' => $contract->completion_date,
                'estimated_budget' => $version ? (float) $version->total_cost : 0,
                'contract_value' => $contract->contract_value,
                'retention_pct' => $contract->retention_pct,
                'advance_pct' => $contract->advance_pct,
                'payment_terms' => \Illuminate\Support\Str::limit((string) $contract->payment_terms, 495, ''),
                'expected_margin_pct' => $version && (float) $contract->contract_value > 0
                    ? round(((float) $contract->contract_value - (float) $version->total_cost) / (float) $contract->contract_value * 100, 2) : null,
                'location' => $contract->estimate?->site_location ?? $lead?->city,
                'project_manager_id' => $opts['project_manager_id'] ?? null,
                'project_director_id' => $opts['project_director_id'] ?? null,
                'progress' => 0,
                'status' => 'active',
            ]);
            if (!empty($opts['staff_ids'])) {
                $project->staffs()->sync($opts['staff_ids']);
            }

            $this->buildWbs($project, $version);
            $this->buildProcurementPlan($project, $version);
            $this->buildBillingSchedule($contract, $project);

            $contract->update(['project_id' => $project->id, 'status' => 'active']);
            $contract->estimate?->update(['status' => 'won', 'project_id' => $project->id]);
            if ($contract->quotation && $contract->quotation->status !== 'accepted') {
                $contract->quotation->update(['status' => 'accepted', 'responded_at' => now()]);
            }
            $this->markLeadWon($lead, $contract);

            return $project;
        });
    }

    /** WBS lines = the estimate's WBS sections, budget = loaded cost of their BOQ lines. */
    private function buildWbs(Project $project, $version): void
    {
        $groups = $version ? $version->items->groupBy(fn ($i) => $i->wbs_code ?: 'GEN') : collect();
        if ($groups->isEmpty()) {
            if ($tpl = WbsTemplate::forProject($project)) {
                ProjectWbs::applyTemplate($project, $tpl->load('items'));
            }

            return;
        }
        $sort = 0;
        foreach ($groups as $code => $items) {
            $first = $items->first();
            ProjectWbs::create([
                'project_id' => $project->id,
                'code' => $code === 'GEN' ? 'WBS-00' : $code,
                'name' => $code === 'GEN' ? 'General' : ($first->wbs_name ?: $code),
                'cost_code_id' => $items->pluck('cost_code_id')->filter()->countBy()->sortDesc()->keys()->first(),
                'budget_amount' => round((float) $items->sum('cost_amount'), 2),
                'sort' => ++$sort,
                'status' => 'active',
            ]);
        }
    }

    /** One plan line per BOQ line with material or subcontract content. */
    private function buildProcurementPlan(Project $project, $version): void
    {
        if (!$version) {
            return;
        }
        $wbs = ProjectWbs::where('project_id', $project->id)->pluck('id', 'code');
        $factor = $version->overheadFactor();
        foreach ($version->items as $it) {
            $qty = (float) $it->quantity;
            foreach (['material' => (float) $it->material_rate * (1 + (float) $it->wastage_pct / 100), 'subcontract' => (float) $it->subcontract_rate] as $type => $rate) {
                if ($rate <= 0 || $qty <= 0) {
                    continue;
                }
                ProcurementPlanItem::create([
                    'project_id' => $project->id,
                    'wbs_id' => $wbs[$it->wbs_code ?: 'WBS-00'] ?? null,
                    'rate_item_id' => $it->rate_item_id,
                    'cost_code_id' => $it->cost_code_id,
                    'type' => $type,
                    'name' => $it->name . ($type === 'subcontract' && (float) $it->material_rate > 0 ? ' (subcontract)' : ''),
                    'specification' => $it->specification,
                    'quantity' => $qty,
                    'uom' => $it->uom,
                    'budget_rate' => round($rate, 2),
                    'budget_amount' => round($rate * $qty, 2),
                    'required_by' => $project->start_date?->copy()->addDays($type === 'subcontract' ? 21 : 14),
                    'status' => 'planned',
                ]);
            }
        }
        unset($factor);
    }

    /** Billing schedule from the quotation's payment schedule (or advance + balance from the contract terms). */
    private function buildBillingSchedule(Contract $contract, Project $project): void
    {
        $rows = $contract->quotation?->payment_schedule ?: [];
        if (!$rows) {
            $adv = (float) $contract->advance_pct;
            $rows = $adv > 0
                ? [['milestone' => 'Advance', 'percent' => $adv], ['milestone' => 'Running bills / completion', 'percent' => 100 - $adv]]
                : [['milestone' => 'On completion', 'percent' => 100]];
        }
        $value = (float) $contract->contract_value;
        $allocated = 0;
        foreach (array_values($rows) as $i => $r) {
            $last = $i === count($rows) - 1;
            $amount = $last ? round($value - $allocated, 2) : round($value * (float) $r['percent'] / 100, 2);
            $allocated += $amount;
            BillingMilestone::create([
                'contract_id' => $contract->id,
                'project_id' => $project->id,
                'sequence' => $i + 1,
                'milestone' => $r['milestone'],
                'percent' => $r['percent'],
                'amount' => $amount,
                'due_date' => $i === 0 ? ($contract->contract_date ?? today()) : null,
                'status' => $i === 0 ? 'due' : 'planned',
            ]);
        }
    }

    private function markLeadWon(?Lead $lead, Contract $contract): void
    {
        if (!$lead) {
            return;
        }
        $won = LeadStatus::where('is_won', true)->first();
        $lead->update(array_filter([
            'lead_status_id' => $won?->id,
            'client_id' => $lead->client_id ?: $contract->client_id,
            'converted_type' => $lead->converted_type ?: 'client',
            'converted_id' => $lead->converted_id ?: $contract->client_id,
            'converted_at' => $lead->converted_at ?: now(),
            'converted_by' => $lead->converted_by ?: auth()->id(),
            'probability' => 100,
        ], fn ($v) => $v !== null));
        if (auth()->check()) {
            LeadActivity::log($lead->id, 'converted', 'Contract ' . $contract->contract_no . ' signed - project created.',
                'Won · ' . inr($contract->contract_value));
        }
    }
}
