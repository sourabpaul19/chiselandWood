<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\ClientRaBill;
use App\Services\ClientBillingService;
use App\Support\Portal;
use Illuminate\Http\Request;

/** Client portal: running bills to certify, and the history of bills, invoices and what is due. */
class ClientRaBillController extends Controller
{
    public function index()
    {
        $bills = ClientRaBill::withoutGlobalScope('company')->with(['project', 'invoice'])->whereIn('project_id', Portal::projectIds())
            ->whereNotIn('status', ['draft', 'cancelled'])->orderByDesc('sequence')->orderByDesc('id')->get();

        return view('client.ra-bills', ['bills' => $bills]);
    }

    public function show(ClientRaBill $bill)
    {
        abort_unless(in_array($bill->project_id, Portal::projectIds(), false) && !in_array($bill->status, ['draft', 'cancelled'], true), 404);

        return view('client.ra-bill', ['b' => $bill->load(['items', 'project', 'contract', 'invoice.payments'])]);
    }

    public function decide(Request $request, ClientRaBill $bill, ClientBillingService $svc)
    {
        abort_unless(in_array($bill->project_id, Portal::projectIds(), false) && $bill->status === 'submitted', 404);
        $d = $request->validate(['decision' => 'required|in:certify,dispute', 'comment' => 'nullable|required_if:decision,dispute|string|max:1000'],
            ['comment.required_if' => 'Tell us which items you do not agree with.']);
        $d['decision'] === 'certify'
            ? $svc->certify($bill, $request->user(), 'portal', $d['comment'] ?? null)
            : $svc->dispute($bill, $request->user(), $d['comment']);

        return back()->with('success', $d['decision'] === 'certify' ? 'Thank you - ' . $bill->ra_no . ' is certified. Our tax invoice will follow.' : 'Noted - our project manager will review the measurements with you.');
    }
}
