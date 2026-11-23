<?php

namespace App\Services;

use App\Models\Account;
use App\Models\ClientRaBill;
use App\Models\Contract;
use App\Models\IncentiveAward;
use App\Models\IncentivePlan;
use App\Models\Project;
use App\Models\Staff;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Incentive engine (blueprint §55) - never simply order value.
 *  Sales: per contract signed in the period, base = value x rate, scaled by collection, gross margin and client quality;
 *         contracts below the margin floor earn nothing.
 *  Project manager: target amount x weighted score of margin, completion, quality, client satisfaction, collection and safety
 *         across the projects they manage; below the gate score nothing is paid; serious safety incidents zero the safety factor.
 * Each award keeps a breakdown of every factor so the person can see exactly why.
 */
class IncentiveEngine
{
    public function __construct(private FinanceControls $fc) {}

    /** Financial-year quarter containing $date: [label, from, to]. */
    public static function quarter(Carbon $date): array
    {
        [$fyStart] = FinancialStatements::fy($date);
        $q = intdiv((int) $fyStart->diffInMonths($date->copy()->startOfMonth()), 3) + 1;
        $from = $fyStart->copy()->addMonths(($q - 1) * 3);

        return ['FY' . substr((string) ($fyStart->year + 1), 2) . '-Q' . $q, $from, $from->copy()->addMonths(3)->subDay()];
    }

    /** Calculate (or recalculate) awards for a plan and period. Approved / paid awards are left alone. */
    public function calculate(IncentivePlan $plan, string $period, Carbon $from, Carbon $to): array
    {
        $rows = $plan->kind === 'sales' ? $this->sales($plan->config, $from, $to) : $this->projectManagers($plan->config, $from, $to);
        $out = [];
        foreach ($rows as $staffId => $r) {
            $award = IncentiveAward::firstOrNew(['incentive_plan_id' => $plan->id, 'staff_id' => $staffId, 'period' => $period]);
            if ($award->exists && !in_array($award->status, ['calculated', 'rejected'], true)) {
                $out[] = $award;
                continue;
            }
            $award->fill(['period_from' => $from, 'period_to' => $to, 'base_amount' => $r['base'], 'score' => $r['score'], 'amount' => $r['amount'],
                'breakdown' => $r['breakdown'], 'status' => 'calculated', 'approved_by' => null, 'approved_at' => null])->save();
            $out[] = $award;
        }

        return $out;
    }

    private function staffFor(?int $userId): ?Staff
    {
        return $userId ? Staff::where('user_id', $userId)->first() : null;
    }

    /* ============================================================ Sales */

    private function sales(array $cfg, Carbon $from, Carbon $to): array
    {
        $w = $cfg['weights'];
        $by = [];
        foreach (Contract::with(['client', 'project'])->whereBetween('contract_date', [$from->toDateString(), $to->toDateString()])->whereNotIn('status', ['draft', 'cancelled'])->get() as $c) {
            $s = $this->staffFor($c->created_by);
            if (!$s) {
                continue;
            }
            $value = (float) $c->contract_value;
            $margin = $c->project ? $this->fc->projectPl($c->project)['forecast_margin_pct'] : (float) ($c->project?->expected_margin_pct ?? 0);
            [$billed, $collected] = $c->project ? $this->billedCollected($c->project_id) : [0, 0];
            $collPct = $billed > 0 ? round($collected / $billed * 100, 1) : null;
            $rating = $cfg['quality_scores'][$c->client?->rating ?? ''] ?? 1.0;
            $beh = $cfg['behaviour_scores'][$c->client?->payment_behaviour ?? ''] ?? 1.0;
            $factors = [
                'collection' => ['label' => 'Collection', 'value' => $collPct === null ? 'nothing billed yet' : $collPct . '% of billing collected', 'target' => $cfg['targets']['collection_pct'] . '%',
                    'score' => $collPct === null ? (float) $cfg['no_billing_score'] : min($cfg['max_factor'], $collPct / $cfg['targets']['collection_pct'])],
                'margin' => ['label' => 'Gross margin', 'value' => $margin === null ? '—' : $margin . '% forecast', 'target' => $cfg['targets']['margin_pct'] . '%',
                    'score' => $margin === null ? 0 : max(0, min($cfg['max_factor'], $margin / $cfg['targets']['margin_pct']))],
                'client_quality' => ['label' => 'Client quality', 'value' => 'rating ' . ($c->client?->rating ?? '—') . ', pays ' . ($c->client?->payment_behaviour ?? '—'), 'target' => 'A / prompt',
                    'score' => round(($rating + $beh) / 2, 2)],
            ];
            $score = 0;
            foreach ($factors as $k => &$f) {
                $f['score'] = round($f['score'], 2);
                $f['weight'] = $w[$k];
                $f['points'] = round($f['score'] * $w[$k], 3);
                $score += $f['points'];
            }
            unset($f);
            $base = round($value * $cfg['base_rate_pct'] / 100, 0);
            $gated = $margin !== null && $margin < $cfg['margin_floor_pct'];
            $score = min($cfg['cap_multiplier'], $score);
            $by[$s->id]['contracts'][] = ['contract' => $c->contract_no, 'project' => $c->project?->name, 'value' => $value, 'base' => $base, 'factors' => $factors,
                'score' => round($score, 3), 'amount' => $gated ? 0 : round($base * $score, 0),
                'note' => $gated ? 'Margin ' . $margin . '% is below the ' . $cfg['margin_floor_pct'] . '% floor - no incentive on this order' : null];
        }
        $out = [];
        foreach ($by as $sid => $d) {
            $base = array_sum(array_column($d['contracts'], 'base'));
            $amt = array_sum(array_column($d['contracts'], 'amount'));
            $out[$sid] = ['base' => $base, 'score' => $base ? round($amt / $base, 3) : 0, 'amount' => $amt,
                'breakdown' => ['kind' => 'sales', 'rule' => $cfg['base_rate_pct'] . '% of order value x score (collection ' . ($cfg['weights']['collection'] * 100) . '%, margin '
                    . ($cfg['weights']['margin'] * 100) . '%, client quality ' . ($cfg['weights']['client_quality'] * 100) . '%), capped at ' . $cfg['cap_multiplier'] . 'x; nothing below '
                    . $cfg['margin_floor_pct'] . '% margin', 'contracts' => $d['contracts']]];
        }

        return $out;
    }

