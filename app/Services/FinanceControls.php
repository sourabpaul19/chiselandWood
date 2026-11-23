<?php

namespace App\Services;

use App\Models\Account;
use App\Models\ClientRaBill;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ServiceInvoice;
use App\Models\TdsChallan;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Collections (AR ageing, DSO), cash-flow forecast, budget vs actual with forecast-at-completion, project P&L (blueprint §40-46).
 */
class FinanceControls
{
    public const COST_KEYS = ['material_cost', 'subcontract_cost', 'site_expense'];

    public function __construct(private FinancialStatements $fs, private ClientBillingService $billing) {}

    /* ============================================================ Receivables */

    /** Every open tax invoice with what is due now, due date and ageing bucket. */
    public function openInvoices(?int $clientId = null): Collection
    {
        $terms = DB::table('clients')->pluck('payment_terms_days', 'id');
        $rows = collect();
        foreach (ServiceInvoice::with(['client.user', 'project'])->withSum('payments', 'amount')->withSum('payments', 'tds_amount')->where('is_final', 1)->where('status', '!=', 'cancelled')->when($clientId, fn ($q) => $q->where('client_id', $clientId))->get() as $inv) {
            $rows->push($this->arRow($inv, $inv->balanceDue(), (float) $inv->retention_held, $terms, 'service'));
        }
        foreach (Invoice::with(['client.user', 'project'])->withSum('payments', 'amount')->withSum('payments', 'tds_amount')
                     ->withSum(['creditNotes' => fn ($q) => $q->where('status', 'active')], 'grand_total')
                     ->where('is_final', 1)->where('status', '!=', 'cancelled')->when($clientId, fn ($q) => $q->where('client_id', $clientId))->get() as $inv) {
            $credit = (float) $inv->credit_notes_sum_grand_total;
            $paid = (float) $inv->payments_sum_amount + (float) $inv->payments_sum_tds_amount;
            $rows->push($this->arRow($inv, max(0, round((float) $inv->grand_total - $credit - $paid, 2)), 0, $terms, 'product'));
        }

        foreach (\App\Models\RetailOrder::with('partner')->whereIn('status', \App\Models\RetailOrder::INVOICED)->when($clientId, fn ($q) => $q->whereRaw('1 = 0'))->get() as $o) {
            $due = $o->due_date ?? $o->invoice_date;
            $days = (int) $due->diffInDays(today(), false);
            $rows->push((object) ['invoice' => (object) ['id' => $o->id, 'invoice_no' => $o->invoice_no, 'raBill' => null], 'kind' => 'retail', 'client' => $o->partner?->label() ?? $o->customer_name,
                'client_id' => 'p' . ($o->partner_id ?? 'r' . $o->id), 'project' => \App\Models\RetailOrder::CHANNELS[$o->channel], 'date' => $o->invoice_date, 'due_date' => $due, 'days' => $days,
                'due' => $o->balance(), 'retention' => 0, 'bucket' => $this->bucket($days), 'url' => route('admin.retail.orders.show', $o->id)]);
        }

        return $rows->filter(fn ($r) => $r->due > 0.5)->sortByDesc('days')->values();
    }

    private function arRow($inv, float $due, float $retention, $terms, string $kind): object
    {
        $date = Carbon::parse($inv->invoice_date)->startOfDay();
        $dueDate = $inv->due_date ? Carbon::parse($inv->due_date) : $date->copy()->addDays((int) ($terms[$inv->client_id] ?? 15) ?: 15);
        $days = (int) $dueDate->diffInDays(today(), false);

        return (object) ['invoice' => $inv, 'kind' => $kind, 'client' => $inv->client?->user?->name ?? '—', 'client_id' => $inv->client_id, 'project' => $inv->project?->name,
            'date' => $date, 'due_date' => $dueDate, 'days' => $days, 'due' => $due, 'retention' => $retention, 'bucket' => $this->bucket($days),
            'url' => $kind === 'service' ? route('admin.service-invoices.show', $inv->id) : route('admin.invoices.show', $inv->id)];
    }

    public function bucket(int $days): string
    {
        return $days <= 0 ? 'Not due' : ($days <= 30 ? '1-30 days' : ($days <= 60 ? '31-60 days' : ($days <= 90 ? '61-90 days' : '90+ days')));
    }

    public const BUCKETS = ['Not due', '1-30 days', '31-60 days', '61-90 days', '90+ days'];

