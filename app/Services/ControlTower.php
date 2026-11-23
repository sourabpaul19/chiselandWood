<?php

namespace App\Services;

use App\Models\Account;
use App\Models\LeaveRequest;
use App\Models\ProductionOrder;
use App\Models\Project;
use App\Models\Reimbursement;
use App\Models\ServiceTicket;
use App\Models\Staff;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Management control tower and CEO morning screen (blueprint §68-69): business, projects, cash, procurement and people
 * in one place, plus the critical alerts that need a decision today. Everything is read from the live modules and the ledger.
 */
class ControlTower
{
    public function __construct(private FinancialStatements $fs, private FinanceControls $fc) {}

    public function business(): array
    {
        [$fyStart] = FinancialStatements::fy();
        $pl = $this->fs->profitAndLoss($fyStart, today());
        $revenue = $pl['direct_income'];
        $contracts = DB::table('contracts')->whereIn('status', ['active', 'signed'])->whereNull('deleted_at')->get();
        $revenueByProject = DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.group', 'Direct income')->whereNotNull('l.project_id')
            ->groupBy('l.project_id')->selectRaw('l.project_id, SUM(l.credit - l.debit) r')->pluck('r', 'project_id');
        $vars = DB::table('variations')->where('status', 'approved')->whereNull('deleted_at')->groupBy('contract_id')->selectRaw('contract_id, SUM(amount) a')->pluck('a', 'contract_id');
        $orderBook = $contracts->sum(fn ($c) => max(0, (float) $c->contract_value + (float) ($vars[$c->id] ?? 0) - (float) ($revenueByProject[$c->project_id] ?? 0)));
        $lostId = DB::table('lead_statuses')->where('name', 'Lost')->value('id');
        $wonId = DB::table('lead_statuses')->where('name', 'Converted')->value('id');
        $openLeads = DB::table('leads')->whereNull('deleted_at')->where('status', 'active')->whereNotIn('lead_status_id', array_filter([$lostId, $wonId]));
        $quotes = DB::table('quotations')->whereNull('deleted_at')->whereIn('status', ['draft', 'sent', 'negotiation']);
        $won = DB::table('contracts')->whereNull('deleted_at')->where('contract_date', '>=', $fyStart->toDateString());

        return [
            'revenue' => $revenue, 'net_profit' => $pl['net_profit'], 'gross_profit' => $pl['gross_profit'],
            'order_book' => round($orderBook, 2),
            'pipeline' => (float) (clone $openLeads)->sum(DB::raw('COALESCE(estimated_value, 0) * COALESCE(probability, 50) / 100')),
            'pipeline_gross' => (float) (clone $openLeads)->sum('estimated_value') + (float) (clone $quotes)->sum('grand_total'),
            'pipeline_count' => (clone $openLeads)->count(),
            'won_count' => (clone $won)->count(), 'won_value' => (float) (clone $won)->sum('contract_value'),
            'lost_count' => DB::table('leads')->whereNull('deleted_at')->where('lead_status_id', $lostId)->where('updated_at', '>=', $fyStart)->count(),
            'lost_value' => (float) DB::table('leads')->whereNull('deleted_at')->where('lead_status_id', $lostId)->where('updated_at', '>=', $fyStart)->sum('estimated_value'),
            'avg_project' => $contracts->count() ? round($contracts->avg('contract_value')) : 0,
        ];
    }

    /** Live projects with a RAG worked out from margin and schedule (or the PM's own RAG if worse). */
    public function projects(): Collection
    {
        return Project::with(['client.user', 'projectManager'])->where('status', 'active')->whereHas('projectStatus', fn ($q) => $q->where('name', '!=', 'Completed'))->get()
            ->map(function ($p) {
                $pl = $this->fc->projectPl($p);
                $planned = $p->plannedProgress();
                $sv = $planned === null ? null : (int) $p->progress - $planned;
                $late = (int) DB::table('schedule_activities')->where('project_id', $p->id)->whereNull('actual_finish')->where('end_date', '<', today())->count();
                $expected = (float) ($p->expected_margin_pct ?: 15);
                $m = $pl['forecast_margin_pct'];
                $rag = 'green';
                $why = [];
                if ($m !== null && $pl['contract'] > 0 && $m < 0) { $rag = 'red'; $why[] = 'forecast loss'; }
                elseif ($m !== null && $pl['contract'] > 0 && $m < $expected - 5) { $rag = 'amber'; $why[] = 'margin ' . $m . '% vs ' . $expected . '% planned'; }
                if ($p->projectStatus?->name === 'On Hold') { $why[] = 'on hold'; }
                if ($m === null && $pl['contract'] > 0) { $why[] = 'no budget set - margin unknown'; }
                if ($sv !== null && $sv <= -15) { $rag = 'red'; $why[] = abs($sv) . '% behind plan'; }
                elseif ($sv !== null && $sv <= -5) { $rag = $rag === 'red' ? 'red' : 'amber'; $why[] = abs($sv) . '% behind plan'; }
                $order = ['green' => 0, 'amber' => 1, 'red' => 2];
                if ($p->rag_status && ($order[$p->rag_status] ?? 0) > $order[$rag]) { $rag = $p->rag_status; $why[] = 'PM marked ' . $p->rag_status . ($p->rag_reason ? ': ' . $p->rag_reason : ''); }

                return (object) ['project' => $p, 'rag' => $rag, 'why' => $why, 'margin' => $m, 'expected' => $expected, 'revenue' => $pl['revenue'], 'contract' => $pl['contract'],
                    'forecast_profit' => $pl['forecast_margin'], 'progress' => (int) $p->progress, 'planned' => $planned, 'sv' => $sv, 'late' => $late, 'receivable' => $pl['receivable']];
            })->sortByDesc(fn ($r) => ['green' => 0, 'amber' => 1, 'red' => 2][$r->rag] * 1000 - ($r->margin ?? 0))->values();
    }

