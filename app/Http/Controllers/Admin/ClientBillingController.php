<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ClientRaBill;
use App\Models\Contract;
use App\Models\ServiceInvoice;
use App\Services\ClientBillingService;
use App\Services\FinanceControls;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Client RA bills (blueprint §39) and the collections desk (§40). */
class ClientBillingController extends Controller
{
    public function __construct(private ClientBillingService $billing) {}

    public function index(Request $request)
    {
        $q = ClientRaBill::with(['project', 'client.user', 'invoice'])
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->when($request->filled('project'), fn ($w) => $w->where('project_id', $request->project))
            ->latest('id');
        $live = ClientRaBill::whereNotIn('status', ['draft', 'cancelled']);

        return view('admin.client-billing.index', [
            'bills' => $q->paginate(20)->withQueryString(),
            'contracts' => Contract::with(['project', 'client.user'])->where('status', 'active')->whereNotNull('project_id')->get(),
            'counts' => ClientRaBill::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'stats' => [
                'billed' => (float) (clone $live)->whereNotIn('status', ['submitted', 'disputed'])->sum('gross_amount'),
                'with_client' => (float) ClientRaBill::where('status', 'submitted')->sum('net_receivable'),
                'to_invoice' => (float) ClientRaBill::where('status', 'certified')->sum('net_receivable'),
                'retention' => (float) (clone $live)->whereNotIn('status', ['submitted', 'disputed'])->sum('retention_amount'),
            ],
        ]);
    }

    public function create(Contract $contract)
    {
        abort_unless($contract->project_id && $contract->status === 'active', 422, 'The contract needs an active project.');
        abort_if(ClientRaBill::where('contract_id', $contract->id)->whereIn('status', ['draft', 'submitted', 'disputed'])->exists(), 422,
            'Finish the open bill on this contract first (it is a draft, with the client or disputed).');

        return view('admin.client-billing.form', $this->formData($contract, null));
    }

    public function store(Request $request, Contract $contract)
    {
        $bill = $this->billing->save($contract, $this->validated($request));
        if ($request->boolean('submit')) {
            $this->billing->submit($bill);
        }

        return redirect()->route('admin.client-ra-bills.show', $bill)->with('success', $bill->ra_no . ($request->boolean('submit') ? ' sent to the client for certification.' : ' saved as draft.'));
    }

    public function show(ClientRaBill $clientRaBill)
    {
        $b = $clientRaBill->load(['items', 'contract', 'project', 'client.user', 'invoice.payments.bank', 'creator', 'submitter', 'certifier']);

        return view('admin.client-billing.show', ['b' => $b, 'banks' => Account::money(),
            'history' => ClientRaBill::where('contract_id', $b->contract_id)->whereNotIn('status', ['cancelled'])->orderBy('sequence')->get()]);
    }

    public function edit(ClientRaBill $clientRaBill)
    {
        abort_unless($clientRaBill->isEditable(), 422, 'Only a draft or disputed bill can be changed.');

        return view('admin.client-billing.form', $this->formData($clientRaBill->contract, $clientRaBill->load('items')));
    }

    public function update(Request $request, ClientRaBill $clientRaBill)
    {
        abort_unless($clientRaBill->isEditable(), 422);
        $bill = $this->billing->save($clientRaBill->contract, $this->validated($request), $clientRaBill);
        if ($request->boolean('submit')) {
            $this->billing->submit($bill);
        }

        return redirect()->route('admin.client-ra-bills.show', $bill)->with('success', $bill->ra_no . ' updated' . ($request->boolean('submit') ? ' and sent to the client.' : '.'));
    }

    public function submit(ClientRaBill $clientRaBill)
    {
        $this->billing->submit($clientRaBill);

        return back()->with('success', $clientRaBill->ra_no . ' sent to the client for certification.');
    }

    /** Record certification the client gave outside the portal (email / signed copy). */
    public function certify(Request $request, ClientRaBill $clientRaBill)
    {
        $d = $request->validate(['note' => 'required|string|max:500'], ['note.required' => 'Say how the client certified (e.g. signed copy dated …).']);
        $this->billing->certify($clientRaBill, $request->user(), 'office', $d['note']);

        return back()->with('success', $clientRaBill->ra_no . ' marked certified. Raise the tax invoice next.');
    }