    /** Billed (debtors debits) and collected (receipts) on a project, from the ledger. */
    private function billedCollected(int $projectId): array
    {
        $deb = Account::key('debtors')->id;
        $q = fn () => DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('l.account_id', $deb)->where('l.project_id', $projectId);
        $billed = (float) $q()->where('e.voucher_type', 'sales')->sum('l.debit');

        return [$billed, (float) $q()->where('e.voucher_type', 'receipt')->sum('l.credit')];
    }

    /* ============================================================ Project managers */

    private function projectManagers(array $cfg, Carbon $from, Carbon $to): array
    {
        $w = $cfg['weights'];
        $t = $cfg['targets'];
        $out = [];
        $projects = Project::where('status', 'active')->whereNotNull('project_manager_id')->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $to->toDateString()))->get();
        foreach ($projects->groupBy('project_manager_id') as $uid => $list) {
            $s = $this->staffFor((int) $uid);
            if (!$s) {
                continue;
            }
            $rows = [];
            foreach ($list as $p) {
                $pl = $this->fc->projectPl($p);
                $weight = max(1, (float) $pl['contract']);
                $planned = $p->plannedProgress();
                [$billed, $collected] = $this->billedCollected($p->id);
                $insp = DB::table('qa_inspections')->where('project_id', $p->id)->whereBetween('inspection_date', [$from->toDateString(), $to->toDateString()]);
                $nInsp = (clone $insp)->count();
                $pass = (clone $insp)->where('result', 'pass')->count();
                $overdueSnags = DB::table('snags')->where('project_id', $p->id)->where('status', '!=', 'closed')->whereNotNull('due_date')->where('due_date', '<', min($to, today())->toDateString())->count();
                $disputes = ClientRaBill::where('project_id', $p->id)->whereBetween('submitted_at', [$from, $to->copy()->endOfDay()])->where('status', 'disputed')->count();
                $rating = $cfg['client_rating_scores'][$p->client?->rating ?? ''] ?? 1.0;
                $incidents = DB::table('safety_records')->where('project_id', $p->id)->where('type', 'incident')->whereBetween('record_date', [$from->toDateString(), $to->toDateString()])->get();
                $f = [
                    'margin' => ['Margin', $pl['forecast_margin_pct'] === null ? '—' : $pl['forecast_margin_pct'] . '% forecast', $t['margin_pct'] . '%',
                        $pl['forecast_margin_pct'] === null ? 0 : max(0, min($cfg['max_factor'], $pl['forecast_margin_pct'] / $t['margin_pct']))],
                    'completion' => ['Completion', $p->progress . '% done vs ' . ($planned ?? '—') . '% planned', 'on plan',
                        $planned ? max(0, min($cfg['max_factor'], 1 + ((int) $p->progress - $planned) / 50)) : 1.0],
                    'quality' => ['Quality', $nInsp ? $pass . '/' . $nInsp . ' inspections passed first time · ' . $overdueSnags . ' overdue snags' : 'no inspections · ' . $overdueSnags . ' overdue snags', $t['qc_pass_pct'] . '% pass',
                        max(0, min($cfg['max_factor'], ($nInsp ? ($pass / $nInsp * 100) / $t['qc_pass_pct'] : 0.8) - $overdueSnags * $cfg['overdue_snag_penalty']))],
                    'client_satisfaction' => ['Client satisfaction', 'client rating ' . ($p->client?->rating ?? '—') . ' · ' . $disputes . ' disputed bills', 'no disputes',
                        max(0, min($cfg['max_factor'], $rating - $disputes * $cfg['dispute_penalty']))],
                    'collection' => ['Collection', $billed > 0 ? round($collected / $billed * 100) . '% collected' : 'nothing billed', $t['collection_pct'] . '%',
                        $billed > 0 ? min($cfg['max_factor'], ($collected / $billed * 100) / $t['collection_pct']) : (float) $cfg['no_billing_score']],
                    'safety' => ['Safety', $incidents->count() . ' incident(s)' . ($incidents->where('injury', 1)->count() ? ', ' . $incidents->where('injury', 1)->count() . ' with injury' : ''), 'zero incidents',
                        $incidents->where('injury', 1)->whereIn('severity', ['high', 'critical'])->count() ? 0 : max(0, 1 - $incidents->count() * $cfg['incident_penalty'])],
                ];
                $rows[] = ['project' => $p->name, 'weight' => $weight, 'factors' => collect($f)->map(fn ($x) => ['label' => $x[0], 'value' => $x[1], 'target' => $x[2], 'score' => round($x[3], 2)])->all()];
            }
            $tw = array_sum(array_column($rows, 'weight'));
            $factors = [];
            $score = 0;
            foreach ($w as $k => $wt) {
                $avg = $tw ? array_sum(array_map(fn ($r) => $r['factors'][$k]['score'] * $r['weight'], $rows)) / $tw : 0;
                $factors[$k] = ['label' => $rows[0]['factors'][$k]['label'], 'score' => round($avg, 2), 'weight' => $wt, 'points' => round($avg * $wt, 3)];
                $score += $avg * $wt;
            }
            $score = round(min($cfg['cap_multiplier'], $score), 3);
            $gated = $score < $cfg['gate_score'];
            $out[$s->id] = ['base' => (float) $cfg['target_amount'], 'score' => $score, 'amount' => $gated ? 0 : round($cfg['target_amount'] * $score, 0),
                'breakdown' => ['kind' => 'project_manager', 'rule' => inr($cfg['target_amount']) . ' at 100% x weighted score, capped at ' . $cfg['cap_multiplier'] . 'x; nothing below a score of ' . $cfg['gate_score'],
                    'factors' => $factors, 'projects' => $rows, 'note' => $gated ? 'Score ' . $score . ' is below the ' . $cfg['gate_score'] . ' gate - no incentive this period' : null]];
        }

        return $out;
    }

    /** Default plans (editable on the incentives screen). */
    public static function defaults(): array
    {
        return [
            ['name' => 'Sales incentive', 'kind' => 'sales', 'config' => [
                'base_rate_pct' => 1.0, 'weights' => ['collection' => 0.35, 'margin' => 0.40, 'client_quality' => 0.25],
                'targets' => ['collection_pct' => 90, 'margin_pct' => 18], 'margin_floor_pct' => 10, 'max_factor' => 1.2, 'cap_multiplier' => 1.5, 'no_billing_score' => 0.5,
                'quality_scores' => ['A' => 1.2, 'B' => 1.0, 'C' => 0.7, 'D' => 0.4], 'behaviour_scores' => ['prompt' => 1.1, 'average' => 0.9, 'slow' => 0.6]]],
            ['name' => 'Project manager incentive', 'kind' => 'project_manager', 'config' => [
                'target_amount' => 40000, 'weights' => ['margin' => 0.25, 'completion' => 0.20, 'quality' => 0.15, 'client_satisfaction' => 0.15, 'collection' => 0.15, 'safety' => 0.10],
                'targets' => ['margin_pct' => 15, 'collection_pct' => 90, 'qc_pass_pct' => 85], 'max_factor' => 1.2, 'cap_multiplier' => 1.5, 'gate_score' => 0.5,
                'overdue_snag_penalty' => 0.05, 'dispute_penalty' => 0.25, 'incident_penalty' => 0.3, 'no_billing_score' => 0.5,
                'client_rating_scores' => ['A' => 1.2, 'B' => 1.0, 'C' => 0.7, 'D' => 0.4]]],
        ];
    }
}
