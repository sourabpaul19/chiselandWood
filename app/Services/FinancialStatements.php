<?php

namespace App\Services;

use App\Models\Account;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reports straight off the general ledger. $companies = null means consolidated (all entities);
 * otherwise an array of company ids (entity-wise). Balances are signed debit-positive internally.
 */
class FinancialStatements
{
    /** Financial year (April - March) containing $date. */
    public static function fy(?Carbon $date = null): array
    {
        $d = $date ?? today();
        $start = Carbon::create($d->month >= 4 ? $d->year : $d->year - 1, 4, 1)->startOfDay();

        return [$start, $start->copy()->addYear()->subDay()];
    }

    private function lines(?array $companies, ?int $projectId = null)
    {
        return DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->when($companies !== null, fn ($q) => $q->whereIn('e.company_id', $companies))
            ->when($projectId, fn ($q) => $q->where('l.project_id', $projectId));
    }

    /** Opening balances set on the chart (belong to the account's company). */
    private function openings(?array $companies): Collection
    {
        // memoised per request (Phase 8: dashboards call balances() once per project / period)
        return self::$memo['open:' . json_encode($companies)] ??= Account::query()->when($companies !== null, fn ($q) => $q->whereIn('company_id', $companies))
            ->pluck('opening_balance', 'id')->map(fn ($v) => (float) $v);
    }

    /** @var array<string, mixed> per-request cache of chart data */
    private static array $memo = [];

    public static function flush(): void { self::$memo = []; }

    private static function chart(): Collection
    {
        return self::$memo['chart'] ??= Account::orderBy('code')->get();
    }

    /**
     * Per account: opening (before $from), debit, credit in the period, closing. Income / expense openings
     * are not carried across financial years (they close into reserves).
     */
    public function balances(Carbon $from, Carbon $to, ?array $companies = null, ?int $projectId = null): Collection
    {
        $before = $this->lines($companies, $projectId)->where('e.entry_date', '<', $from->toDateString())->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(l.debit - l.credit) b')->pluck('b', 'account_id');
        $period = $this->lines($companies, $projectId)->whereBetween('e.entry_date', [$from->toDateString(), $to->toDateString()])->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(l.debit) d, SUM(l.credit) c')->get()->keyBy('account_id');
        $open = $projectId ? collect() : $this->openings($companies);
        [$fyStart] = self::fy($from);

        // Profit of earlier financial years rolls into reserves
        $priorPl = $projectId ? 0 : (float) $this->lines($companies)->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('a.type', ['income', 'expense'])
            ->where('e.entry_date', '<', $fyStart->toDateString())->sum(DB::raw('l.debit - l.credit'));

        // P&L accounts open with only this financial year's movements before $from - one grouped query (Phase 8; was one query per account)
        $plBefore = $from->gt($fyStart)
            ? $this->lines($companies, $projectId)->whereBetween('e.entry_date', [$fyStart->toDateString(), $from->copy()->subDay()->toDateString()])
                ->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.debit - l.credit) b')->pluck('b', 'account_id')
            : collect();