    public function invoice(Request $request, ClientRaBill $clientRaBill)
    {
        $d = $request->validate(['invoice_date' => 'required|date|before_or_equal:today|after_or_equal:' . $clientRaBill->period_to->toDateString()]);
        $inv = $this->billing->invoice($clientRaBill, Carbon::parse($d['invoice_date']));

        return back()->with('success', 'Tax invoice ' . $inv->invoice_no . ' raised for ' . inr($inv->grand_total) . ' and posted to the ledger.');
    }

    public function cancel(ClientRaBill $clientRaBill)
    {
        abort_unless(in_array($clientRaBill->status, ['draft', 'submitted', 'disputed', 'certified'], true), 422, 'An invoiced bill cannot be cancelled - raise a credit note.');
        $clientRaBill->update(['status' => 'cancelled']);

        return redirect()->route('admin.client-ra-bills.index')->with('success', $clientRaBill->ra_no . ' cancelled.');
    }

    /** Receipt against an RA / service tax invoice, with TDS deducted by the client. */
    public function receive(Request $request, ServiceInvoice $serviceInvoice)
    {
        abort_unless($serviceInvoice->is_final && $serviceInvoice->status !== 'cancelled', 422);
        $d = $request->validate([
            'payment_date' => 'required|date|before_or_equal:today', 'amount' => 'required|numeric|min:1', 'tds_amount' => 'nullable|numeric|min:0',
            'mode' => 'required|in:NEFT,RTGS,IMPS,UPI,Cheque,Cash', 'bank_account_id' => 'required|exists:accounts,id',
            'reference' => 'nullable|required_unless:mode,Cash|string|max:80',
        ], ['reference.required_unless' => 'Enter the UTR / cheque number.']);
        $p = $this->billing->receive($serviceInvoice, $d);

        return back()->with('success', 'Receipt ' . $p->receipt_no . ' of ' . inr($p->amount) . ((float) $p->tds_amount ? ' + TDS ' . inr($p->tds_amount) : '') . ' recorded against ' . $serviceInvoice->invoice_no . '.');
    }

    public function releaseRetention(Request $request, Contract $contract)
    {
        $d = $request->validate(['amount' => 'required|numeric|min:1', 'release_date' => 'required|date|before_or_equal:today']);
        $this->billing->releaseRetention($contract, (float) $d['amount'], Carbon::parse($d['release_date']));

        return back()->with('success', inr($d['amount']) . ' of retention released on ' . $contract->contract_no . ' - it is now due from the client.');
    }

    public function collections()
    {
        $retention = Contract::with(['project', 'client.user'])->whereNotNull('project_id')->get()
            ->map(fn ($c) => (object) ['contract' => $c, 'held' => $this->billing->retentionHeld($c), 'due_on' => $c->retentionReleaseDate()])
            ->filter(fn ($r) => $r->held > 0)->values();

        return view('admin.client-billing.collections', app(FinanceControls::class)->collections() + ['banks' => Account::money(), 'retentionContracts' => $retention]);
    }

    private function validated(Request $request): array
    {
        return $request->validate(['period_from' => 'nullable|date', 'period_to' => 'required|date|before_or_equal:today', 'cumulative' => 'required|array',
            'cumulative.*' => 'nullable|numeric|min:0|max:100', 'is_final' => 'nullable|boolean']);
    }

    private function formData(Contract $contract, ?ClientRaBill $bill): array
    {
        $contract->load(['project', 'client.user']);
        $lines = $this->billing->lines($contract, $bill);
        if ($bill) {
            $cur = $bill->items->mapWithKeys(fn ($i) => [($i->variation_id ? 'v' . $i->variation_id : 'w' . $i->wbs_id) => (float) $i->cumulative_pct]);
            foreach ($lines as &$l) {
                $l['suggested_pct'] = $cur[$l['variation_id'] ? 'v' . $l['variation_id'] : 'w' . $l['wbs_id']] ?? $l['suggested_pct'];
            }
            unset($l);
        }
        $last = ClientRaBill::where('contract_id', $contract->id)->whereNotIn('status', ['cancelled'])->when($bill, fn ($q) => $q->where('id', '!=', $bill->id))->max('period_to');

        return ['contract' => $contract, 'bill' => $bill, 'lines' => $lines, 'advance' => $this->billing->advanceAvailable($contract, $bill),
            'periodFrom' => $last ? Carbon::parse($last)->addDay()->toDateString() : $contract->start_date?->toDateString(),
            'previousGross' => (float) ClientRaBill::where('contract_id', $contract->id)->whereNotIn('status', ['cancelled'])->when($bill, fn ($q) => $q->where('id', '!=', $bill->id))->sum('gross_amount')];
    }
}
