<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BillingMilestone;
use App\Models\Contract;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\RaBill;
use App\Models\ServiceInvoice;
use App\Models\SubcontractPayment;
use App\Models\TdsChallan;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The general ledger is fed from the transactions (blueprint §42). Each source document owns at most one journal entry:
 * when the document changes it is re-posted, when it stops being postable (draft, cancelled, rejected, deleted) its entry goes.
 *
 *   tax invoice      Dr debtors / Cr revenue (or client advances) + output GST; RA invoices also Dr client advances (recovery) and retention receivable
 *   client receipt   Dr bank + TDS receivable / Cr debtors
 *   credit note      Dr revenue + output GST / Cr debtors
 *   supplier bill    Dr material cost + input GST / Cr creditors + TDS 194Q
 *   supplier payment Dr creditors / Cr bank
 *   subcontract RA   Dr subcontract cost + input GST / Cr subcontractor + retention payable + TDS 194C + advance recovered + recoveries
 *   subcontract pay  Dr subcontractor (or advances to subcontractors) / Cr bank
 *   expense          Dr site or office expense / Cr cash or bank
 *   TDS challan      Dr TDS payable (+ interest expense) / Cr bank
 */
class AccountingService
{
    public static bool $enabled = true;

    /** Only the rebuild (a repair tool run from the console) may re-post inside a locked period. */
    public static bool $ignoreLock = false;

    public const PREFIX = ['sales' => 'SAL', 'receipt' => 'RCT', 'purchase' => 'PUR', 'payment' => 'PAY', 'journal' => 'JV', 'contra' => 'CTR',
        'expense' => 'EXP', 'credit_note' => 'CRN', 'subcontract' => 'SUB'];

    /** Post (or re-post / remove) the entry for a document. */
    public function sync($doc): ?JournalEntry
    {
        if (!self::$enabled) {
            return null;
        }
        $built = $this->build($doc);
        $existing = JournalEntry::withoutGlobalScope('company')->where('source_type', get_class($doc))->where('source_id', $doc->getKey())->first();

        return DB::transaction(function () use ($doc, $built, $existing) {
            if ($existing) {
                $this->guardLock($existing->entry_date, 'change ' . $existing->voucher_no);
            }
            if (!$built) {
                $existing?->delete();

                return null;
            }
            [$head, $lines] = $built;
            $this->guardLock($head['entry_date'], 'post ' . class_basename($doc));
            $lines = $this->clean($lines);
            if (!$lines) {
                $existing?->delete();

                return null;
            }
            $dr = round(array_sum(array_column($lines, 'debit')), 2);
            $cr = round(array_sum(array_column($lines, 'credit')), 2);
            if (abs($dr - $cr) > 0.01) {
                throw new \RuntimeException(class_basename($doc) . " #{$doc->getKey()} does not balance: Dr $dr / Cr $cr");
            }
            $head['company_id'] ??= DB::table('companies')->where('is_default', true)->value('id');
            if ($existing) {
                $existing->lines()->delete();
                $existing->update($head + ['amount' => $dr]);
                $entry = $existing;
            } else {
                $entry = JournalEntry::create($head + ['amount' => $dr, 'source_type' => get_class($doc), 'source_id' => $doc->getKey(),
                    'voucher_no' => $this->nextNo($head['voucher_type'], $head['company_id'], $head['entry_date']), 'created_by' => auth()->id()]);
            }
            $entry->lines()->createMany($lines);

            return $entry;
        });
    }

    public function remove($doc): void
    {
        $e = JournalEntry::withoutGlobalScope('company')->where('source_type', get_class($doc))->where('source_id', $doc->getKey())->first();
        if ($e) {
            $this->guardLock($e->entry_date, 'delete ' . $e->voucher_no);
            $e->delete();
        }
    }

    /** Manual journal / contra voucher. $lines: [[account_id, debit, credit, project_id?, note?], ...] */
    public function manual(string $type, string $date, string $narration, array $lines, ?int $companyId = null, ?int $projectId = null): JournalEntry
    {
        $this->guardLock(Carbon::parse($date), 'post a journal');
        $rows = $this->clean(array_map(fn ($l) => ['account_id' => $l['account_id'], 'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0),
            'project_id' => $l['project_id'] ?? $projectId, 'note' => $l['note'] ?? null, 'party_type' => $l['party_type'] ?? null, 'party_id' => $l['party_id'] ?? null], $lines));
        $dr = round(array_sum(array_column($rows, 'debit')), 2);
        $cr = round(array_sum(array_column($rows, 'credit')), 2);
        if (count($rows) < 2 || abs($dr - $cr) > 0.01 || $dr <= 0) {
            throw ValidationException::withMessages(['lines' => "Debits (" . inr($dr) . ") must equal credits (" . inr($cr) . ") and use at least two accounts."]);
        }
        $companyId ??= DB::table('companies')->where('is_default', true)->value('id');

        return DB::transaction(function () use ($type, $date, $narration, $rows, $companyId, $projectId, $dr) {
            $e = JournalEntry::create(['company_id' => $companyId, 'voucher_no' => $this->nextNo($type, $companyId, Carbon::parse($date)), 'voucher_type' => $type,
                'entry_date' => $date, 'narration' => $narration, 'project_id' => $projectId, 'amount' => $dr, 'is_manual' => true, 'created_by' => auth()->id()]);
            $e->lines()->createMany($rows);

            return $e;
        });
    }

