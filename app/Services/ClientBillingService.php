<?php

namespace App\Services;

use App\Models\ClientLedger;
use App\Models\ClientRaBill;
use App\Models\Contract;
use App\Models\Payment;
use App\Models\ServiceInvoice;
use App\Models\ServiceInvoiceItem;
use App\Models\User;
use App\Notifications\AppNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Client RA billing (blueprint §39): measure work done per WBS line (and approved variations) as cumulative %,
 * bill the increase, recover the client's advance pro-rata, hold retention, add GST. Certified bills become tax invoices;
 * receipts may carry TDS deducted by the client; retention is released at the end of the defects period.
 */
class ClientBillingService
{
    public function __construct(private FinancialStatements $fs) {}

    /** Bill lines for a contract: WBS lines share the contract value in proportion to their budget, plus approved variations. */
    public function lines(Contract $c, ?ClientRaBill $except = null): array
    {
        $project = $c->project;
        $wbs = $project ? $project->wbs()->orderBy('sort')->get() : collect();
        $value = (float) $c->contract_value;
        $budget = (float) $wbs->sum('budget_amount');
        $prev = ClientRaBillItemQuery::previous($c, $except);
        $progress = $this->wbsProgress($project);
        $out = [];
        $allocated = 0;
        foreach ($wbs->values() as $i => $w) {
            $amt = $budget > 0 ? ($i === $wbs->count() - 1 ? round($value - $allocated, 2) : round($value * (float) $w->budget_amount / $budget, 2)) : 0;
            $allocated += $amt;
            $p = (float) ($prev['wbs'][$w->id] ?? 0);
            $out[] = ['wbs_id' => $w->id, 'variation_id' => null, 'description' => $w->code . ' · ' . $w->name, 'contract_amount' => $amt,
                'previous_pct' => $p, 'suggested_pct' => max($p, (float) ($progress[$w->id] ?? $p))];
        }
        $vars = DB::table('variations')->where('project_id', $c->project_id)->where('status', 'approved')->whereNull('deleted_at')->orderBy('id')->get();
        foreach ($vars as $v) {
            $p = (float) ($prev['var'][$v->id] ?? 0);
            $out[] = ['wbs_id' => $v->wbs_id, 'variation_id' => $v->id, 'description' => $v->variation_no . ' · ' . $v->title, 'contract_amount' => (float) $v->amount,
                'previous_pct' => $p, 'suggested_pct' => $p];
        }

        return $out;
    }

    /** Duration-weighted progress of the schedule activities on each WBS line. */
    public function wbsProgress($project): array
    {
        if (!$project) {
            return [];
        }
        $out = [];
        foreach ($project->scheduleActivities()->whereNotNull('wbs_id')->get()->groupBy('wbs_id') as $wbs => $acts) {
            $w = $acts->sum(fn ($a) => max(1, $a->durationDays()));
            $out[$wbs] = $w ? round($acts->sum(fn ($a) => $a->actualPct() * max(1, $a->durationDays())) / $w, 2) : 0;
        }

        return $out;
    }

    /** Client advance still to recover on this project = credit balance of "Advances from clients" in the ledger, less recoveries on bills not yet invoiced. */
    public function advanceAvailable(Contract $c, ?ClientRaBill $except = null): float
    {
        $bal = -$this->fs->balanceOf('client_advance', null, null, $c->project_id);
        $pending = (float) ClientRaBill::where('contract_id', $c->id)->whereIn('status', ['draft', 'submitted', 'certified', 'disputed'])
            ->when($except, fn ($q) => $q->where('id', '!=', $except->id))->sum('advance_recovery');

        return round(max(0, $bal - $pending), 2);
    }

