<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Project;
use App\Models\Setting;
use App\Services\AccountingService;
use App\Services\FinancialStatements;
use App\Support\CompanyContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** General ledger screens (blueprint §42-46): chart, ledgers, day book, journals, trial balance, P&L, balance sheet, bank book & reconciliation. */
class AccountingController extends Controller
{
    public function __construct(private FinancialStatements $fs, private AccountingService $acc) {}

    /** Period from the request, default: this financial year to date. */
    private function period(Request $r): array
    {
        [$fyStart] = FinancialStatements::fy();
        $from = $r->filled('from') ? Carbon::parse($r->from)->startOfDay() : $fyStart;
        $to = $r->filled('to') ? Carbon::parse($r->to)->startOfDay() : today();

        return [$from, $to->lt($from) ? $from->copy() : $to];
    }

    /** Company scope: the header switcher, or ?company=all for consolidated. */
    private function companies(Request $r): ?array
    {
        if ($r->input('company') === 'all') {
            return null;
        }
        if ($r->filled('company')) {
            return [(int) $r->company];
        }
        $id = CompanyContext::filterId();

        return $id ? [$id] : null;
    }

    private function common(Request $r): array
    {
        [$from, $to] = $this->period($r);

        return ['from' => $from, 'to' => $to, 'companies' => DB::table('companies')->whereNull('deleted_at')->orderBy('id')->get(['id', 'code', 'legal_name', 'trade_name']),
            'companyScope' => $this->companies($r)];
    }

    /* ============================== Chart of accounts ============================== */

    public function chart(Request $r)
    {
        [$fyStart] = FinancialStatements::fy();
        $bal = $this->fs->balances($fyStart, today(), $this->companies($r))->keyBy(fn ($x) => $x->account->id);

        return view('admin.accounting.chart', $this->common($r) + ['accounts' => Account::orderBy('code')->get()->groupBy('type'), 'bal' => $bal]);
    }

    public function storeAccount(Request $r)
    {
        $d = $this->accountData($r);
        Account::create($d);

        return back()->with('success', 'Account ' . $d['code'] . ' · ' . $d['name'] . ' added.');
    }

    public function updateAccount(Request $r, Account $account)
    {
        if ($account->system_key) {
            $r->merge(["type" => $account->type]);
        }
        $d = $this->accountData($r, $account);
        if ($account->system_key) {   // posting accounts keep their type
            unset($d['type']);
        }
        $account->update($d);

        return back()->with('success', $account->label() . ' updated.');
    }