    /** Re-post every document (used after setup and by `php artisan ledger:rebuild`). */
    public function rebuild(?callable $progress = null): array
    {
        $count = [];
        self::$ignoreLock = true;
        $sources = [ServiceInvoice::class, Invoice::class, CreditNote::class, Payment::class, VendorBill::class, VendorPayment::class, RaBill::class,
            SubcontractPayment::class, Expense::class, TdsChallan::class, \App\Models\PayrollRun::class, \App\Models\SalaryAdvance::class, \App\Models\StatutoryPayment::class, \App\Models\Asset::class, \App\Models\DepreciationRun::class, \App\Models\RetailOrder::class, \App\Models\RetailPayment::class,
            \App\Models\RetailReturn::class, \App\Models\PartnerPayout::class, \App\Models\StockLedger::class];
        foreach ($sources as $cls) {
            $q = method_exists($cls, 'bootBelongsToCompany') || in_array(\App\Models\Concerns\BelongsToCompany::class, class_uses_recursive($cls), true)
                ? $cls::withoutGlobalScope('company') : $cls::query();
            $n = 0;
            $q->orderBy('id')->each(function ($doc) use (&$n) {
                if ($this->sync($doc)) {
                    $n++;
                }
            });
            $count[class_basename($cls)] = $n;
            $progress && $progress(class_basename($cls), $n);
        }
        foreach (Contract::where('retention_released', '>', 0)->get() as $c) {
            $this->postRetentionRelease($c);
        }
        foreach (\App\Models\PayrollRun::withoutGlobalScope('company')->where('status', 'paid')->get() as $run) {
            $this->postPayrollPayment($run);
        }
        foreach (\App\Models\Asset::withoutGlobalScope('company')->where('status', 'disposed')->get() as $asset) {
            $this->postAssetDisposal($asset, $asset->bank_account_id);
        }
        self::$ignoreLock = false;

        return $count;
    }

    /* ============================================================ builders */

    private function build($doc): ?array
    {
        return match (true) {
            $doc instanceof ServiceInvoice, $doc instanceof Invoice => $this->invoice($doc),
            $doc instanceof Payment => $this->receipt($doc),
            $doc instanceof CreditNote => $this->creditNote($doc),
            $doc instanceof VendorBill => $this->supplierBill($doc),
            $doc instanceof VendorPayment => $this->supplierPayment($doc),
            $doc instanceof RaBill => $this->subcontractBill($doc),
            $doc instanceof SubcontractPayment => $this->subcontractPayment($doc),
            $doc instanceof Expense => $this->expense($doc),
            $doc instanceof TdsChallan => $this->challan($doc),
            $doc instanceof \App\Models\PayrollRun => $this->payroll($doc),
            $doc instanceof \App\Models\SalaryAdvance => $this->staffAdvance($doc),
            $doc instanceof \App\Models\StatutoryPayment => $this->statutory($doc),
            $doc instanceof \App\Models\Asset => $this->assetPurchase($doc),
            $doc instanceof \App\Models\DepreciationRun => $this->depreciationRun($doc),
            $doc instanceof \App\Models\RetailOrder => $this->retailSale($doc),
            $doc instanceof \App\Models\RetailPayment => $this->retailReceipt($doc),
            $doc instanceof \App\Models\RetailReturn => $this->retailReturn($doc),
            $doc instanceof \App\Models\PartnerPayout => $this->partnerPayout($doc),
            $doc instanceof \App\Models\StockLedger => $this->stockMovement($doc),
            default => null,
        };
    }

    private function invoice($inv): ?array
    {
        if (!$inv->is_final || $inv->status === 'cancelled' || (float) $inv->grand_total <= 0) {
            return null;
        }
        $isService = $inv instanceof ServiceInvoice;
        $party = ['party_type' => 'client', 'party_id' => $inv->client_id, 'project_id' => $inv->project_id];
        $gst = ['output_cgst' => (float) $inv->cgst, 'output_sgst' => (float) $inv->sgst, 'output_igst' => (float) $inv->igst];
        $net = round((float) $inv->grand_total - array_sum($gst), 2);
        $adv = $isService ? (float) $inv->advance_adjusted : 0;
        // retention as originally held on the RA bill - a later release has its own dated journal
        $ret = $isService ? (float) (\App\Models\ClientRaBill::where('service_invoice_id', $inv->id)->value('retention_amount') ?? $inv->retention_held) : 0;
        $isAdvanceBill = $isService && BillingMilestone::where('invoice_type', 'service')->where('invoice_id', $inv->id)->where('is_advance', true)->exists();
        $incomeKey = $isAdvanceBill ? 'client_advance' : ($isService ? 'revenue_contract' : 'revenue_goods');

        $lines = [
            $this->dr('debtors', (float) $inv->grand_total - $adv - $ret, $party),
            $this->dr('client_advance', $adv, $party + ['note' => 'Advance recovered']),
            $this->dr('retention_receivable', $ret, $party + ['note' => 'Retention held by client']),
            $this->cr($incomeKey, $net, ['project_id' => $inv->project_id]),
        ];
        foreach ($gst as $k => $v) {
            $lines[] = $this->cr($k, $v, ['project_id' => $inv->project_id]);
        }

        return [['voucher_type' => 'sales', 'entry_date' => $this->date($inv->invoice_date), 'company_id' => $inv->company_id, 'project_id' => $inv->project_id,
            'narration' => ($isAdvanceBill ? 'Advance invoice ' : 'Invoice ') . $inv->invoice_no . ' · ' . ($inv->client?->user?->name ?? '')], $lines];
    }

