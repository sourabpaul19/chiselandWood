<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Project dashboard numbers (blueprint §23): commercial, execution, billing and procurement.
 *
 *  committed = open purchase orders (approved / partially received) not yet received
 *  actual    = expenses (not rejected) + value received against POs
 *  forecast  = actual + committed + budget still unspent on lines that have not overrun
 */
class ProjectMetrics
{
    public static function for(Project $p): array
    {
        $contract = $p->contract;
        $approvedVar = (float) DB::table('variations')->where('project_id', $p->id)->where('status', 'approved')->whereNull('deleted_at')->sum('amount');
        $pendingVar = (float) DB::table('variations')->where('project_id', $p->id)->where('status', 'pending')->whereNull('deleted_at')->sum('amount');
        $contractValue = (float) ($contract?->contract_value ?? $p->contract_value ?? $p->estimated_budget);
        $revised = $contractValue + $approvedVar;

        $wbsBudget = (float) DB::table('project_wbs')->where('project_id', $p->id)->sum('budget_amount');
        $budget = $wbsBudget > 0 ? $wbsBudget : (float) $p->estimated_budget;

        // Procurement
        $pos = DB::table('purchase_orders')->where('project_id', $p->id)->where('status', '!=', 'cancelled');
        $poValue = (float) (clone $pos)->sum('total_amount');
        $received = (float) DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->where('o.project_id', $p->id)->where('o.status', '!=', 'cancelled')
            ->selectRaw('COALESCE(SUM(i.received_quantity * i.unit_price), 0) v')->value('v');
        $openPo = (float) (clone $pos)->whereIn('status', ['approved', 'partially_received'])->sum('total_amount');
        $committed = max(0, $openPo - min($openPo, $received));

        $expenses = (float) DB::table('expenses')->where('project_id', $p->id)->where('approval_status', '!=', 'rejected')->sum('amount');
        $actual = $expenses + $received + (float) ($expenses + $received > 0 ? 0 : $p->actual_cost); // legacy actual cost until transactions are tagged

        // Forecast: per WBS line, the larger of budget and (actual + committed); untagged spend added on top
        $forecast = 0;
        $lines = DB::table('project_wbs')->where('project_id', $p->id)->get(['id', 'budget_amount']);
        if ($lines->isNotEmpty()) {
            $byLine = DB::table('expenses')->where('project_id', $p->id)->where('approval_status', '!=', 'rejected')->selectRaw('wbs_id, SUM(amount) a')->groupBy('wbs_id')->pluck('a', 'wbs_id');
            $poLine = (clone $pos)->selectRaw('wbs_id, SUM(total_amount) a')->groupBy('wbs_id')->pluck('a', 'wbs_id');
            foreach ($lines as $l) {
                $forecast += max((float) $l->budget_amount, (float) ($byLine[$l->id] ?? 0) + (float) ($poLine[$l->id] ?? 0));
            }
            $forecast += (float) ($byLine[''] ?? 0) + (float) ($poLine[''] ?? 0);
        } else {
            $forecast = max($budget, $actual + $committed);
        }

        // Billing
        $sInv = DB::table('service_invoices')->where('project_id', $p->id)->where('is_final', 1)->where('status', '!=', 'cancelled');
        $pInv = DB::table('invoices')->where('project_id', $p->id)->where('is_final', 1)->where('status', '!=', 'cancelled');
        $billed = (float) (clone $sInv)->sum('grand_total') + (float) (clone $pInv)->sum('grand_total');
        $collected = (float) DB::table('payments')->where(function ($q) use ($sInv, $pInv) {
            $q->whereIn('service_invoice_id', (clone $sInv)->select('id'))->orWhereIn('invoice_id', (clone $pInv)->select('id'));
        })->sum('amount');
        $scheduled = (float) DB::table('billing_milestones')->where('project_id', $p->id)->sum('amount');
        $dueNotBilled = (float) DB::table('billing_milestones')->where('project_id', $p->id)->whereIn('status', ['planned', 'due'])
            ->whereNotNull('due_date')->where('due_date', '<=', today())->sum('amount');

        $planned = $p->plannedProgress();
        $profit = $revised - $forecast;

        return [
            'contract_value' => $contractValue,
            'approved_variations' => $approvedVar,
            'pending_variations' => $pendingVar,
            'revised_value' => $revised,
            'budget' => $budget,
            'committed' => $committed,
            'actual' => $actual,
            'forecast' => $forecast,
            'expected_profit' => $profit,
            'margin' => $revised > 0 ? round($profit / $revised * 100, 1) : null,
            'planned_pct' => $planned,
            'actual_pct' => (int) $p->progress,
            'schedule_variance' => $planned === null ? null : (int) $p->progress - $planned,
            'billed' => $billed,
            'collected' => $collected,
            'outstanding' => max(0, $billed - $collected),
            'billing_scheduled' => $scheduled,
            'due_not_billed' => $dueNotBilled,
            'po_value' => $poValue,
            'received' => $received,
            'po_pending' => max(0, $poValue - $received),
            'plan_value' => (float) DB::table('procurement_plan_items')->where('project_id', $p->id)->where('status', '!=', 'cancelled')->sum('budget_amount'),
        ];
    }
}