    /** Create or update a bill from cumulative % per line. */
    public function save(Contract $c, array $data, ?ClientRaBill $bill = null): ClientRaBill
    {
        $lines = $this->lines($c, $bill);
        $cum = $data['cumulative'] ?? [];
        $rows = [];
        foreach ($lines as $i => $l) {
            $key = $l['variation_id'] ? 'v' . $l['variation_id'] : 'w' . $l['wbs_id'];
            $pct = round((float) ($cum[$key] ?? $l['previous_pct']), 2);
            if ($pct < $l['previous_pct'] - 0.001 || $pct > 100) {
                throw ValidationException::withMessages(['cumulative' => $l['description'] . ': cumulative % must be between ' . $l['previous_pct'] . ' and 100.']);
            }
            $rows[] = $l + ['cumulative_pct' => $pct, 'amount' => round($l['contract_amount'] * ($pct - $l['previous_pct']) / 100, 2), 'sort' => $i + 1];
        }
        $gross = round(array_sum(array_column($rows, 'amount')), 2);
        if ($gross <= 0) {
            throw ValidationException::withMessages(['cumulative' => 'Nothing to bill - raise the cumulative % on at least one line.']);
        }

        return DB::transaction(function () use ($c, $data, $bill, $rows, $gross) {
            $client = $c->client;
            $isFinal = !empty($data['is_final']);
            $available = $this->advanceAvailable($c, $bill);
            $adv = $isFinal ? $available : min($available, round($gross * (float) $c->advance_pct / 100, 2));
            $ret = round($gross * (float) $c->retention_pct / 100, 2);
            $gstRate = (float) ($c->gst_rate ?? 18);
            $gst = round($gross * $gstRate / 100, 2);
            $tdsRate = $client?->tds_applicable ? (float) ($client->tds_rate ?? 2) : 0;
            $attrs = ['period_from' => $data['period_from'] ?? null, 'period_to' => $data['period_to'], 'is_final' => $isFinal,
                'previous_gross' => (float) ClientRaBill::where('contract_id', $c->id)->whereNotIn('status', ['cancelled'])->when($bill, fn ($q) => $q->where('id', '!=', $bill->id))->sum('gross_amount'),
                'gross_amount' => $gross, 'advance_recovery' => $adv, 'retention_amount' => $ret, 'gst_rate' => $gstRate, 'gst_amount' => $gst,
                'tds_rate' => $tdsRate, 'tds_amount' => round($gross * $tdsRate / 100, 2), 'net_receivable' => round($gross + $gst - $adv - $ret, 2), 'status' => 'draft'];
            if ($bill) {
                $bill->update($attrs);
                $bill->items()->delete();
            } else {
                $seq = (int) ClientRaBill::withoutGlobalScope('company')->where('contract_id', $c->id)->max('sequence') + 1;
                $bill = ClientRaBill::create($attrs + ['company_id' => $c->company_id, 'contract_id' => $c->id, 'project_id' => $c->project_id, 'client_id' => $c->client_id,
                    'sequence' => $seq, 'ra_no' => $c->contract_no . '/RA-' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT), 'created_by' => auth()->id()]);
            }
            foreach ($rows as $r) {
                $bill->items()->create(collect($r)->only(['wbs_id', 'variation_id', 'description', 'contract_amount', 'previous_pct', 'cumulative_pct', 'amount', 'sort'])->all());
            }

            return $bill->fresh('items');
        });
    }

    public function submit(ClientRaBill $b): void
    {
        abort_unless($b->isEditable(), 422, 'Already ' . ClientRaBill::STATUSES[$b->status] . '.');
        $b->update(['status' => 'submitted', 'submitted_by' => auth()->id(), 'submitted_at' => now(), 'client_comment' => null]);
        $b->client?->user?->notify(new AppNotification('approval', 'Running bill ' . $b->ra_no . ' for your review', inr($b->gross_amount) . ' of work · ' . $b->project?->name, route('client.ra-bills.show', $b)));
    }

    /** Client certifies (portal) or the office records the client's written certification. */
    public function certify(ClientRaBill $b, User $by, string $via, ?string $comment = null): void
    {
        abort_unless($b->status === 'submitted', 422, 'Only a bill with the client can be certified.');
        $b->update(['status' => 'certified', 'certified_by' => $by->id, 'certified_at' => now(), 'certified_via' => $via, 'client_comment' => $comment]);
        foreach (array_unique(array_filter([$b->created_by, $b->submitted_by, $b->project?->project_manager_id])) as $uid) {
            User::find($uid)?->notify(new AppNotification('approved', $b->ra_no . ' certified by client', 'Raise the tax invoice for ' . inr($b->gross_amount), route('admin.client-ra-bills.show', $b)));
        }
    }

    public function dispute(ClientRaBill $b, User $by, string $comment): void
    {
        abort_unless($b->status === 'submitted', 422);
        $b->update(['status' => 'disputed', 'client_comment' => $comment, 'certified_by' => $by->id, 'certified_at' => now()]);
        foreach (array_unique(array_filter([$b->created_by, $b->submitted_by, $b->project?->project_manager_id])) as $uid) {
            User::find($uid)?->notify(new AppNotification('rejected', $b->ra_no . ' disputed by client', $comment, route('admin.client-ra-bills.show', $b)));
        }
    }

    /** Certified bill -> GST tax invoice (advance adjusted and retention held are shown on the invoice). */
    public function invoice(ClientRaBill $b, ?Carbon $date = null): ServiceInvoice
    {
        abort_unless($b->status === 'certified', 422, 'Only a certified bill can be invoiced.');
        $date ??= today();

        return DB::transaction(function () use ($b, $date) {
            $client = $b->client;
            $gstType = gst_type_for($client->client_state);
            $inv = ServiceInvoice::create(['company_id' => $b->company_id, 'project_id' => $b->project_id, 'client_id' => $b->client_id, 'invoice_no' => $this->nextInvoiceNo($date),
                'invoice_date' => $date, 'due_date' => $date->copy()->addDays((int) ($b->contract->payment_terms_days ?? $client->payment_terms_days ?? 15)), 'gst_type' => $gstType,
                'subtotal' => $b->gross_amount, 'taxable_amount' => $b->gross_amount, 'discount' => 0,
                'cgst' => $gstType === 'cgst_sgst' ? round($b->gst_amount / 2, 2) : 0, 'sgst' => $gstType === 'cgst_sgst' ? $b->gst_amount - round($b->gst_amount / 2, 2) : 0,
                'igst' => $gstType === 'cgst_sgst' ? 0 : $b->gst_amount, 'grand_total' => round($b->gross_amount + $b->gst_amount, 2),
                'advance_adjusted' => $b->advance_recovery, 'retention_held' => $b->retention_amount, 'status' => 'active', 'is_final' => 0, 'payment_status' => 'unpaid']);
            foreach ($b->items as $it) {
                if (abs((float) $it->amount) < 0.01) {
                    continue;
                }
                $g = round((float) $it->amount * (float) $b->gst_rate / 100, 2);
                ServiceInvoiceItem::create(['service_invoice_id' => $inv->id, 'service_name' => $it->description . ' - ' . rtrim(rtrim(number_format($it->previous_pct, 2), '0'), '.') . '% → ' . rtrim(rtrim(number_format($it->cumulative_pct, 2), '0'), '.') . '% (' . $b->ra_no . ')',
                    'unit_price' => $it->amount, 'taxable_amount' => $it->amount, 'gst_rate' => $b->gst_rate,
                    'cgst' => $gstType === 'cgst_sgst' ? round($g / 2, 2) : 0, 'sgst' => $gstType === 'cgst_sgst' ? $g - round($g / 2, 2) : 0, 'igst' => $gstType === 'cgst_sgst' ? 0 : $g,
                    'total_price' => round((float) $it->amount + $g, 2)]);
            }
            $b->update(['status' => 'invoiced', 'service_invoice_id' => $inv->id]);
            $inv->update(['is_final' => 1, 'finalized_at' => now()]);   // posts to the ledger
            ClientLedger::create(['client_id' => $inv->client_id, 'date' => $date, 'type' => 'service_invoice', 'reference_type' => 'service_invoice', 'reference_id' => $inv->id,
                'debit' => round((float) $inv->grand_total - (float) $inv->advance_adjusted - (float) $inv->retention_held, 2)]);
            LedgerService::recalculate($inv->client_id);
            $inv->recalcInvoiceStatus();

            return $inv->fresh();
        });
    }

    /** Receipt against a tax invoice: money into a bank / cash account plus TDS the client deducted. */
    public function receive(ServiceInvoice $inv, array $d): Payment
    {
        $due = $inv->balanceDue();
        $total = round((float) $d['amount'] + (float) ($d['tds_amount'] ?? 0), 2);
        if ($total > $due + 0.5) {
            throw ValidationException::withMessages(['amount' => 'Amount + TDS (' . inr($total) . ') is more than the balance due (' . inr($due) . ').']);
        }

        return DB::transaction(function () use ($inv, $d, $due, $total) {
            $p = Payment::create(['company_id' => $inv->company_id, 'service_invoice_id' => $inv->id, 'invoice_id' => null, 'amount' => $d['amount'], 'tds_amount' => $d['tds_amount'] ?? 0,
                'payment_method' => $d['mode'], 'bank_account_id' => $d['bank_account_id'] ?? null, 'reference' => $d['reference'] ?? null,
                'payment_date' => $d['payment_date'], 'due_amount' => max(0, round($due - $total, 2)), 'receipt_no' => 'RCPT-' . Carbon::parse($d['payment_date'])->format('ymd') . '-' . str_pad((string) (Payment::max('id') + 1), 4, '0', STR_PAD_LEFT)]);
            ClientLedger::create(['client_id' => $inv->client_id, 'date' => $d['payment_date'], 'type' => 'payment', 'reference_type' => 'service_payment', 'reference_id' => $p->id, 'credit' => $total]);
            LedgerService::recalculate($inv->client_id);
            $inv->recalcInvoiceStatus();

            return $p;
        });
    }

    /** Retention still held on a contract's invoices. */
    public function retentionHeld(Contract $c): float
    {
        return round((float) ServiceInvoice::where('project_id', $c->project_id)->where('is_final', 1)->where('status', '!=', 'cancelled')->sum('retention_held'), 2);
    }

    /** Release retention (end of the defects liability period): it becomes due on the invoices it was held on. */
    public function releaseRetention(Contract $c, float $amount, Carbon $date): void
    {
        $held = $this->retentionHeld($c);
        if ($amount <= 0 || $amount > $held + 0.01) {
            throw ValidationException::withMessages(['amount' => 'Release between ₹1 and the ' . inr($held) . ' held.']);
        }
        DB::transaction(function () use ($c, $amount, $date) {
            $left = $amount;
            foreach (ServiceInvoice::where('project_id', $c->project_id)->where('is_final', 1)->where('status', '!=', 'cancelled')->where('retention_held', '>', 0)->orderBy('invoice_date')->get() as $inv) {
                $take = min($left, (float) $inv->retention_held);
                AccountingService::$enabled = false;   // the release has its own journal below
                $inv->update(['retention_held' => round((float) $inv->retention_held - $take, 2)]);
                AccountingService::$enabled = true;
                $inv->recalcInvoiceStatus();
                $left = round($left - $take, 2);
                if ($left <= 0) {
                    break;
                }
            }
            AccountingService::$enabled = true;
            $c->update(['retention_released' => round((float) $c->retention_released + $amount, 2), 'retention_released_on' => $date]);
            ClientLedger::create(['client_id' => $c->client_id, 'date' => $date, 'type' => 'service_invoice', 'reference_type' => 'retention_release', 'reference_id' => $c->id, 'debit' => $amount]);
            LedgerService::recalculate($c->client_id);
            app(AccountingService::class)->postRetentionRelease($c->fresh());
            // Re-post the invoices so their retention line matches (retention moved to debtors by the release entry)
        });
    }

    private function nextInvoiceNo(Carbon $date): string
    {
        $fyStart = $date->month >= 4 ? $date->year : $date->year - 1;
        $prefix = 'RA/' . substr((string) $fyStart, 2) . '-' . substr((string) ($fyStart + 1), 2) . '/';
        $last = ServiceInvoice::withoutGlobalScope('company')->where('invoice_no', 'like', $prefix . '%')->orderByDesc('id')->value('invoice_no');

        return $prefix . str_pad((string) ((int) ($last ? substr(strrchr($last, '/'), 1) : 0) + 1), 4, '0', STR_PAD_LEFT);
    }
}

/** Previous cumulative % per WBS line / variation from the latest live bill on a contract. */
class ClientRaBillItemQuery
{
    public static function previous(Contract $c, ?ClientRaBill $except = null): array
    {
        $last = ClientRaBill::where('contract_id', $c->id)->whereNotIn('status', ['cancelled'])->when($except, fn ($q) => $q->where('id', '!=', $except->id))
            ->when($except, fn ($q) => $q->where('sequence', '<', $except->sequence))->orderByDesc('sequence')->with('items')->first();
        $out = ['wbs' => [], 'var' => []];
        foreach ($last?->items ?? [] as $it) {
            if ($it->variation_id) {
                $out['var'][$it->variation_id] = (float) $it->cumulative_pct;
            } elseif ($it->wbs_id) {
                $out['wbs'][$it->wbs_id] = (float) $it->cumulative_pct;
            }
        }

        return $out;
    }
}