    public function cash(): array
    {
        $c = $this->fc->collections();
        $payables = -($this->fs->balanceOf('creditors') + $this->fs->balanceOf('subcontract_payable') + $this->fs->balanceOf('salary_payable'));
        $statutory = -collect(['tds_192', 'tds_194c', 'tds_194q', 'pf_payable', 'esi_payable', 'pt_payable', 'output_cgst', 'output_sgst', 'output_igst'])->sum(fn ($k) => $this->fs->balanceOf($k));

        return ['bank' => $this->fs->moneyBalances()->sum('balance'), 'receivable' => $c['ar'], 'overdue' => $c['overdue'], 'buckets' => $c['buckets'], 'dso' => $c['dso'],
            'payable' => round($payables, 2), 'statutory' => round($statutory, 2), 'retention' => $c['retention'],
            'due_today' => round($c['open']->filter(fn ($r) => $r->due_date->lte(today()))->sum('due'), 2), 'due_today_count' => $c['open']->filter(fn ($r) => $r->due_date->lte(today()))->count(),
            'open' => $c['open']];
    }

    public function procurement(): array
    {
        $delayed = DB::table('purchase_orders as o')->leftJoin('inventory_vendors as v', 'v.id', '=', 'o.vendor_id')->leftJoin('users as u', 'u.id', '=', 'v.user_id')
            ->leftJoin('projects as p', 'p.id', '=', 'o.project_id')->whereIn('o.status', ['approved', 'partially_received'])->whereNotNull('o.expected_delivery_date')
            ->where('o.expected_delivery_date', '<', today())->get(['o.id', 'o.po_number', 'o.expected_delivery_date', 'o.total_amount', 'u.name as vendor', 'p.name as project']);
        $grn = DB::table('goods_receipts as g')->join('purchase_orders as o', 'o.id', '=', 'g.purchase_order_id')->leftJoin('inventory_vendors as v', 'v.id', '=', 'o.vendor_id')
            ->leftJoin('users as u', 'u.id', '=', 'v.user_id')->whereNotNull('o.expected_delivery_date')
            ->get(['u.name as vendor', 'g.receipt_date', 'o.expected_delivery_date']);
        $vendors = $grn->groupBy('vendor')->map(fn ($g, $v) => (object) ['vendor' => $v ?: '—', 'receipts' => $g->count(),
            'on_time' => round($g->filter(fn ($r) => Carbon::parse($r->receipt_date)->lte(Carbon::parse($r->expected_delivery_date)))->count() / $g->count() * 100)])->sortBy('on_time')->values();

        return ['open_pr' => DB::table('material_indents')->whereNull('deleted_at')->whereIn('status', ['draft', 'pending', 'approved', 'partially_ordered'])->count(),
            'open_pr_value' => (float) DB::table('material_indents')->whereNull('deleted_at')->whereIn('status', ['pending', 'approved', 'partially_ordered'])->sum('estimated_value'),
            'open_po' => DB::table('purchase_orders')->whereIn('status', ['approved', 'partially_received'])->count(),
            'open_po_value' => (float) DB::table('purchase_orders')->whereIn('status', ['approved', 'partially_received'])->sum('total_amount'),
            'delayed' => $delayed, 'vendors' => $vendors];
    }

    public function people(): array
    {
        $att = app(AttendanceService::class);
        $active = Staff::where('status', 'active')->get();
        $reg = $active->map(fn ($s) => $att->month($s, today()->format('Y-m'))['totals']);
        $expected = $reg->sum(fn ($t) => $t['present'] + $t['paid_leave'] + $t['lop'] - $t['not_joined']);
        $revenue = $this->business()['revenue'];
        [$fyStart] = FinancialStatements::fy();
        $months = max(1, $fyStart->diffInMonths(today()) + 1);

        return ['headcount' => $active->count(), 'attendance' => $expected > 0 ? round($reg->sum('present') / $expected * 100, 1) : null,
            'on_leave' => LeaveRequest::where('status', 'approved')->whereDate('from_date', '<=', today())->whereDate('to_date', '>=', today())->count(),
            'revenue_per_head' => $active->count() ? round($revenue / $active->count() / $months * 12) : 0];
    }