    private function accountData(Request $r, ?Account $a = null): array
    {
        $d = $r->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('accounts')->ignore($a?->id)], 'name' => 'required|string|max:255',
            'type' => ['required', Rule::in(array_keys(Account::TYPES))], 'group' => 'required|string|max:60', 'is_bank' => 'nullable|boolean', 'is_cash' => 'nullable|boolean',
            'bank_name' => 'nullable|string|max:120', 'account_last4' => 'nullable|digits:4', 'ifsc' => 'nullable|string|max:15',
            'opening_balance' => 'nullable|numeric', 'opening_side' => 'nullable|in:dr,cr', 'status' => 'nullable|in:active,inactive',
        ]);
        $d['opening_balance'] = abs((float) ($d['opening_balance'] ?? 0)) * (($d['opening_side'] ?? 'dr') === 'cr' ? -1 : 1);
        $d['opening_date'] = FinancialStatements::fy()[0];
        $d['company_id'] = CompanyContext::id();
        $d['is_bank'] = $r->boolean('is_bank');
        $d['is_cash'] = $r->boolean('is_cash');
        unset($d['opening_side']);

        return $d;
    }

    /* ============================== Ledger & day book ============================== */

    public function ledger(Request $r)
    {
        $c = $this->common($r);
        $account = Account::find($r->account) ?? Account::key('bank');
        $data = $this->fs->ledger($account, $c['from'], $c['to'], $c['companyScope'], $r->party_type ?: null, $r->filled('party_id') ? (int) $r->party_id : null,
            $r->filled('project') ? (int) $r->project : null);

        return view('admin.accounting.ledger', $c + ['account' => $account, 'data' => $data, 'accounts' => Account::orderBy('code')->get(),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'parties' => DB::table('journal_lines')->where('account_id', $account->id)->whereNotNull('party_type')->select('party_type', 'party_id')->distinct()->get()
                ->map(fn ($p) => (object) ['type' => $p->party_type, 'id' => $p->party_id, 'name' => JournalLine::partyLabel($p->party_type, $p->party_id)])->sortBy('name')]);
    }

    public function daybook(Request $r)
    {
        $c = $this->common($r);
        $q = JournalEntry::withoutGlobalScope('company')->with(['lines.account', 'project'])
            ->when($c['companyScope'] !== null, fn ($w) => $w->whereIn('company_id', $c['companyScope']))
            ->whereBetween('entry_date', [$c['from']->toDateString(), $c['to']->toDateString()])
            ->when($r->filled('type'), fn ($w) => $w->where('voucher_type', $r->type))
            ->when($r->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('voucher_no', 'like', '%' . $r->q . '%')->orWhere('narration', 'like', '%' . $r->q . '%')))
            ->orderByDesc('entry_date')->orderByDesc('id');

        return view('admin.accounting.daybook', $c + ['entries' => $q->paginate(30)->withQueryString(),
            'totals' => (clone $q)->reorder()->selectRaw('voucher_type, COUNT(*) n, SUM(amount) a')->groupBy('voucher_type')->get()->keyBy('voucher_type')]);
    }

    public function showEntry(JournalEntry $journal)
    {
        return view('admin.accounting.entry', ['e' => $journal->load(['lines.account', 'lines.project', 'project', 'creator'])]);
    }

    public function createJournal(Request $r)
    {
        return view('admin.accounting.journal-form', ['accounts' => Account::where('status', 'active')->orderBy('code')->get(),
            'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name']), 'type' => $r->input('type', 'journal')]);
    }

    public function storeJournal(Request $r)
    {
        $d = $r->validate([
            'voucher_type' => 'required|in:journal,contra', 'entry_date' => 'required|date|before_or_equal:today', 'narration' => 'required|string|max:500',
            'project_id' => 'nullable|exists:projects,id', 'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'nullable|exists:accounts,id', 'lines.*.debit' => 'nullable|numeric|min:0', 'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.note' => 'nullable|string|max:255',
        ]);
        $lines = collect($d['lines'])->filter(fn ($l) => !empty($l['account_id']) && ((float) ($l['debit'] ?? 0) > 0 || (float) ($l['credit'] ?? 0) > 0))->values()->all();
        if ($d['voucher_type'] === 'contra') {
            $money = Account::money()->pluck('id')->all();
            abort_if(collect($lines)->contains(fn ($l) => !in_array((int) $l['account_id'], $money, true)), 422, 'A contra voucher moves money between bank and cash accounts only.');
        }
        $e = $this->acc->manual($d['voucher_type'], $d['entry_date'], $d['narration'], $lines, CompanyContext::id(), $d['project_id'] ?? null);

        return redirect()->route('admin.journals.show', $e)->with('success', $e->voucher_no . ' posted.');
    }

    public function destroyJournal(JournalEntry $journal)
    {
        abort_unless($journal->is_manual, 422, 'Entries made from documents change with the document - edit or cancel the document instead.');
        $this->acc->remove($journal);   // checks the lock date
        $journal->delete();

        return redirect()->route('admin.journals.index')->with('success', $journal->voucher_no . ' deleted.');
    }

    /* ============================== Statements ============================== */

    public function trialBalance(Request $r)
    {
        $c = $this->common($r);

        return view('admin.accounting.trial-balance', $c + ['rows' => $this->fs->trialBalance($c['from'], $c['to'], $c['companyScope'])]);
    }

    /** P&L: one entity, or every entity side by side with the consolidated total. */
    public function profitLoss(Request $r)
    {
        $c = $this->common($r);
        $cols = [];
        if ($r->input('view') === 'entities') {
            foreach ($c['companies'] as $co) {
                $cols[$co->code] = $this->fs->profitAndLoss($c['from'], $c['to'], [$co->id]);
            }
            $cols['Consolidated'] = $this->fs->profitAndLoss($c['from'], $c['to'], null);
        } else {
            $cols[$c['companyScope'] === null ? 'Consolidated' : ($c['companies']->firstWhere('id', $c['companyScope'][0])?->code ?? 'Company')] = $this->fs->profitAndLoss($c['from'], $c['to'], $c['companyScope']);
        }
        $accounts = collect($cols)->flatMap(fn ($p) => $p['income']->concat($p['expense'])->pluck('account'))->unique('id')->sortBy('code');
        $months = collect();
        for ($m = $c['from']->copy()->startOfMonth(); $m->lte($c['to']); $m->addMonth()) {
            $p = $this->fs->profitAndLoss($m->copy()->max($c['from']), $m->copy()->endOfMonth()->min($c['to']), $c['companyScope']);
            $months->push((object) ['label' => $m->format('M y'), 'income' => $p['total_income'], 'expense' => $p['total_expense'], 'profit' => $p['net_profit']]);
        }

        return view('admin.accounting.profit-loss', $c + ['cols' => $cols, 'accounts' => $accounts, 'months' => $months]);
    }

    public function balanceSheet(Request $r)
    {
        $c = $this->common($r);

        return view('admin.accounting.balance-sheet', $c + ['bs' => $this->fs->balanceSheet($c['to'], $c['companyScope'])]);
    }

    /* ============================== Bank book & reconciliation ============================== */

    public function bankBook(Request $r)
    {
        $c = $this->common($r);
        $banks = Account::money();
        $account = $banks->firstWhere('id', (int) $r->account) ?? $banks->first();
        $data = $this->fs->ledger($account, $c['from'], $c['to'], $c['companyScope']);
        $uncleared = $data['rows']->whereNull('cleared_on');
        $bookBal = $this->fs->balanceOf($account->system_key ?? '', null, $c['companyScope']);

        return view('admin.accounting.bank-book', $c + ['banks' => $banks, 'account' => $account, 'data' => $data,
            'balances' => $this->fs->moneyBalances($c['companyScope']),
            'reco' => ['uncleared_in' => $uncleared->sum('debit'), 'uncleared_out' => $uncleared->sum('credit')]]);
    }

    public function reconcile(Request $r)
    {
        $d = $r->validate(['lines' => 'required|array', 'lines.*' => 'integer|exists:journal_lines,id', 'cleared_on' => 'nullable|date|before_or_equal:today', 'action' => 'required|in:clear,unclear']);
        $n = JournalLine::whereIn('id', $d['lines'])->whereHas('account', fn ($q) => $q->where('is_bank', true))
            ->update(['cleared_on' => $d['action'] === 'clear' ? ($d['cleared_on'] ?? today()) : null]);

        return back()->with('success', $n . ' line' . ($n === 1 ? '' : 's') . ($d['action'] === 'clear' ? ' matched with the bank statement.' : ' marked uncleared.'));
    }

    /* ============================== Period lock ============================== */

    public function lock(Request $r)
    {
        $d = $r->validate(['books_locked_until' => 'nullable|date|before_or_equal:today']);
        Setting::set('books_locked_until', $d['books_locked_until'] ?? null, 'accounts');

        return back()->with('success', $d['books_locked_until'] ? 'Books locked up to ' . Carbon::parse($d['books_locked_until'])->format('d M Y') . ' - entries on or before it cannot change.' : 'Books unlocked.');
    }
}