    private function receipt(Payment $p): ?array
    {
        $inv = $p->service_invoice_id ? ServiceInvoice::withoutGlobalScope('company')->find($p->service_invoice_id) : Invoice::withoutGlobalScope('company')->find($p->invoice_id);
        if (!$inv || ((float) $p->amount + (float) $p->tds_amount) <= 0) {
            return null;
        }
        $party = ['party_type' => 'client', 'party_id' => $inv->client_id, 'project_id' => $inv->project_id];

        return [['voucher_type' => 'receipt', 'entry_date' => $this->date($p->payment_date), 'company_id' => $p->company_id ?? $inv->company_id, 'project_id' => $inv->project_id,
            'narration' => 'Receipt ' . ($p->receipt_no ?? '') . ' against ' . $inv->invoice_no . ($p->reference ? ' · ' . $p->reference : '')], [
            $this->drAcc($this->moneyAccount($p->bank_account_id, $p->payment_method), (float) $p->amount, ['project_id' => $inv->project_id]),
            $this->dr('tds_receivable', (float) $p->tds_amount, $party + ['note' => 'TDS deducted by client']),
            $this->cr('debtors', (float) $p->amount + (float) $p->tds_amount, $party),
        ]];
    }

    private function creditNote(CreditNote $c): ?array
    {
        if ($c->status !== 'active' || (float) $c->grand_total <= 0) {
            return null;
        }
        $inv = Invoice::withoutGlobalScope('company')->find($c->invoice_id);
        $party = ['party_type' => 'client', 'party_id' => $c->client_id, 'project_id' => $inv?->project_id];
        $gst = ['output_cgst' => (float) $c->cgst, 'output_sgst' => (float) $c->sgst, 'output_igst' => (float) $c->igst];
        $lines = [$this->dr('revenue_goods', (float) $c->grand_total - array_sum($gst), ['project_id' => $inv?->project_id])];
        foreach ($gst as $k => $v) {
            $lines[] = $this->dr($k, $v);
        }
        $lines[] = $this->cr('debtors', (float) $c->grand_total, $party);

        return [['voucher_type' => 'credit_note', 'entry_date' => $this->date($c->credit_date), 'company_id' => $c->company_id, 'project_id' => $inv?->project_id,
            'narration' => 'Credit note ' . $c->credit_note_no . ($c->reason ? ' · ' . $c->reason : '')], $lines];
    }

    private function supplierBill(VendorBill $b): ?array
    {
        if (!in_array($b->status, ['approved', 'partially_paid', 'paid'], true)) {
            return null;
        }
        $party = ['party_type' => 'supplier', 'party_id' => $b->inventory_vendor_id, 'project_id' => $b->project_id];
        $cost = (float) $b->taxable_amount + (float) $b->freight;
        $gstTotal = (float) $b->cgst + (float) $b->sgst + (float) $b->igst;
        // Perpetual inventory (Phase 8): the part of the bill for goods already received into stock clears "Goods received, not invoiced";
        // only the rest (services, freight, price differences) is charged straight to material cost.
        $grni = min($cost, $this->grniOpenFor($b));

        return [['voucher_type' => 'purchase', 'entry_date' => $this->date($b->vendor_invoice_date ?? $b->created_at), 'company_id' => $b->company_id, 'project_id' => $b->project_id,
            'narration' => 'Supplier bill ' . $b->bill_no . ' · ' . ($b->vendor?->user?->name ?? '') . ($b->vendor_invoice_no ? ' (their ' . $b->vendor_invoice_no . ')' : '')], [
            $this->dr('grni', $grni, ['party_type' => 'supplier', 'party_id' => $b->inventory_vendor_id, 'note' => 'Stock received on the PO']),
            $this->dr('material_cost', $cost - $grni, ['project_id' => $b->project_id, 'wbs_id' => $b->purchase_order_id ? \App\Models\PurchaseOrder::withoutGlobalScope('company')->whereKey($b->purchase_order_id)->value('wbs_id') : null]),
            $this->dr('input_cgst', (float) $b->cgst), $this->dr('input_sgst', (float) $b->sgst), $this->dr('input_igst', (float) $b->igst),
            $this->cr('creditors', $cost + $gstTotal - (float) $b->tds_amount, $party),
            $this->cr('tds_194q', (float) $b->tds_amount, $party + ['note' => 'TDS 194Q']),
        ]];
    }

    private function supplierPayment(VendorPayment $p): ?array
    {
        if ((float) $p->amount <= 0) {
            return null;
        }

        return [['voucher_type' => 'payment', 'entry_date' => $this->date($p->payment_date), 'company_id' => $p->company_id,
            'narration' => 'Payment ' . $p->payment_no . ' · ' . ($p->vendor?->user?->name ?? '') . ' · ' . $p->mode . ' ' . $p->reference], [
            $this->dr('creditors', (float) $p->amount, ['party_type' => 'supplier', 'party_id' => $p->inventory_vendor_id]),
            $this->crAcc($this->moneyAccount($p->bank_account_id, $p->mode), (float) $p->amount),
        ]];
    }

