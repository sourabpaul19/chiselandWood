<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ServiceInvoice;
use App\Models\TdsChallan;
use App\Services\EInvoiceService;
use App\Services\FinanceControls;
use App\Services\FinancialStatements;
use App\Support\CompanyContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** TDS (deducted by us and by clients), GST summary and e-invoice (IRN) register (blueprint §46). */
class TaxController extends Controller
{
    public function tds()
    {
        $received = Payment::with(['serviceInvoice.client.user', 'invoice.client.user'])->where('tds_amount', '>', 0)->latest('payment_date')->get();

        return view('admin.tax.tds', ['payable' => app(FinanceControls::class)->tdsPayable(), 'received' => $received, 'banks' => Account::money(),
            'challans' => TdsChallan::with('bank')->latest('deposited_on')->get()]);
    }

    public function storeChallan(Request $r)
    {
        $d = $r->validate([
            'section' => ['required', Rule::in(array_keys(TdsChallan::SECTIONS))], 'period' => 'required|date_format:Y-m',
            'amount' => 'required|numeric|min:1', 'interest' => 'nullable|numeric|min:0',
            'challan_no' => 'required|string|max:20', 'bsr_code' => 'required|digits:7', 'deposited_on' => 'required|date|before_or_equal:today',
            'bank_account_id' => 'required|exists:accounts,id',
        ], ['bsr_code.digits' => 'The BSR code has 7 digits.']);
        $company = CompanyContext::id();
        abort_if(TdsChallan::where('company_id', $company)->where('section', $d['section'])->where('period', $d['period'])->exists(), 422, 'A challan for that section and month is already recorded.');
        // Interest on late deposit: 1.5% a month or part of a month after the due date (s.201(1A))
        $due = TdsChallan::dueDate($d['period']);
        $paidOn = Carbon::parse($d['deposited_on']);
        if (!isset($d['interest']) || $d['interest'] === null) {
            $d['interest'] = $paidOn->gt($due) ? round((float) $d['amount'] * 0.015 * (int) ceil($due->floatDiffInMonths($paidOn)), 0) : 0;
        }
        TdsChallan::create($d + ['company_id' => $company, 'created_by' => auth()->id()]);

        return back()->with('success', 'Challan ' . $d['challan_no'] . ' recorded: TDS ' . $d['section'] . ' for ' . Carbon::parse($d['period'] . '-01')->format('M Y') . ' · ' . inr($d['amount'])
            . ((float) $d['interest'] ? ' + interest ' . inr($d['interest']) : '') . '.');
    }

    public function certificate(Payment $payment)
    {
        $payment->update(['tds_certificate_received' => !$payment->tds_certificate_received]);

        return back()->with('success', 'Form 16A for ' . ($payment->receipt_no ?? 'the receipt') . ($payment->tds_certificate_received ? ' marked received.' : ' marked pending.'));
    }

    public function gst(Request $r)
    {
        [$from] = FinancialStatements::fy();
        $from = $r->filled('from') ? Carbon::parse($r->from) : $from;
        $to = $r->filled('to') ? Carbon::parse($r->to) : today();

        return view('admin.tax.gst', ['rows' => app(FinancialStatements::class)->gstSummary($from, $to), 'from' => $from, 'to' => $to]);
    }

    public function einvoice(EInvoiceService $svc)
    {
        return view('admin.tax.einvoice', ['rows' => $svc->register(), 'seller' => $svc->seller(), 'gsp' => setting('einvoice_gsp_provider')]);
    }

    public function einvoiceJson(EInvoiceService $svc, string $kind, int $id)
    {
        $inv = $this->find($kind, $id);
        abort_if($svc->issues($inv, $kind), 422, 'Fix the e-invoice issues first: ' . implode(' ', $svc->issues($inv, $kind)));

        return response()->json([$svc->payload($inv->load('items', 'client.user'), $kind)], 200, [
            'Content-Disposition' => 'attachment; filename="einvoice-' . str_replace('/', '-', $inv->invoice_no) . '.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Record the IRN and acknowledgement the IRP returned. */
    public function recordIrn(Request $r, string $kind, int $id)
    {
        $inv = $this->find($kind, $id);
        $d = $r->validate(['irn' => ['required', 'regex:/^[a-f0-9]{64}$/i'], 'ack_no' => 'required|digits_between:12,20', 'ack_date' => 'required|date|before_or_equal:now'],
            ['irn.regex' => 'The IRN is the 64-character hash shown by the IRP.', 'ack_no.digits_between' => 'The acknowledgement number is the long number from the IRP.']);
        $inv->update(['irn' => strtolower($d['irn']), 'ack_no' => $d['ack_no'], 'ack_date' => $d['ack_date'], 'einvoice_status' => 'generated', 'einvoice_by' => auth()->id()]);

        return back()->with('success', 'IRN recorded for ' . $inv->invoice_no . '.');
    }

    private function find(string $kind, int $id)
    {
        abort_unless(in_array($kind, ['service', 'product'], true), 404);

        return $kind === 'service' ? ServiceInvoice::findOrFail($id) : Invoice::findOrFail($id);
    }
}