        return self::chart()->map(function (Account $a) use ($before, $period, $open, $plBefore, $priorPl) {
            $pl = in_array($a->type, ['income', 'expense'], true);
            $opening = $pl ? (float) ($plBefore[$a->id] ?? 0) : (float) ($open[$a->id] ?? 0) + (float) ($before[$a->id] ?? 0);
            if ($a->system_key === 'reserves') {
                $opening += $priorPl;
            }
            $d = (float) ($period[$a->id]->d ?? 0);
            $c = (float) ($period[$a->id]->c ?? 0);

            return (object) ['account' => $a, 'opening' => round($opening, 2), 'debit' => round($d, 2), 'credit' => round($c, 2), 'closing' => round($opening + $d - $c, 2)];
        });
    }

    public function trialBalance(Carbon $from, Carbon $to, ?array $companies = null): Collection
    {
        return $this->balances($from, $to, $companies)->filter(fn ($r) => $r->opening != 0 || $r->debit != 0 || $r->credit != 0)->values();
    }

    /** Income and expenses for the period, grouped; profit = income - expenses. */
    public function profitAndLoss(Carbon $from, Carbon $to, ?array $companies = null, ?int $projectId = null): array
    {
        $rows = $this->balances($from, $to, $companies, $projectId)->filter(fn ($r) => in_array($r->account->type, ['income', 'expense'], true));
        $amount = fn ($r) => $r->account->type === 'income' ? round($r->credit - $r->debit, 2) : round($r->debit - $r->credit, 2);
        $income = $rows->where('account.type', 'income')->map(fn ($r) => (object) ['account' => $r->account, 'amount' => $amount($r)])->filter(fn ($r) => $r->amount != 0)->values();
        $expense = $rows->where('account.type', 'expense')->map(fn ($r) => (object) ['account' => $r->account, 'amount' => $amount($r)])->filter(fn ($r) => $r->amount != 0)->values();
        $direct = $expense->filter(fn ($r) => $r->account->group === 'Direct costs')->sum('amount');
        $directIncome = $income->filter(fn ($r) => $r->account->group === 'Direct income')->sum('amount');

        return ['income' => $income, 'expense' => $expense, 'total_income' => $income->sum('amount'), 'total_expense' => $expense->sum('amount'),
            'gross_profit' => round($directIncome - $direct, 2), 'direct_income' => $directIncome, 'direct_cost' => $direct,
            'net_profit' => round($income->sum('amount') - $expense->sum('amount'), 2)];
    }

    /** Balance sheet as at $asOf: assets = liabilities + equity (+ profit of the current year). */
    public function balanceSheet(Carbon $asOf, ?array $companies = null): array
    {
        [$fyStart] = self::fy($asOf);
        $rows = $this->balances($fyStart, $asOf, $companies);
        $pick = fn ($type) => $rows->where('account.type', $type)->map(fn ($r) => (object) ['account' => $r->account,
            'amount' => $type === 'asset' ? $r->closing : -$r->closing])->filter(fn ($r) => abs($r->amount) >= 0.01)->values();
        $pl = $this->profitAndLoss($fyStart, $asOf, $companies)['net_profit'];
        $assets = $pick('asset');
        $liab = $pick('liability');
        $equity = $pick('equity');

        return ['assets' => $assets->groupBy('account.group'), 'liabilities' => $liab->groupBy('account.group'), 'equity' => $equity,
            'profit' => $pl, 'total_assets' => round($assets->sum('amount'), 2),
            'total_liabilities' => round($liab->sum('amount') + $equity->sum('amount') + $pl, 2)];
    }

    /** Account statement with running balance (optionally one party / project). */
    public function ledger(Account $a, Carbon $from, Carbon $to, ?array $companies = null, ?string $partyType = null, ?int $partyId = null, ?int $projectId = null): array
    {
        $base = fn () => $this->lines($companies, $projectId)->where('l.account_id', $a->id)
            ->when($partyType, fn ($q) => $q->where('l.party_type', $partyType)->where('l.party_id', $partyId));
        $opening = (float) $base()->where('e.entry_date', '<', $from->toDateString())->sum(DB::raw('l.debit - l.credit'));
        if (!$partyType && !$projectId) {
            $opening += (float) ($this->openings($companies)[$a->id] ?? 0);
        }
        $rows = $base()->whereBetween('e.entry_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('e.entry_date')->orderBy('e.id')
            ->get(['e.id as entry_id', 'e.entry_date', 'e.voucher_no', 'e.voucher_type', 'e.narration', 'l.id', 'l.debit', 'l.credit', 'l.party_type', 'l.party_id', 'l.project_id', 'l.note', 'l.cleared_on']);
        $run = $opening;
        foreach ($rows as $r) {
            $run += (float) $r->debit - (float) $r->credit;
            $r->balance = round($run, 2);
        }

        return ['opening' => round($opening, 2), 'rows' => $rows, 'closing' => round($run, 2), 'debit' => round($rows->sum('debit'), 2), 'credit' => round($rows->sum('credit'), 2)];
    }

    /** Output vs input GST by month - what is payable after input credit. */
    public function gstSummary(Carbon $from, Carbon $to, ?array $companies = null): Collection
    {
        $keys = ['output_cgst', 'output_sgst', 'output_igst', 'input_cgst', 'input_sgst', 'input_igst'];
        $ids = Account::whereIn('system_key', $keys)->pluck('system_key', 'id');
        $rows = $this->lines($companies)->whereIn('l.account_id', $ids->keys())->whereBetween('e.entry_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("DATE_FORMAT(e.entry_date, '%Y-%m') m, l.account_id, SUM(l.credit - l.debit) net")->groupBy('m', 'l.account_id')->get();

        return $rows->groupBy('m')->map(function ($g, $m) use ($ids) {
            $v = fn ($k) => (float) $g->first(fn ($r) => $ids[$r->account_id] === $k)?->net;
            $out = $v('output_cgst') + $v('output_sgst') + $v('output_igst');
            $in = -($v('input_cgst') + $v('input_sgst') + $v('input_igst'));

            return (object) ['month' => $m, 'output' => round($out, 2), 'input' => round($in, 2), 'net' => round($out - $in, 2),
                'cgst' => round($v('output_cgst') + $v('input_cgst'), 2), 'sgst' => round($v('output_sgst') + $v('input_sgst'), 2), 'igst' => round($v('output_igst') + $v('input_igst'), 2)];
        })->sortKeys()->values();
    }

    /** Current balance of every bank and cash account. */
    public function moneyBalances(?array $companies = null): Collection
    {
        $mv = $this->lines($companies)->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.debit - l.credit) b')->pluck('b', 'account_id');
        $open = $this->openings($companies);

        return Account::money()->map(fn ($a) => (object) ['account' => $a, 'balance' => round((float) ($open[$a->id] ?? 0) + (float) ($mv[$a->id] ?? 0), 2)]);
    }

    /** Signed balance of one system account (debit positive) up to a date. */
    public function balanceOf(string $key, ?Carbon $asOf = null, ?array $companies = null, ?int $projectId = null): float
    {
        $a = Account::key($key);

        return round((float) ($projectId ? 0 : ($this->openings($companies)[$a->id] ?? 0)) + (float) $this->lines($companies, $projectId)->where('l.account_id', $a->id)
            ->when($asOf, fn ($q) => $q->where('e.entry_date', '<=', $asOf->toDateString()))->sum(DB::raw('l.debit - l.credit')), 2);
    }
}