    private function subcontractBill(RaBill $b): ?array
    {
        if (!in_array($b->status, ['accounts_verified', 'partially_paid', 'paid'], true)) {
            return null;
        }
        $wo = $b->workOrder()->withoutGlobalScope('company')->first();
        $party = ['party_type' => 'vendor', 'party_id' => $wo->vendor_id, 'project_id' => $wo->project_id, 'wbs_id' => $wo->wbs_id];
        $intra = gst_type_for(optional($wo->vendor)->vendor_state ?: 'WB') === 'cgst_sgst';
        $gst = (float) $b->gst_amount;

        return [['voucher_type' => 'subcontract', 'entry_date' => $this->date($b->accounts_at ?? $b->period_to), 'company_id' => $b->company_id ?? $wo->company_id, 'project_id' => $wo->project_id,
            'narration' => 'Subcontract bill ' . $b->ra_no . ' · ' . ($wo->vendor?->displayName() ?? '')], [
            $this->dr('subcontract_cost', (float) $b->gross_amount, ['project_id' => $wo->project_id, 'wbs_id' => $wo->wbs_id]),
            $this->dr('input_cgst', $intra ? round($gst / 2, 2) : 0), $this->dr('input_sgst', $intra ? $gst - round($gst / 2, 2) : 0), $this->dr('input_igst', $intra ? 0 : $gst),
            $this->cr('subcontract_payable', (float) $b->net_payable, $party),
            $this->cr('retention_payable', (float) $b->retention_amount, $party),
            $this->cr('tds_194c', (float) $b->tds_amount, $party + ['note' => 'TDS 194C']),
            $this->cr('subcontract_advance', (float) $b->advance_recovery, $party + ['note' => 'Advance recovered']),
            $this->cr('recoveries', (float) $b->other_deductions, $party + ['note' => $b->deduction_note]),
        ]];
    }

    private function subcontractPayment(SubcontractPayment $p): ?array
    {
        $wo = $p->work_order_id ? \App\Models\WorkOrder::withoutGlobalScope('company')->find($p->work_order_id) : RaBill::find($p->ra_bill_id)?->workOrder()->withoutGlobalScope('company')->first();
        if (!$wo || (float) $p->amount <= 0) {
            return null;
        }
        $party = ['party_type' => 'vendor', 'party_id' => $wo->vendor_id, 'project_id' => $wo->project_id];
        $isAdvance = !$p->ra_bill_id;

        return [['voucher_type' => 'payment', 'entry_date' => $this->date($p->payment_date), 'company_id' => $wo->company_id, 'project_id' => $wo->project_id,
            'narration' => ($isAdvance ? 'Advance on ' . $wo->wo_no : 'Payment for ' . RaBill::find($p->ra_bill_id)?->ra_no) . ' · ' . ($wo->vendor?->displayName() ?? '') . ' · ' . $p->mode . ' ' . $p->reference], [
            $this->dr($isAdvance ? 'subcontract_advance' : 'subcontract_payable', (float) $p->amount, $party),
            $this->crAcc($this->moneyAccount($p->bank_account_id, $p->mode), (float) $p->amount, ['project_id' => $wo->project_id]),
        ]];
    }

    private function expense(Expense $e): ?array
    {
        if ($e->approval_status !== 'approved' || (float) $e->amount <= 0) {
            return null;
        }

        return [['voucher_type' => 'expense', 'entry_date' => $this->date($e->expense_date), 'company_id' => $e->company_id, 'project_id' => $e->project_id,
            'narration' => 'Expense ' . $e->expense_number . ' · ' . ($e->category?->name ?? '') . ($e->note ? ' · ' . \Illuminate\Support\Str::limit($e->note, 80) : '')], [
            $this->dr($e->project_id ? 'site_expense' : (preg_match('/salar|wage/i', (string) $e->category?->name) ? 'salaries' : 'admin_expense'),
                (float) $e->amount, ['project_id' => $e->project_id, 'wbs_id' => $e->wbs_id]),
            $this->crAcc($this->moneyAccount($e->bank_account_id, $e->payment_method), (float) $e->amount, ['project_id' => $e->project_id]),
        ]];
    }

    private function challan(TdsChallan $c): ?array
    {
        return [['voucher_type' => 'payment', 'entry_date' => $this->date($c->deposited_on), 'company_id' => $c->company_id,
            'narration' => 'TDS ' . $c->section . ' for ' . Carbon::parse($c->period . '-01')->format('M Y') . ' · challan ' . $c->challan_no . ' · BSR ' . $c->bsr_code], [
            $this->dr(TdsChallan::ACCOUNTS[$c->section] ?? 'tds_194c', (float) $c->amount),
            $this->dr('admin_expense', (float) $c->interest, ['note' => 'Interest on late TDS']),
            $this->crAcc($this->moneyAccount($c->bank_account_id, 'NEFT'), (float) $c->amount + (float) $c->interest),
        ]];
    }

    /* ------------------------------------------------------------ payroll (Phase 6) */