    /** What is waiting for this person to decide. */
    public function approvals(User $u): array
    {
        $out = ['Documents' => app(ApprovalService::class)->pendingCount($u)];
        if ($u->hasPermission('hr.approve')) { $out['Leave'] = LeaveRequest::where('status', 'pending')->count(); }
        if ($u->hasPermission('payroll.approve')) {
            $out['Claims & advances'] = Reimbursement::where('status', 'submitted')->count() + DB::table('salary_advances')->where('status', 'requested')->count();
            $out['Payroll'] = DB::table('payroll_runs')->where('status', 'draft')->where('created_by', '!=', $u->id)->count();
        }
        if ($u->hasPermission('incentives.approve')) { $out['Incentives'] = DB::table('incentive_awards')->where('status', 'calculated')->where('period_to', '<', today())->count(); }
        if ($u->hasPermission('client_billing.approve')) { $out['RA bills to invoice'] = DB::table('client_ra_bills')->where('status', 'certified')->count(); }

        return array_filter($out);
    }

    /** Critical alerts for the morning screen, most serious first. */
    public function alerts(?Collection $projects = null, ?array $cash = null, ?array $proc = null): Collection
    {
        $projects ??= $this->projects();
        $cash ??= $this->cash();
        $proc ??= $this->procurement();
        $a = collect();
        $push = fn ($sev, $area, $text, $url) => $a->push((object) ['severity' => $sev, 'area' => $area, 'text' => $text, 'url' => $url]);
        foreach ($projects as $p) {
            if ($p->margin !== null && $p->contract > 0 && $p->margin < $p->expected - 3) {
                $push($p->margin < 0 ? 3 : 2, 'Margin', $p->project->name . ' - forecast margin ' . $p->margin . '% vs ' . $p->expected . '% planned (down ' . round($p->expected - $p->margin, 1) . ' pts)', route('admin.project-pl.show', $p->project));
            }
            if (($p->sv !== null && $p->sv <= -10) || $p->late >= 2) {
                $oldest = DB::table('schedule_activities')->where('project_id', $p->project->id)->whereNull('actual_finish')->where('end_date', '<', today())->min('end_date');
                $days = $oldest ? (int) Carbon::parse($oldest)->diffInDays(today()) : null;
                $push($p->sv !== null && $p->sv <= -15 ? 3 : 2, 'Schedule', $p->project->name . ' - ' . ($p->sv !== null ? abs($p->sv) . '% behind plan' : '') . ($p->late ? ($p->sv !== null ? ', ' : '') . $p->late . ' activities late' . ($days ? ' (oldest ' . $days . ' days)' : '') : ''), route('site.schedule', $p->project));
            }
        }
        foreach ($cash['open']->where('days', '>', 0)->groupBy('client_id') as $g) {
            $due = $g->sum('due');
            if ($due >= 100000 || $g->max('days') > 60) {
                $push($due >= 300000 || $g->max('days') > 90 ? 3 : 2, 'Collections', $g->first()->client . ' - ' . inr_short($due) . ' overdue, oldest ' . $g->max('days') . ' days', route('admin.collections.index'));
            }
        }
        foreach ($proc['delayed'] as $po) {
            $late = (int) Carbon::parse($po->expected_delivery_date)->diffInDays(today());
            $push($late > 7 ? 3 : 2, 'Procurement', ($po->vendor ?? 'Supplier') . ' - ' . $po->po_number . ' for ' . ($po->project ?? 'stock') . ' is ' . $late . ' days late', route('admin.purchase-orders.show', $po->id));
        }
        $cf = $this->fc->cashFlow();
        if ($cf['lowest']->closing < 0) {
            $push(3, 'Cash', 'Cash goes negative (' . inr_short($cf['lowest']->closing) . ') in the week from ' . $cf['lowest']->start->format('d M'), route('admin.cash-flow.index'));
        }
        foreach ($this->fc->tdsPayable()->where('overdue', true) as $t) {
            $push(2, 'Compliance', 'TDS ' . $t->section . ' for ' . Carbon::parse($t->period . '-01')->format('M Y') . ' (' . inr($t->amount) . ') not deposited - due ' . $t->due_date->format('d M'), route('admin.tds.index'));
        }
        $sla = ServiceTicket::whereNotIn('status', ['resolved', 'closed', 'cancelled'])->where('sla_due_at', '<', now())->get();
        if ($sla->isNotEmpty()) {
            $push(2, 'After-sales', $sla->count() . ' service request(s) past the response time - oldest ' . $sla->sortBy('sla_due_at')->first()->ticket_no, route('admin.service.index'));
        }
        $late = ProductionOrder::whereIn('status', ['planned', 'in_progress', 'qc'])->whereDate('planned_end', '<', today())->get();
        foreach ($late as $o) {
            $push(2, 'Factory', $o->order_no . ' (' . ($o->product?->name ?? '') . ') was due ' . $o->planned_end->format('d M'), route('admin.production.show', $o));
        }

        return $a->sortByDesc('severity')->values();
    }
}