    public function collections(): array
    {
        $open = $this->openInvoices();
        $ar = $open->sum('due');
        $billed90 = (float) ServiceInvoice::where('is_final', 1)->where('status', '!=', 'cancelled')->where('invoice_date', '>=', today()->subDays(90))->sum('grand_total')
            + (float) Invoice::where('is_final', 1)->where('status', '!=', 'cancelled')->where('invoice_date', '>=', today()->subDays(90))->sum('grand_total');
        $debtors = Account::key('debtors')->id;
        $months = collect(range(5, 0))->map(function ($i) use ($debtors) {
            $m = today()->startOfMonth()->subMonths($i);
            $q = fn () => DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('l.account_id', $debtors)
                ->whereBetween('e.entry_date', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()]);

            return (object) ['label' => $m->format('M y'), 'billed' => (float) $q()->whereIn('e.voucher_type', ['sales', 'journal'])->sum('l.debit'),
                'collected' => (float) $q()->where('e.voucher_type', 'receipt')->sum('l.credit')];
        });
        $pipeline = ClientRaBill::with(['project', 'client.user'])->whereIn('status', ['submitted', 'certified', 'disputed'])->orderBy('submitted_at')->get();
        $milestones = DB::table('billing_milestones as m')->join('projects as p', 'p.id', '=', 'm.project_id')->whereIn('m.status', ['planned', 'due'])
            ->whereNotNull('m.due_date')->where('m.due_date', '<=', today()->addDays(30))->orderBy('m.due_date')->get(['m.*', 'p.name as project_name']);