    /**
     * Salary journal for an approved month: Dr salaries, incentives & bonus, employer PF/ESI, reimbursements (to the project where claimed)
     * / Cr salaries payable (per employee), PF, ESI and PT payable, TDS 192, salary advances recovered.
     */
    private function payroll(\App\Models\PayrollRun $run): ?array
    {
        if (!in_array($run->status, ['approved', 'paid'], true)) {
            return null;
        }
        $slips = $run->payslips()->with('staff.user')->get();
        $fixed = $slips->sum(fn ($p) => (float) $p->basic + (float) $p->hra + (float) $p->conveyance + (float) $p->special_allowance + (float) $p->other_allowance);
        $lines = [
            $this->dr('salaries', $fixed),
            $this->dr('incentive_expense', $slips->sum(fn ($p) => (float) $p->bonus + (float) $p->incentive)),
            $this->dr('employer_contribution', $slips->sum(fn ($p) => (float) $p->pf_employer + (float) $p->esi_employer)),
        ];
        foreach ($slips->flatMap(fn ($p) => $p->workings['reimbursements'] ?? [])->groupBy(fn ($r) => (int) ($r['project_id'] ?? 0)) as $pid => $rs) {
            $lines[] = $pid ? $this->dr('site_expense', $rs->sum('amount'), ['project_id' => $pid, 'note' => 'Staff reimbursements'])
                : $this->dr('staff_reimbursement', $rs->sum('amount'));
        }
        foreach ($slips as $p) {
            $party = ['party_type' => 'employee', 'party_id' => $p->staff_id];
            $lines[] = $this->cr('salary_payable', (float) $p->net_pay, $party);
            $lines[] = $this->cr('tds_192', (float) $p->tds, $party + ['note' => 'TDS 192']);
            $lines[] = $this->cr('staff_advance', (float) $p->advance_recovery, $party + ['note' => 'Advance recovered']);
            $lines[] = $this->cr('other_income', (float) $p->other_deduction, $party + ['note' => $p->other_deduction_note]);
        }
        $lines[] = $this->cr('pf_payable', $slips->sum(fn ($p) => (float) $p->pf_employee + (float) $p->pf_employer));
        $lines[] = $this->cr('esi_payable', $slips->sum(fn ($p) => (float) $p->esi_employee + (float) $p->esi_employer));
        $lines[] = $this->cr('pt_payable', $slips->sum('professional_tax'));

        return [['voucher_type' => 'journal', 'entry_date' => $run->monthStart()->endOfMonth()->startOfDay(), 'company_id' => $run->company_id,
            'narration' => 'Payroll ' . $run->label() . ' · ' . $slips->count() . ' employees'], $lines];
    }

    /** Net salaries paid from the bank: Dr salaries payable (per employee) / Cr bank. */
    public function postPayrollPayment(\App\Models\PayrollRun $run): ?JournalEntry
    {
        JournalEntry::withoutGlobalScope('company')->where('source_type', 'payroll_payment')->where('source_id', $run->id)->first()?->delete();
        if ($run->status !== 'paid' || !$run->paid_on) {
            return null;
        }
        $this->guardLock($run->paid_on, 'post the salary payment');
        $lines = [];
        foreach ($run->payslips()->get() as $p) {
            $lines[] = $this->dr('salary_payable', (float) $p->net_pay, ['party_type' => 'employee', 'party_id' => $p->staff_id]);
        }
        $total = round(array_sum(array_column($lines, 'debit')), 2);
        $lines[] = $this->crAcc($this->moneyAccount($run->bank_account_id, 'NEFT'), $total);
        $e = JournalEntry::create(['company_id' => $run->company_id, 'voucher_no' => $this->nextNo('payment', $run->company_id, $run->paid_on), 'voucher_type' => 'payment',
            'entry_date' => $run->paid_on, 'source_type' => 'payroll_payment', 'source_id' => $run->id, 'amount' => $total, 'created_by' => auth()->id(),
            'narration' => 'Salaries for ' . $run->label() . ' paid' . ($run->payment_reference ? ' · ' . $run->payment_reference : '')]);
        $e->lines()->createMany($this->clean($lines));

        return $e;
    }

    private function staffAdvance(\App\Models\SalaryAdvance $a): ?array
    {
        if (!in_array($a->status, ['paid', 'recovered'], true) || !$a->paid_on) {
            return null;
        }

        return [['voucher_type' => 'payment', 'entry_date' => $this->date($a->paid_on), 'company_id' => $a->staff?->company_id,
            'narration' => 'Salary advance to ' . ($a->staff?->name() ?? '') . ' · ' . $a->mode . ' ' . $a->reference], [
            $this->dr('staff_advance', (float) $a->amount, ['party_type' => 'employee', 'party_id' => $a->staff_id]),
            $this->crAcc($this->moneyAccount($a->bank_account_id, $a->mode), (float) $a->amount),
        ]];
    }

    private function statutory(\App\Models\StatutoryPayment $p): ?array
    {
        return [['voucher_type' => 'payment', 'entry_date' => $this->date($p->paid_on), 'company_id' => $p->company_id,
            'narration' => (\App\Models\StatutoryPayment::KINDS[$p->kind] ?? $p->kind) . ' for ' . Carbon::parse($p->period . '-01')->format('M Y') . ' · ' . $p->reference], [
            $this->dr(\App\Models\StatutoryPayment::ACCOUNTS[$p->kind], (float) $p->amount),
            $this->crAcc($this->moneyAccount($p->bank_account_id, 'NEFT'), (float) $p->amount),
        ]];
    }

    /* ------------------------------------------------------------ retail & partners (Phase 7B) */

    /** Who owes for a retail order: the dealer (partner) or the counter customer (the order itself). */
    private function retailParty(\App\Models\RetailOrder $o): array
    {
        return $o->partner_id && $o->channel === 'dealer' ? ['party_type' => 'partner', 'party_id' => $o->partner_id] : ['party_type' => 'retail', 'party_id' => $o->id];
    }

