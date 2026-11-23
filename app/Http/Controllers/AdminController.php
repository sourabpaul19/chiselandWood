<?php

namespace App\Http\Controllers;

use App\Services\Reports\Financials;
use App\Support\ReportPeriod;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function dashboard()
    {
        // The CEO morning screen opens first for leadership (blueprint §69); ?classic=1 shows this dashboard
        if (auth()->user()?->hasPermission('control_tower.view') && !request()->boolean('classic')) {
            return redirect()->route('admin.control-tower.morning');
        }
        $today = now();

        /* ---------------- Financial year to date vs same point last year ---------------- */
        $fy       = ReportPeriod::preset('this_fy');
        $fyLabel  = ReportPeriod::fyLabel($today);
        $ytd      = Financials::summary($fy->from->toDateString(), $today->toDateString());
        $lastYtd  = Financials::summary($fy->from->copy()->subYear()->toDateString(), $today->copy()->subYear()->toDateString());

        $month     = Financials::summary($today->copy()->startOfMonth()->toDateString(), $today->toDateString());
        $lastMonth = Financials::summary(
            $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            $today->copy()->subMonthNoOverflow()->toDateString()
        );

        /* ---------------- 12-month trend ---------------- */
        $trendPeriod = ReportPeriod::preset('last_12');
        $trend = Financials::monthly($trendPeriod->months(), ...$trendPeriod->range());

        /* ---------------- Receivables ---------------- */
        $open = Financials::receivables()->filter(fn ($r) => $r->due > 0.009);
        $receivable = [
            'total'   => $open->sum('due'),
            'overdue' => $open->where('days', '>', 30)->sum('due'),
            'count'   => $open->count(),
            'buckets' => collect(['0-30', '31-60', '61-90', '90+'])
                ->mapWithKeys(fn ($b) => [$b => $open->where('bucket', $b)->sum('due')])->all(),
        ];
        $topDebtors = $open->groupBy('client')
            ->map(fn ($rows, $client) => ['client' => $client, 'due' => $rows->sum('due'), 'invoices' => $rows->count(), 'oldest' => $rows->max('days')])
            ->sortByDesc('due')->take(5)->values();

        /* ---------------- Inventory ---------------- */
        $stockValue = Financials::stockValue();
        $lowStock = DB::table('inventory_items as i')
            ->leftJoin('inventory_units as u', 'u.id', '=', 'i.unit_id')
            ->whereNull('i.deleted_at')->where('i.status', 'active')
            ->whereColumn('i.stocks', '<=', 'i.minimum_stock')
            ->orderByRaw('i.stocks / NULLIF(i.minimum_stock, 0)')
            ->get(['i.id', 'i.name', 'i.stocks', 'i.minimum_stock', 'u.short_name as unit']);

        /* ---------------- Projects ---------------- */
        $statusCounts = DB::table('project_statuses as s')
            ->leftJoin('projects as p', function ($j) {
                $j->on('p.project_status_id', '=', 's.id')->whereNull('p.deleted_at');
            })
            ->whereNull('s.deleted_at')
            ->groupBy('s.id', 's.name')->orderBy('s.id')
            ->get(['s.name', DB::raw('COUNT(p.id) as total')]);
        $totalProjects = (int) $statusCounts->sum('total');
        $completedProjects = (int) ($statusCounts->firstWhere('name', 'Completed')->total ?? 0);
        $activeProjects = $totalProjects - $completedProjects;

        $liveProjects = DB::table('projects as p')
            ->join('project_statuses as s', 's.id', '=', 'p.project_status_id')
            ->join('clients as c', 'c.id', '=', 'p.client_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereNull('p.deleted_at')
            ->where('s.name', '!=', 'Completed')
            ->orderByDesc('p.progress')
            ->limit(5)
            ->get(['p.id', 'p.name', 'p.progress', 'p.estimated_end_date', 'p.estimated_budget', 's.name as status',
                   DB::raw("COALESCE(NULLIF(c.company_name,''), u.name) as client")]);
        $pipelineValue = DB::table('projects as p')->join('project_statuses as s', 's.id', '=', 'p.project_status_id')
            ->whereNull('p.deleted_at')->where('s.name', '!=', 'Completed')->sum('p.estimated_budget');

        /* ---------------- Leads ---------------- */
        $leadStatuses = DB::table('lead_statuses as s')
            ->leftJoin('leads as l', function ($j) {
                $j->on('l.lead_status_id', '=', 's.id')->whereNull('l.deleted_at');
            })
            ->whereNull('s.deleted_at')
            ->groupBy('s.id', 's.name')->orderBy('s.id')
            ->get(['s.name', DB::raw('COUNT(l.id) as total')]);
        $totalLeads   = (int) $leadStatuses->sum('total');
        $converted    = (int) ($leadStatuses->firstWhere('name', 'Converted')->total ?? 0);
        $lost         = (int) ($leadStatuses->firstWhere('name', 'Lost')->total ?? 0);
        $conversion   = ($converted + $lost) > 0 ? $converted / ($converted + $lost) * 100 : null;
        $newLeadsMonth = DB::table('leads')->whereNull('deleted_at')
            ->where('inquiry_date', '>=', $today->copy()->startOfMonth()->toDateString())->count();
        $followUps = DB::table('leads as l')
            ->leftJoin('lead_statuses as s', 's.id', '=', 'l.lead_status_id')
            ->whereNull('l.deleted_at')->whereNotNull('l.follow_up_date')
            ->whereBetween('l.follow_up_date', [$today->copy()->startOfDay(), $today->copy()->addDays(7)->endOfDay()])
            ->orderBy('l.follow_up_date')->limit(5)
            ->get(['l.id', 'l.name', 'l.follow_up_date', 'l.lead_type', 'l.budget_expectation', 's.name as status']);

        /* ---------------- Tasks ---------------- */
        $doneStatusId = DB::table('task_statuses')->where('name', 'Done')->value('id');
        $openTasks = DB::table('tasks as t')
            ->leftJoin('users as u', 'u.id', '=', 't.assigned_to')
            ->leftJoin('projects as p', 'p.id', '=', 't.project_id')
            ->leftJoin('task_priorities as pr', 'pr.id', '=', 't.priority_id')
            ->whereNull('t.deleted_at')->where('t.status', 'active')
            ->whereNull('t.actual_due_date')
            ->when($doneStatusId, fn ($q) => $q->where(fn ($w) => $w->whereNull('t.status_id')->orWhere('t.status_id', '!=', $doneStatusId)))
            ->orderBy('t.due_date')
            ->get(['t.id', 't.title', 't.due_date', 'u.name as assignee', 'p.name as project', 'pr.name as priority']);
        $overdueTasks = $openTasks->filter(fn ($t) => $t->due_date && $t->due_date < $today->toDateString());
        $upcomingTasks = $openTasks->take(6);

        /* ---------------- Recent invoices ---------------- */
        $recentInvoices = Financials::receivables()
            ->sortByDesc(fn ($r) => $r->invoice_date . str_pad((string) $r->id, 8, '0', STR_PAD_LEFT))
            ->take(6)->values();

        return view('admin.dashboard', compact(
            'today', 'fyLabel', 'ytd', 'lastYtd', 'month', 'lastMonth', 'trend',
            'receivable', 'topDebtors', 'stockValue', 'lowStock',
            'statusCounts', 'totalProjects', 'activeProjects', 'completedProjects', 'liveProjects', 'pipelineValue',
            'leadStatuses', 'totalLeads', 'converted', 'conversion', 'newLeadsMonth', 'followUps',
            'openTasks', 'overdueTasks', 'upcomingTasks', 'recentInvoices'
        ));
    }
}