        return [
            'open' => $open,
            'ar' => round($ar, 2),
            'overdue' => round($open->where('days', '>', 0)->sum('due'), 2),
            'buckets' => collect(self::BUCKETS)->mapWithKeys(fn ($b) => [$b => round($open->where('bucket', $b)->sum('due'), 2)]),
            'by_client' => $open->groupBy('client_id')->map(fn ($g) => (object) ['client' => $g->first()->client, 'client_id' => $g->first()->client_id, 'due' => $g->sum('due'),
                'overdue' => $g->where('days', '>', 0)->sum('due'), 'oldest' => $g->max('days'), 'count' => $g->count(),
                'buckets' => collect(self::BUCKETS)->mapWithKeys(fn ($b) => [$b => $g->where('bucket', $b)->sum('due')])])->sortByDesc('due')->values(),
            'retention' => round(max(0, $this->fs->balanceOf('retention_receivable')), 2),
            'tds_receivable' => round(max(0, $this->fs->balanceOf('tds_receivable')), 2),
            'dso' => $billed90 > 0 ? (int) round($ar / $billed90 * 90) : null,
            'due_30' => round($open->where('due_date', '<=', today()->addDays(30))->sum('due'), 2),
            'months' => $months,
            'pipeline' => $pipeline,
            'milestones' => $milestones,
        ];
    }

    /* ============================================================ Cash flow */

    /** 13-week cash forecast from bank & cash today: receivables by due date, pipeline, payables, open POs, TDS, run-rate expenses. */
    public function cashFlow(int $weeks = 13): array
    {
        $start = today();   // weeks run from today, not from the start of the calendar week
        $grid = collect(range(0, $weeks - 1))->map(fn ($i) => (object) ['start' => $start->copy()->addWeeks($i), 'in' => [], 'out' => []]);
        $put = function (Carbon $date, string $dir, string $label, float $amt) use ($grid, $start, $weeks) {
            if ($amt <= 0.5) {
                return;
            }
            $i = max(0, min($weeks - 1, intdiv((int) $start->diffInDays($date->copy()->startOfDay(), false), 7)));
            $grid[$i]->{$dir}[$label] = ($grid[$i]->{$dir}[$label] ?? 0) + $amt;
        };
        // Inflows: open invoices (overdue expected next week), RA bills in the pipeline, billing milestones
        foreach ($this->openInvoices() as $r) {
            $put($r->due_date->lt(today()) ? today()->addDays(7) : $r->due_date, 'in', 'Receivables', $r->due);
        }
        foreach (ClientRaBill::with('contract')->whereIn('status', ['submitted', 'certified'])->get() as $b) {
            $put(today()->addDays(7 + (int) ($b->contract->payment_terms_days ?? 15)), 'in', 'RA bills with client', (float) $b->net_receivable);
        }
        foreach (DB::table('billing_milestones')->whereIn('status', ['planned', 'due'])->whereNotNull('due_date')->where('due_date', '<=', today()->addWeeks($weeks))->get() as $m) {
            $put(Carbon::parse($m->due_date)->lt(today()) ? today()->addDays(10) : Carbon::parse($m->due_date)->addDays(7), 'in', 'Milestones to bill', (float) $m->amount * 1.18);
        }
        // Outflows: supplier bills, subcontract bills ready / in certification, open POs, TDS, running expenses
        foreach (DB::table('vendor_bills')->whereIn('status', ['approved', 'partially_paid'])->whereNull('deleted_at')->get() as $b) {
            $put($b->due_date ? max(Carbon::parse($b->due_date), today()) : today()->addDays(7), 'out', 'Supplier bills', (float) $b->net_payable - (float) $b->paid_amount);
        }
        foreach (\App\Models\RaBill::whereIn('status', ['accounts_verified', 'partially_paid'])->get() as $b) {
            $put(today()->addDays(5), 'out', 'Subcontractor bills', $b->balance());
        }
        foreach (\App\Models\RaBill::whereIn('status', ['submitted', 'site_verified', 'certified', 'pm_approved'])->get() as $b) {
            $put(today()->addDays(14), 'out', 'Subcontractor bills', (float) $b->net_payable);
        }
        foreach (DB::table('purchase_orders')->whereIn('status', ['approved', 'partially_received'])->get() as $po) {
            $billed = (float) DB::table('vendor_bills')->where('purchase_order_id', $po->id)->whereNull('deleted_at')->whereNotIn('status', ['rejected', 'cancelled'])->sum('total');
            $put(Carbon::parse($po->expected_delivery_date ?? today())->max(today())->addDays(30), 'out', 'Open purchase orders', (float) $po->total_amount - $billed);
        }
        $tdsKeys = Account::whereIn('system_key', ['tds_192', 'tds_194c', 'tds_194q'])->pluck('id');
        $tds = -(float) DB::table('journal_lines')->whereIn('account_id', $tdsKeys)->sum(DB::raw('debit - credit'));
        $put(today()->day < 7 ? today()->day(7) : today()->addMonthNoOverflow()->day(7), 'out', 'TDS deposit', $tds);
        // Payroll: salaries payable now (approved, unpaid), this month's draft, then each later month at the last payroll's net;
        // PF / ESI / PT still payable to the government by the 15th
        $runs = DB::table('payroll_runs')->orderBy('month')->get();
        $lastNet = (float) ($runs->last()->net_pay ?? 0);
        $horizon = today()->copy()->addWeeks($weeks);
        for ($m = today()->copy()->startOfMonth(); $m->lte($horizon); $m->addMonth()) {
            $run = $runs->firstWhere('month', $m->format('Y-m'));
            if ($run && $run->status === 'paid') {
                continue;
            }
            $put($run && $run->status === 'approved' ? today()->addDays(2) : $m->copy()->addMonthNoOverflow()->day(1), 'out', 'Salaries', $run ? (float) $run->net_pay : $lastNet);
        }
        $statutory = -(float) DB::table('journal_lines')->whereIn('account_id', Account::whereIn('system_key', ['pf_payable', 'esi_payable', 'pt_payable'])->pluck('id'))->sum(DB::raw('debit - credit'));
        $put(today()->day < 15 ? today()->day(15) : today()->addMonthNoOverflow()->day(15), 'out', 'PF / ESI / PT', $statutory);
        $runRate = (float) DB::table('expenses')->where('approval_status', 'approved')->where('expense_date', '>=', today()->subDays(90))->sum('amount') / 13;
        foreach ($grid as $w) {
            if ($runRate > 0) {
                $w->out['Running expenses'] = ($w->out['Running expenses'] ?? 0) + round($runRate, 2);
            }
        }

        $opening = $this->fs->moneyBalances()->sum('balance');
        $bal = $opening;
        foreach ($grid as $w) {
            $w->opening = round($bal, 2);
            $w->inflow = round(array_sum($w->in), 2);
            $w->outflow = round(array_sum($w->out), 2);
            $bal += $w->inflow - $w->outflow;
            $w->closing = round($bal, 2);
        }
        $labels = fn ($dir) => $grid->flatMap(fn ($w) => array_keys($w->{$dir}))->unique()->values();

        return ['weeks' => $grid, 'opening' => round($opening, 2), 'in_labels' => $labels('in'), 'out_labels' => $labels('out'),
            'lowest' => $grid->sortBy('closing')->first(), 'run_rate' => round($runRate, 2), 'money' => $this->fs->moneyBalances()];
    }

    /* ============================================================ Budget control */

    /** Budget vs committed vs actual per WBS line, earned value and forecast at completion. */
    public function costControl(Project $p): array
    {
        $costIds = Account::whereIn('system_key', self::COST_KEYS)->pluck('system_key', 'id');
        $actual = DB::table('journal_lines')->where('project_id', $p->id)->whereIn('account_id', $costIds->keys())
            ->selectRaw('COALESCE(wbs_id, 0) w, account_id, SUM(debit - credit) a')->groupBy('w', 'account_id')->get();
        $poOpen = DB::table('purchase_orders as o')->where('o.project_id', $p->id)->whereIn('o.status', ['approved', 'partially_received'])
            ->leftJoin(DB::raw('(SELECT purchase_order_id, SUM(taxable_amount + freight) b FROM vendor_bills WHERE deleted_at IS NULL AND status NOT IN ("rejected","cancelled") GROUP BY purchase_order_id) vb'), 'vb.purchase_order_id', '=', 'o.id')
            ->selectRaw('COALESCE(o.wbs_id, 0) w, SUM(GREATEST(0, COALESCE(o.taxable_amount, o.total_amount) - COALESCE(vb.b, 0))) c')->groupBy('w')->pluck('c', 'w');
        $woOpen = collect();
        foreach (\App\Models\WorkOrder::with('items')->where('project_id', $p->id)->where('status', 'approved')->get() as $wo) {
            $woOpen[(int) $wo->wbs_id] = ($woOpen[(int) $wo->wbs_id] ?? 0) + max(0, (float) $wo->value - $wo->certifiedValue());
        }
        $progress = $this->billing->wbsProgress($p);
        $rows = collect();
        foreach ($p->wbs()->orderBy('sort')->get() as $w) {
            $rows->push($this->ccRow($w->code . ' · ' . $w->name, $w->id, (float) $w->budget_amount, $actual->where('w', $w->id), $costIds,
                (float) ($poOpen[$w->id] ?? 0) + (float) ($woOpen[$w->id] ?? 0), $progress[$w->id] ?? null));
        }
        $un = $actual->where('w', 0);
        $unCommitted = (float) ($poOpen[0] ?? 0) + (float) ($woOpen[0] ?? 0);
        if ($un->sum('a') != 0 || $unCommitted > 0) {
            $rows->push($this->ccRow('Not linked to a WBS line', null, 0, $un, $costIds, $unCommitted, null));
        }
        $bac = $rows->sum('budget');
        $ac = $rows->sum('actual');
        $ev = $rows->sum('earned');
        $eac = $rows->sum('eac');
        // CPI only over lines that have both progress and booked cost - unbooked cost would make it meaningless
        $measured = $rows->filter(fn ($r) => $r->progress && $r->actual > 0);

        return ['rows' => $rows, 'budget' => $bac, 'committed' => $rows->sum('committed'), 'actual' => $ac, 'earned' => $ev, 'eac' => $eac, 'vac' => round($bac - $eac, 2),
            'cpi' => $measured->sum('actual') > 0 ? round($measured->sum('earned') / $measured->sum('actual'), 2) : null, 'progress' => (int) $p->progress];
    }

    private function ccRow(string $label, ?int $wbsId, float $bac, $actualRows, $costIds, float $committed, ?float $pct): object
    {
        $ac = round((float) $actualRows->sum('a'), 2);
        $byType = collect(self::COST_KEYS)->mapWithKeys(fn ($k) => [$k => round((float) $actualRows->filter(fn ($r) => $costIds[$r->account_id] === $k)->sum('a'), 2)]);
        $ev = $pct !== null ? round($bac * $pct / 100, 2) : null;
        $cpi = $ev && $ac > 0 && $ac >= 0.1 * $ev ? $ev / $ac : null;
        // Work already let (POs / work orders) is forecast at its contract price: budget or cost + commitments, whichever is higher.
        // Uncommitted lines use the trend: cost so far + remaining work at today's cost efficiency (CPI).
        $eac = $committed > 0
            ? max($bac, $ac + $committed)
            : max($ac, $cpi ? $ac + max(0, $bac - $ev) / $cpi : max($bac, $ac));
        $eac = round($eac, 2);

        return (object) ['label' => $label, 'wbs_id' => $wbsId, 'budget' => $bac, 'committed' => round($committed, 2), 'actual' => $ac, 'by_type' => $byType,
            'progress' => $pct, 'earned' => $ev ?? 0, 'cpi' => $cpi ? round($cpi, 2) : null, 'eac' => $eac, 'vac' => round($bac - $eac, 2),
            'spent_pct' => $bac > 0 ? round(($ac + $committed) / $bac * 100) : null];
    }

    /* ============================================================ Project P&L */

    public function projectPl(Project $p): array
    {
        [$from] = FinancialStatements::fy(Carbon::parse('2000-04-01'));
        $pl = $this->fs->profitAndLoss(Carbon::parse('2000-04-01'), today(), null, $p->id);
        $metrics = ProjectMetrics::for($p);
        $cc = $this->costControl($p);
        $certified = (float) ClientRaBill::where('project_id', $p->id)->whereNotIn('status', ['draft', 'cancelled', 'disputed', 'submitted'])->sum('gross_amount');

        return ['pl' => $pl, 'revenue' => $pl['total_income'], 'cost' => $pl['total_expense'], 'margin' => $pl['net_profit'],
            'margin_pct' => $pl['total_income'] > 0 ? round($pl['net_profit'] / $pl['total_income'] * 100, 1) : null,
            'contract' => $metrics['revised_value'], 'eac' => $cc['eac'], 'forecast_margin' => $cc['eac'] > 0 ? round($metrics['revised_value'] - $cc['eac'], 2) : 0,   // no budget and no cost yet: margin unknown
            'forecast_margin_pct' => $metrics['revised_value'] > 0 && $cc['eac'] > 0 ? round(($metrics['revised_value'] - $cc['eac']) / $metrics['revised_value'] * 100, 1) : null,
            'certified' => $certified, 'progress' => (int) $p->progress,
            'work_done_value' => round($metrics['revised_value'] * $p->progress / 100, 2),
            'receivable' => round(max(0, $this->fs->balanceOf('debtors', null, null, $p->id)), 2),
            'retention' => round(max(0, $this->fs->balanceOf('retention_receivable', null, null, $p->id)), 2)];
    }

    /** All live projects with revenue, cost, margin to date and forecast margin. */
    public function portfolio(): Collection
    {
        return Project::where('status', 'active')->orderBy('name')->get()->map(fn ($p) => (object) (['project' => $p] + $this->projectPl($p)));
    }

    /* ============================================================ TDS */

    /** TDS we deducted (payable) by month and section, with challans and due dates. */
    public function tdsPayable(): Collection
    {
        $map = Account::whereIn('system_key', ['tds_192', 'tds_194c', 'tds_194q'])->pluck('system_key', 'id');
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->whereIn('l.account_id', $map->keys())
            ->where('e.voucher_type', '!=', 'payment')
            ->selectRaw("DATE_FORMAT(e.entry_date, '%Y-%m') m, l.account_id, l.party_type, l.party_id, SUM(l.credit - l.debit) amt, COUNT(*) n")->groupBy('m', 'l.account_id', 'l.party_type', 'l.party_id')->get();
        $challans = TdsChallan::get()->keyBy(fn ($c) => $c->section . $c->period);

        return $rows->groupBy(fn ($r) => $r->m . '|' . $map[$r->account_id])->map(function ($g, $k) use ($challans) {
            [$m, $key] = explode('|', $k);
            $section = ['tds_194q' => '194Q', 'tds_192' => '192'][$key] ?? '194C';
            $ch = $challans[$section . $m] ?? null;
            $due = TdsChallan::dueDate($m);

            return (object) ['period' => $m, 'section' => $section, 'amount' => round($g->sum('amt'), 2), 'parties' => $g->map(fn ($r) => (object) ['name' => \App\Models\JournalLine::partyLabel($r->party_type, $r->party_id),
                'pan' => $this->panOf($r->party_type, $r->party_id), 'amount' => round($r->amt, 2)])->values(),
                'due_date' => $due, 'challan' => $ch, 'overdue' => !$ch && $due->isPast(), 'late_months' => $ch && $ch->deposited_on->gt($due) ? (int) ceil($due->floatDiffInMonths($ch->deposited_on)) : 0];
        })->sortByDesc('period')->values();
    }

    private function panOf(?string $type, $id): ?string
    {
        return match ($type) {
            'vendor' => DB::table('vendors')->where('id', $id)->value('pan'),
            'supplier' => DB::table('inventory_vendors')->where('id', $id)->value('pan'),
            'employee' => DB::table('staff')->where('id', $id)->value('pan'),
            default => null,
        };
    }
}