    /** Dispatched retail / dealer sale: Dr debtors / Cr sales + output GST; referral commission Dr commission / Cr commission payable. */
    private function retailSale(\App\Models\RetailOrder $o): ?array
    {
        if (!$o->isInvoiced() || (float) $o->grand_total <= 0) {
            return null;
        }
        $lines = [
            $this->dr('debtors', (float) $o->grand_total, $this->retailParty($o)),
            $this->cr('revenue_goods', (float) $o->taxable_amount),
            $this->cr('output_cgst', (float) $o->cgst), $this->cr('output_sgst', (float) $o->sgst), $this->cr('output_igst', (float) $o->igst),
        ];
        if ((float) $o->commission_amount > 0 && $o->partner_id && $o->channel !== 'dealer') {
            $lines[] = $this->dr('commission', (float) $o->commission_amount, ['note' => 'Referral commission ' . $o->order_no]);
            $lines[] = $this->cr('commission_payable', (float) $o->commission_amount, ['party_type' => 'partner', 'party_id' => $o->partner_id]);
        }

        return [['voucher_type' => 'sales', 'entry_date' => $this->date($o->invoice_date ?? $o->dispatched_on), 'company_id' => $o->company_id,
            'narration' => 'Retail invoice ' . $o->invoice_no . ' · ' . $o->customer_name . ' (' . $o->order_no . ')'], $lines];
    }

    private function retailReceipt(\App\Models\RetailPayment $p): ?array
    {
        $o = \App\Models\RetailOrder::withoutGlobalScope('company')->find($p->retail_order_id);
        if (!$o || (float) $p->amount <= 0) {
            return null;
        }

        return [['voucher_type' => 'receipt', 'entry_date' => $this->date($p->payment_date), 'company_id' => $o->company_id,
            'narration' => 'Receipt for ' . $o->order_no . ' · ' . $o->customer_name . ' · ' . $p->mode . ' ' . $p->reference], [
            $this->drAcc($this->moneyAccount($p->bank_account_id, $p->mode), (float) $p->amount),
            $this->cr('debtors', (float) $p->amount, $this->retailParty($o)),
        ]];
    }

    /** Sales return: Dr sales + output GST / Cr debtors (credit note) or Cr bank (refund). */
    private function retailReturn(\App\Models\RetailReturn $r): ?array
    {
        $o = \App\Models\RetailOrder::withoutGlobalScope('company')->find($r->retail_order_id);
        if (!$o) {
            return null;
        }
        $intra = (float) $o->igst == 0;
        $lines = [
            $this->dr('revenue_goods', (float) $r->taxable, ['note' => 'Return ' . $r->return_no]),
            $this->dr('output_cgst', $intra ? round((float) $r->gst / 2, 2) : 0), $this->dr('output_sgst', $intra ? (float) $r->gst - round((float) $r->gst / 2, 2) : 0),
            $this->dr('output_igst', $intra ? 0 : (float) $r->gst),
            $r->settlement === 'refund' ? $this->crAcc($this->moneyAccount($r->bank_account_id, $r->refund_mode), (float) $r->total) : $this->cr('debtors', (float) $r->total, $this->retailParty($o)),
        ];

        return [['voucher_type' => 'credit_note', 'entry_date' => $this->date($r->return_date), 'company_id' => $o->company_id,
            'narration' => 'Sales return ' . $r->return_no . ' on ' . $o->invoice_no . ' · ' . $r->reason], $lines];
    }

    /**
     * Perpetual inventory: one entry per stock movement, at the value the stock moved at (FIFO cost).
     *  purchase          Dr Inventory / Cr Material consumed (supplier bills land there; this moves the stock part to the balance sheet)
     *  issue / wastage / service_issue / adjustment out   Dr Material consumed (project-tagged) / Cr Inventory - return from site reverses it
     *  sale              Dr Cost of goods sold / Cr Inventory - sale_return reverses it
     *  production_issue  Dr Factory material consumed / Cr Inventory
     *  production_receipt Dr Inventory / Cr Production cost absorbed (raw material + labour + overhead now sitting in finished goods)
     *  opening           Dr Inventory / Cr Reserves (stock held when the books started)
     *  transfers between stores: no entry (still our stock)
     */
    private function stockMovement(\App\Models\StockLedger $l): ?array
    {
        $value = round((float) $l->value, 2);
        if ($value <= 0 || in_array($l->type, ['transfer_in', 'transfer_out'], true)) {
            return null;
        }
        $in = (float) $l->qty_in > 0;
        $item = \App\Models\InventoryItem::withTrashed()->find($l->inventory_item_id);
        $tag = ['note' => trim(($item?->name ?? 'Item #' . $l->inventory_item_id) . ' · ' . (float) ($in ? $l->qty_in : $l->qty_out) . ' @ ' . (float) $l->rate)];
        $project = ['project_id' => $l->project_id, 'wbs_id' => $l->wbs_id];
        $date = $this->stockDate($l);
        $inv = fn (bool $debit) => $debit ? $this->dr('inventory', $value, $tag) : $this->cr('inventory', $value, $tag);

        [$other, $extra] = match ($l->type) {
            'purchase' => $l->reference_type === 'goods_receipt' ? ['grni', ['party_type' => 'supplier', 'party_id' => DB::table('goods_receipts as g')
                ->join('purchase_orders as p', 'p.id', '=', 'g.purchase_order_id')->where('g.id', $l->reference_id)->value('p.vendor_id')]] : ['material_cost', []],
            'opening' => ['reserves', []],
            'sale', 'sale_return' => ['cogs', []],
            'production_issue' => ['factory_material', []],
            'production_receipt' => ['production_absorbed', []],
            default => ['material_cost', $project],   // issue, return, wastage, service_issue, adjustment
        };
        $lines = [$inv($in), $in ? $this->cr($other, $value, $extra + $tag) : $this->dr($other, $value, $extra + $tag)];

        return [['voucher_type' => 'journal', 'entry_date' => $date, 'company_id' => \App\Models\Warehouse::withTrashed()->whereKey($l->warehouse_id)->value('company_id'),
            'project_id' => $l->project_id, 'narration' => 'Stock ' . (\App\Models\StockLedger::TYPES[$l->type] ?? $l->type) . ($l->reference_no ? ' · ' . $l->reference_no : '')], $lines];
    }

