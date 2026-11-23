<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\BillingMilestone;
use App\Models\ClientLedger;
use App\Models\ClientRaBill;
use App\Models\Contract;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\RaBill;
use App\Models\ServiceInvoice;
use App\Models\ServiceInvoiceItem;
use App\Models\SubcontractPayment;
use App\Models\TdsChallan;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\AccountingService;
use App\Services\ClientBillingService;
use App\Services\FinanceControls;
use App\Services\LedgerService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Demo commercial & finance (Phase 5), on top of the earlier demo data:
 *  - Mukherjee: 40% advance invoiced and received; an approved variation for the bigger carpentry scope (budget raised);
 *    RA-01 paid, RA-02 invoiced and part paid, RA-03 with the client for certification; 5% retention
 *  - Agarwal: the client pays the advance balance after deducting 2% TDS
 *  - mobilisation advances paid to two subcontractors; TDS challans (one deposited late, with interest)
 *  - a contra (cash withdrawal) and a depreciation journal; bank lines reconciled to 10 Nov
 * Run: php artisan db:seed --class=DemoFinanceSeeder (skips if client RA bills exist)
 */
class DemoFinanceSeeder extends Seeder
{
    public function run(): void
    {
        if (ClientRaBill::withoutGlobalScope('company')->exists()) {
            $this->command?->info('Finance demo data already present.');

            return;
        }
        $as = fn ($email) => Auth::setUser(User::where('email', $email)->firstOrFail());
        $billing = app(ClientBillingService::class);
        $acc = app(AccountingService::class);
        $company = (int) DB::table('companies')->where('is_default', true)->value('id');
        $collections = Account::key('bank_collections')->id;
        $hdfc = Account::key('bank')->id;
        $muk = Contract::where('project_id', 1)->firstOrFail();
        $rohan = User::where('email', 'rohan.mukherjee@example.com')->firstOrFail();

        DB::transaction(function () use ($as, $billing, $acc, $company, $collections, $hdfc, $muk, $rohan) {
            $as('accounts@test.com');

            /* ---------- Mukherjee: retention, variation, advance ---------- */
            $muk->update(['retention_pct' => 5]);
            DB::table('projects')->where('id', 1)->update(['retention_pct' => 5]);
            $furniture = DB::table('project_wbs')->where('project_id', 1)->where('code', 'WBS-09')->first();
            if (!DB::table('variations')->where('project_id', 1)->exists()) {
                DB::table('variations')->insert(['company_id' => $company, 'variation_no' => 'VO-0004', 'contract_id' => $muk->id, 'project_id' => 1, 'wbs_id' => $furniture->id,
                    'title' => 'Full-height wardrobes and acrylic kitchen shutters', 'description' => 'Client asked for floor-to-ceiling wardrobes in two bedrooms and high-gloss acrylic instead of laminate in the kitchen.',
                    'reason' => 'client_request', 'requested_by_name' => 'Rohan Mukherjee', 'requested_on' => '2026-10-14', 'amount' => 350000, 'cost_estimate' => 280000, 'time_impact_days' => 7,
                    'status' => 'approved', 'client_approved' => 1, 'client_approval_ref' => 'Email 18 Oct 2026', 'execution_allowed' => 1, 'approved_at' => '2026-10-20 06:00:00',
                    'created_by' => User::where('email', 'pm@test.com')->value('id'), 'created_at' => '2026-10-15 06:00:00', 'updated_at' => '2026-10-20 06:00:00']);
                DB::table('project_wbs')->where('id', $furniture->id)->increment('budget_amount', 280000);   // budget revised with the variation
            }
            $advMilestone = BillingMilestone::where('contract_id', $muk->id)->where('is_advance', true)->first();
            $advInv = $this->serviceInvoice($muk->client_id, 1, 'ADV/26-27/0001', '2026-08-01', 'Advance against contract ' . $muk->contract_no . ' (40%)', 580000);
            $advMilestone?->update(['invoice_type' => 'service', 'invoice_id' => $advInv->id, 'status' => 'paid']);
            $acc->sync($advInv->fresh());   // re-post now that it is linked to the advance milestone (Cr client advances)
            $billing->receive($advInv, ['payment_date' => '2026-08-04', 'amount' => $advInv->grand_total, 'tds_amount' => 0, 'mode' => 'NEFT', 'bank_account_id' => $collections, 'reference' => 'HDFCN26216004381']);

            /* ---------- Mukherjee RA bills ---------- */
            $w = DB::table('project_wbs')->where('project_id', 1)->pluck('id', 'code');
            $vo = DB::table('variations')->where('project_id', 1)->where('status', 'approved')->value('id');
            $cum = fn (array $pct) => collect($pct)->mapWithKeys(fn ($v, $k) => [$k === 'VO' ? 'v' . $vo : 'w' . $w[$k] => $v])->all();

            $ra1 = $billing->save($muk, ['period_from' => '2026-08-06', 'period_to' => '2026-09-30',
                'cumulative' => $cum(['WBS-01' => 100, 'WBS-02' => 100, 'WBS-03' => 90, 'WBS-04' => 85, 'WBS-05' => 10, 'WBS-09' => 10])]);
            $this->walk($billing, $ra1, $rohan, '2026-10-01', '2026-10-02', '2026-10-03');
            $inv1 = $ra1->fresh()->invoice;
            $billing->receive($inv1, ['payment_date' => '2026-10-09', 'amount' => $inv1->balanceDue(), 'tds_amount' => 0, 'mode' => 'NEFT', 'bank_account_id' => $collections, 'reference' => 'HDFCN26282011907']);

            $ra2 = $billing->save($muk, ['period_from' => '2026-10-01', 'period_to' => '2026-10-31',
                'cumulative' => $cum(['WBS-01' => 100, 'WBS-02' => 100, 'WBS-03' => 100, 'WBS-04' => 100, 'WBS-05' => 100, 'WBS-06' => 85, 'WBS-07' => 10, 'WBS-09' => 35, 'VO' => 25])]);
            $this->walk($billing, $ra2, $rohan, '2026-11-01', '2026-11-03', '2026-11-04');
            $inv2 = $ra2->fresh()->invoice;
            $billing->receive($inv2, ['payment_date' => '2026-11-12', 'amount' => round($inv2->balanceDue() / 2, -3), 'tds_amount' => 0, 'mode' => 'UPI', 'bank_account_id' => $collections, 'reference' => 'UPI631845220917']);

            // RA-03: measured from the site schedule, now with the client
            $prog = $billing->wbsProgress($muk->project);
            $ra3 = $billing->save($muk, ['period_from' => '2026-11-01', 'period_to' => '2026-11-14',
                'cumulative' => $cum(['WBS-01' => 100, 'WBS-02' => 100, 'WBS-03' => 100, 'WBS-04' => 100, 'WBS-05' => 100, 'WBS-06' => 100,
                    'WBS-07' => max(10, round($prog[$w['WBS-07']] ?? 35)), 'WBS-08' => round($prog[$w['WBS-08']] ?? 40), 'WBS-09' => max(35, round($prog[$w['WBS-09']] ?? 47)), 'VO' => 40])]);
            $as('pm@test.com');
            $billing->submit($ra3);
            $ra3->forceFill(['created_at' => '2026-11-14 11:00:00', 'submitted_at' => '2026-11-14 12:30:00'])->saveQuietly();

            /* ---------- Agarwal: advance balance received net of 2% TDS ---------- */
            $as('accounts@test.com');
            $agrAdv = ServiceInvoice::find(3);
            if ($agrAdv && $agrAdv->balanceDue() > 0) {
                $due = $agrAdv->balanceDue();
                $tds = round(((float) $agrAdv->taxable_amount ?: $due / 1.18) * 0.02 * ($due / (float) $agrAdv->grand_total), 0);
                $billing->receive($agrAdv, ['payment_date' => '2026-11-06', 'amount' => round($due - $tds, 2), 'tds_amount' => $tds, 'mode' => 'RTGS', 'bank_account_id' => $collections, 'reference' => 'ICICR52026110600312']);
            }

            /* ---------- Subcontractor mobilisation advances ---------- */
            foreach ([['WO-0001', '2026-09-28', 'UTRH26271884410'], ['WO-0003', '2026-10-30', 'UTRH26303118867']] as [$no, $date, $utr]) {
                $wo = WorkOrder::where('wo_no', $no)->first();
                if ($wo && $wo->advanceAmount() > $wo->advancePaid()) {
                    SubcontractPayment::create(['work_order_id' => $wo->id, 'ra_bill_id' => null, 'payment_date' => $date, 'amount' => round($wo->advanceAmount() - $wo->advancePaid(), 2),
                        'mode' => 'NEFT', 'reference' => $utr, 'bank_account_id' => $hdfc, 'created_by' => Auth::id()]);
                    foreach ($wo->raBills()->whereIn('status', ['submitted', 'site_verified', 'certified', 'pm_approved'])->get() as $b) {
                        $b->setRelation('workOrder', $wo->fresh());
                        $b->recalc();   // open bills now recover the advance that was actually paid
                    }
                }
            }

            /* ---------- Money movements & adjustments ---------- */
            $acc->manual('contra', '2026-10-01', 'Cash withdrawn from HDFC for site petty cash', [
                ['account_id' => Account::key('cash')->id, 'debit' => 40000], ['account_id' => $hdfc, 'credit' => 40000]], $company);
            $dep = Account::firstOrCreate(['code' => '6400'], ['name' => 'Depreciation', 'type' => 'expense', 'group' => 'Indirect expenses', 'status' => 'active']);
            $acc->manual('journal', '2026-09-30', 'Depreciation on furniture, tools & equipment for April - September (15% p.a. WDV)', [
                ['account_id' => $dep->id, 'debit' => 48750], ['account_id' => Account::key('fixed_assets')->id, 'credit' => 48750]], $company);

            /* ---------- TDS challans: deposit every month before this one (October deposited two days late) ---------- */
            foreach (app(FinanceControls::class)->tdsPayable() as $r) {
                if ($r->period >= today()->format('Y-m') || $r->challan) {
                    continue;
                }
                $late = $r->period === today()->subMonthNoOverflow()->format('Y-m');
                $paidOn = $late ? $r->due_date->copy()->addDays(2) : $r->due_date->copy()->subDays(2);
                TdsChallan::create(['company_id' => $company, 'section' => $r->section, 'period' => $r->period, 'amount' => $r->amount,
                    'interest' => $late ? round($r->amount * 0.015, 0) : 0, 'challan_no' => str_pad((string) (11000 + crc32($r->period . $r->section) % 89999), 5, '0', STR_PAD_LEFT),
                    'bsr_code' => '0510308', 'deposited_on' => $paidOn, 'bank_account_id' => $hdfc, 'created_by' => Auth::id()]);
            }

            /* ---------- Bank reconciliation up to 10 Nov ---------- */
            JournalLine::whereHas('account', fn ($q) => $q->where('is_bank', true))
                ->whereHas('entry', fn ($q) => $q->where('entry_date', '<=', '2026-11-10'))->whereNull('cleared_on')->get()
                ->each(fn ($l) => $l->update(['cleared_on' => Carbon::parse($l->entry->entry_date)->addDays($l->debit > 0 ? 1 : 2)->min(Carbon::parse('2026-11-10'))]));
        });
        $this->command?->info('Finance demo data seeded.');
    }