    /** Value of stock received on this bill's PO that earlier bills of the same PO have not already cleared from GRNI. */
    private function grniOpenFor(VendorBill $b): float
    {
        if (!$b->purchase_order_id) {
            return 0;
        }
        $received = (float) DB::table('stock_ledger as s')->join('goods_receipts as g', 'g.id', '=', 's.reference_id')
            ->where('s.type', 'purchase')->where('s.reference_type', 'goods_receipt')->where('g.purchase_order_id', $b->purchase_order_id)->sum('s.value');
        $earlier = VendorBill::withoutGlobalScope('company')->where('purchase_order_id', $b->purchase_order_id)->where('id', '<', $b->id)
            ->whereIn('status', ['approved', 'partially_paid', 'paid'])->get()->sum(fn ($x) => (float) $x->taxable_amount + (float) $x->freight);

        return round(max(0, $received - $earlier), 2);
    }

    /** The business date of a stock movement: its source document's date (falls back to when it was posted). */
    private function stockDate(\App\Models\StockLedger $l): Carbon
    {
        if ($l->type === 'opening') {
            return Carbon::parse(DB::table('accounts')->whereNotNull('opening_date')->min('opening_date') ?? '2026-04-01');
        }
        $d = match ($l->reference_type) {
            'goods_receipt' => DB::table('goods_receipts')->where('id', $l->reference_id)->value('receipt_date'),
            'material_movement' => DB::table('material_movements')->where('id', $l->reference_id)->value('movement_date'),
            'retail_order' => $l->type === 'sale' ? DB::table('retail_orders')->where('id', $l->reference_id)->value('invoice_date')
                : DB::table('retail_returns')->where('retail_order_id', $l->reference_id)->where('created_at', '<=', $l->posted_at->copy()->addMinute())->max('return_date'),
            'production_order' => $l->type === 'production_receipt' ? DB::table('production_orders')->where('id', $l->reference_id)->value('completed_at') : null,
            'service_ticket' => DB::table('service_tickets')->where('id', $l->reference_id)->value('resolved_at'),
            'credit_note' => DB::table('credit_notes')->where('id', $l->reference_id)->value('credit_date'),
            default => null,
        };

        return $this->date($d ?? $l->posted_at);
    }

    private function partnerPayout(\App\Models\PartnerPayout $p): ?array
    {
        if ((float) $p->amount <= 0) {
            return null;
        }

        return [['voucher_type' => 'payment', 'entry_date' => $this->date($p->payout_date), 'company_id' => $p->partner?->company_id,
            'narration' => 'Commission paid to ' . ($p->partner?->label() ?? '') . ' · ' . $p->mode . ' ' . $p->reference], [
            $this->dr('commission_payable', (float) $p->amount, ['party_type' => 'partner', 'party_id' => $p->partner_id]),
            $this->crAcc($this->moneyAccount($p->bank_account_id, $p->mode), (float) $p->amount),
        ]];
    }

    /* ------------------------------------------------------------ assets (Phase 7) */

    /** An asset bought after go-live and marked to capitalise: Dr fixed assets / Cr bank. */
    private function assetPurchase(\App\Models\Asset $a): ?array
    {
        if (!$a->capitalise_now || (float) $a->cost <= 0) {
            return null;
        }

        return [['voucher_type' => 'payment', 'entry_date' => $this->date($a->purchase_date), 'company_id' => $a->company_id,
            'narration' => 'Asset bought: ' . $a->asset_code . ' ' . $a->name . ($a->supplier ? ' from ' . $a->supplier : '') . ($a->invoice_ref ? ' · inv ' . $a->invoice_ref : '')], [
            $this->dr('fixed_assets', (float) $a->cost, ['note' => $a->asset_code]),
            $this->crAcc($this->moneyAccount($a->bank_account_id, 'NEFT'), (float) $a->cost),
        ]];
    }

    private function depreciationRun(\App\Models\DepreciationRun $r): ?array
    {
        if ((float) $r->amount <= 0) {
            return null;
        }

        return [['voucher_type' => 'journal', 'entry_date' => $this->date($r->period_to), 'company_id' => $r->company_id,
            'narration' => 'Depreciation ' . $r->period_from->format('d M Y') . ' - ' . $r->period_to->format('d M Y') . ' · ' . count($r->lines ?? []) . ' assets (WDV)'], [
            $this->dr('depreciation', (float) $r->amount),
            $this->cr('accumulated_depreciation', (float) $r->amount),
        ]];
    }

    /** Disposal: Dr bank (proceeds) + accumulated depreciation, Cr fixed assets (book value it entered at); gain / loss for the difference. */
    public function postAssetDisposal(\App\Models\Asset $a, ?int $bankAccountId): ?JournalEntry
    {
        JournalEntry::withoutGlobalScope('company')->where('source_type', 'asset_disposal')->where('source_id', $a->id)->first()?->delete();
        if ($a->status !== 'disposed' || !$a->disposed_on) {
            return null;
        }
        $this->guardLock($a->disposed_on, 'post the asset disposal');
        $proceeds = (float) $a->disposal_value;
        $diff = round($proceeds - $a->bookValue(), 2);
        $lines = $this->clean([
            $this->drAcc($this->moneyAccount($bankAccountId, 'NEFT'), $proceeds),
            $this->dr('accumulated_depreciation', (float) $a->depreciation_to_date),
            $this->cr('fixed_assets', (float) $a->opening_wdv, ['note' => $a->asset_code]),
            $diff >= 0 ? $this->cr('other_income', $diff, ['note' => 'Gain on sale of ' . $a->asset_code]) : $this->dr('asset_loss', -$diff, ['note' => $a->asset_code]),
        ]);
        $e = JournalEntry::create(['company_id' => $a->company_id, 'voucher_no' => $this->nextNo('journal', $a->company_id, $a->disposed_on), 'voucher_type' => 'journal',
            'entry_date' => $a->disposed_on, 'source_type' => 'asset_disposal', 'source_id' => $a->id, 'amount' => round(array_sum(array_column($lines, 'debit')), 2), 'created_by' => auth()->id(),
            'narration' => 'Asset ' . ($proceeds > 0 ? 'sold' : 'scrapped') . ': ' . $a->asset_code . ' ' . $a->name . ($a->disposal_note ? ' · ' . $a->disposal_note : '')]);
        $e->lines()->createMany($lines);

        return $e;
    }

    /** Retention released by the client becomes receivable: Dr debtors / Cr retention receivable. */
    public function postRetentionRelease(Contract $c): ?JournalEntry
    {
        $existing = JournalEntry::withoutGlobalScope('company')->where('source_type', 'retention_release')->where('source_id', $c->id)->first();
        $existing?->delete();
        if ((float) $c->retention_released <= 0) {
            return null;
        }
        $party = ['party_type' => 'client', 'party_id' => $c->client_id, 'project_id' => $c->project_id];
        $lines = $this->clean([$this->dr('debtors', (float) $c->retention_released, $party), $this->cr('retention_receivable', (float) $c->retention_released, $party)]);
        $date = $c->retention_released_on ?? today();
        $this->guardLock(Carbon::parse($date), 'post the retention release');
        $e = JournalEntry::create(['company_id' => $c->company_id, 'voucher_no' => $this->nextNo('journal', $c->company_id, Carbon::parse($date)), 'voucher_type' => 'journal',
            'entry_date' => $date, 'source_type' => 'retention_release', 'source_id' => $c->id, 'project_id' => $c->project_id, 'amount' => $c->retention_released,
            'narration' => 'Retention released by client · ' . $c->contract_no, 'created_by' => auth()->id()]);
        $e->lines()->createMany($lines);

        return $e;
    }

    /* ============================================================ helpers */

    private function dr(string $key, float $amt, array $extra = []): array { return ['account_id' => Account::key($key)->id, 'debit' => round($amt, 2), 'credit' => 0] + $extra; }
    private function cr(string $key, float $amt, array $extra = []): array { return ['account_id' => Account::key($key)->id, 'debit' => 0, 'credit' => round($amt, 2)] + $extra; }
    private function drAcc(int $id, float $amt, array $extra = []): array { return ['account_id' => $id, 'debit' => round($amt, 2), 'credit' => 0] + $extra; }
    private function crAcc(int $id, float $amt, array $extra = []): array { return ['account_id' => $id, 'debit' => 0, 'credit' => round($amt, 2)] + $extra; }

    /** Drop zero lines; flip negatives to the other side. */
    private function clean(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $net = round((float) $l['debit'] - (float) $l['credit'], 2);
            if (abs($net) < 0.005) {
                continue;
            }
            $out[] = array_merge(['party_type' => null, 'party_id' => null, 'project_id' => null, 'wbs_id' => null, 'note' => null], $l,
                ['debit' => $net > 0 ? $net : 0, 'credit' => $net < 0 ? -$net : 0]);
        }

        return $out;
    }

    /** The bank / cash account a payment went through. */
    public function moneyAccount(?int $bankAccountId, ?string $mode): int
    {
        if ($bankAccountId) {
            return $bankAccountId;
        }

        return Account::key(strtolower((string) $mode) === 'cash' ? 'cash' : 'bank')->id;
    }

    private function date($d): Carbon { return $d ? Carbon::parse($d)->startOfDay() : today(); }

    private function nextNo(string $type, ?int $companyId, $date): string
    {
        $d = Carbon::parse($date);
        $fyStart = $d->month >= 4 ? $d->year : $d->year - 1;
        $fy = substr((string) $fyStart, 2) . '-' . substr((string) ($fyStart + 1), 2);
        $prefix = (self::PREFIX[$type] ?? 'JV') . '/' . $fy . '/';
        $last = JournalEntry::withoutGlobalScope('company')->where('voucher_no', 'like', $prefix . '%')->where('company_id', $companyId)
            ->orderByRaw('CAST(SUBSTRING_INDEX(voucher_no, "/", -1) AS UNSIGNED) DESC')->value('voucher_no');

        return $prefix . str_pad((string) ((int) ($last ? substr(strrchr($last, '/'), 1) : 0) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function guardLock($date, string $what): void
    {
        $lock = self::$ignoreLock ? null : setting('books_locked_until');
        if ($lock && Carbon::parse($date)->lte(Carbon::parse($lock))) {
            throw ValidationException::withMessages(['books' => 'Books are locked up to ' . Carbon::parse($lock)->format('d M Y') . ' - cannot ' . $what . '. Ask accounts to unlock the period.']);
        }
    }
}