    /** Send to client, client certifies on the portal, accounts raises the invoice - on the given dates. */
    private function walk(ClientBillingService $billing, ClientRaBill $b, User $client, string $sent, string $certified, string $invoiced): void
    {
        $billing->submit($b);
        $billing->certify($b->fresh(), $client, 'portal');
        Auth::setUser(User::where('email', 'accounts@test.com')->first());
        $billing->invoice($b->fresh('items', 'client', 'contract'), Carbon::parse($invoiced));
        $b->forceFill(['created_at' => Carbon::parse($sent)->setTime(10, 0), 'submitted_at' => Carbon::parse($sent)->setTime(11, 0), 'certified_at' => Carbon::parse($certified)->setTime(12, 0)])->saveQuietly();
    }

    /** A simple single-line service tax invoice (used for the advance). */
    private function serviceInvoice(int $clientId, int $projectId, string $no, string $date, string $line, float $taxable): ServiceInvoice
    {
        $gst = round($taxable * 0.18, 2);
        $inv = ServiceInvoice::create(['company_id' => DB::table('companies')->where('is_default', true)->value('id'), 'project_id' => $projectId, 'client_id' => $clientId,
            'invoice_no' => $no, 'invoice_date' => $date, 'due_date' => Carbon::parse($date)->addDays(7), 'gst_type' => 'cgst_sgst', 'subtotal' => $taxable, 'taxable_amount' => $taxable,
            'discount' => 0, 'cgst' => $gst / 2, 'sgst' => $gst / 2, 'igst' => 0, 'grand_total' => $taxable + $gst, 'status' => 'active', 'is_final' => 0, 'payment_status' => 'unpaid']);
        ServiceInvoiceItem::create(['service_invoice_id' => $inv->id, 'service_name' => $line, 'unit_price' => $taxable, 'taxable_amount' => $taxable, 'gst_rate' => 18,
            'cgst' => $gst / 2, 'sgst' => $gst / 2, 'igst' => 0, 'total_price' => $taxable + $gst]);
        $inv->update(['is_final' => 1, 'finalized_at' => Carbon::parse($date)->setTime(10, 0)]);
        ClientLedger::create(['client_id' => $clientId, 'date' => $date, 'type' => 'service_invoice', 'reference_type' => 'service_invoice', 'reference_id' => $inv->id, 'debit' => $inv->grand_total]);
        LedgerService::recalculate($clientId);

        return $inv;
    }
}
