<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\LeadActivity;
use App\Models\LeadStatus;
use App\Models\Quotation;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Quotation engine (blueprint §18): pulls the approved BOQ version and wraps it with
 * cover letter, scope, exclusions, assumptions, timeline, payment schedule, warranty, variation terms, validity and T&C.
 */
class QuotationController extends Controller
{
    public function index(Request $request)
    {
        $q = Quotation::with(['estimate', 'version'])
            ->when($request->filled('status'), fn ($w) => $request->status === 'expired'
                ? $w->whereIn('status', ['draft', 'sent'])->where('valid_until', '<', today())
                : $w->where('status', $request->status))
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('quotation_no', 'like', '%' . $request->q . '%')
                ->orWhere('subject', 'like', '%' . $request->q . '%')->orWhere('to_name', 'like', '%' . $request->q . '%')->orWhere('to_company', 'like', '%' . $request->q . '%')))
            ->latest('id');

        $all = Quotation::query();
        $decided = (clone $all)->whereIn('status', ['accepted', 'rejected'])->count();

        return view('admin.quotations.index', [
            'quotes' => $q->paginate(20)->withQueryString(),
            'counts' => Quotation::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'stats' => [
                'sent_value' => (clone $all)->where('status', 'sent')->sum('grand_total'),
                'sent' => (clone $all)->where('status', 'sent')->count(),
                'won_value' => (clone $all)->where('status', 'accepted')->sum('grand_total'),
                'hit_rate' => $decided ? round((clone $all)->where('status', 'accepted')->count() / $decided * 100) : null,
                'expiring' => (clone $all)->where('status', 'sent')->whereBetween('valid_until', [today(), today()->addDays(7)])->count(),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $estimate = Estimate::with(['approvedVersion', 'lead', 'client.user'])->findOrFail($request->estimate);
        if (!$estimate->approvedVersion) {
            return redirect()->route('admin.estimates.show', $estimate)->with('error', 'Get a version of this estimate approved before quoting it.');
        }

        $client = $estimate->client;
        $lead = $estimate->lead;
        $prev = $estimate->quotations()->first(); // re-quote: start from the last quotation's wording
        $q = new Quotation([
            'estimate_id' => $estimate->id,
            'to_name' => $client?->user?->name ?? $lead?->name ?? '',
            'to_company' => $client?->company_name ?? $lead?->company_name,
            'to_address' => $client ? collect([$client->address, $client->pincode])->filter()->implode(', ') : ($lead ? collect([$lead->address, $lead->city, $lead->pincode])->filter()->implode(', ') : null),
            'to_state' => $client?->client_state ?? $lead?->state ?? setting('company_state', 'WB'),
            'to_gstin' => $client?->gstin,
            'subject' => 'Quotation for ' . $estimate->title,
            'quotation_date' => today(),
            'valid_until' => today()->addDays(30),
            'gst_rate' => 18,
            'show_rates' => true,
        ] + ($prev ? $prev->only(['cover_letter', 'scope', 'exclusions', 'assumptions', 'timeline', 'payment_schedule', 'warranty', 'variation_terms', 'terms']) : $this->defaults($estimate)));

        return view('admin.quotations.form', ['quotation' => $q, 'estimate' => $estimate, 'version' => $estimate->approvedVersion]);
    }

    public function store(Request $request)
    {
        $estimate = Estimate::with('approvedVersion')->findOrFail($request->estimate_id);
        abort_unless($estimate->approvedVersion, 422, 'No approved version to quote.');

        $q = new Quotation($this->validated($request) + [
            'estimate_id' => $estimate->id, 'estimate_version_id' => $estimate->approved_version_id,
            'lead_id' => $estimate->lead_id, 'client_id' => $estimate->client_id, 'company_id' => $estimate->company_id, 'status' => 'draft',
        ]);
        $q->setRelation('version', $estimate->approvedVersion);
        $q->recalculate();
        $q->save();

        return redirect()->route('admin.quotations.show', $q)->with('success', $q->quotation_no . ' drafted from ' . $estimate->estimate_no . ' V' . $estimate->approvedVersion->version_no . '. Check the preview, then mark it sent.');
    }

    public function show(Quotation $quotation)
    {
        $quotation->load(['estimate.lead', 'version.items', 'creator']);

        return view('admin.quotations.show', ['q' => $quotation, 'groups' => $this->groups($quotation)]);
    }

    public function edit(Quotation $quotation)
    {
        if ($quotation->status !== 'draft') {
            return redirect()->route('admin.quotations.show', $quotation)->with('error', 'Only drafts can be edited. Make a new quotation for a revised offer.');
        }

        return view('admin.quotations.form', ['quotation' => $quotation, 'estimate' => $quotation->estimate, 'version' => $quotation->version]);
    }

    public function update(Request $request, Quotation $quotation)
    {
        abort_unless($quotation->status === 'draft', 422, 'Only drafts can be edited.');
        $quotation->fill($this->validated($request));
        $quotation->recalculate();
        $quotation->save();

        return redirect()->route('admin.quotations.show', $quotation)->with('success', 'Quotation updated.');
    }

    public function pdf(Quotation $quotation)
    {
        $quotation->load(['version.items', 'estimate']);
        $pdf = Pdf::loadView('admin.quotations.pdf', ['q' => $quotation, 'groups' => $this->groups($quotation)])->setPaper('a4');

        return $pdf->download(file_safe($quotation->quotation_no) . '.pdf');
    }

    /** draft -> sent; sent -> accepted / rejected. Keeps the lead and estimate in step. */
    public function status(Request $request, Quotation $quotation)
    {
        $data = $request->validate([
            'status' => 'required|in:sent,accepted,rejected',
            'response_note' => 'nullable|string|max:500',
        ]);
        $allowed = ['draft' => ['sent'], 'sent' => ['accepted', 'rejected']][$quotation->status] ?? [];
        abort_unless(in_array($data['status'], $allowed, true), 422, 'That change is not allowed from ' . $quotation->status . '.');

        DB::transaction(function () use ($quotation, $data) {
            $quotation->update(['status' => $data['status'], 'response_note' => $data['response_note'] ?? $quotation->response_note]
                + ($data['status'] === 'sent' ? ['sent_at' => now()] : ['responded_at' => now()]));

            $estimate = $quotation->estimate;
            $estimate->update(['status' => ['sent' => 'quoted', 'accepted' => 'won', 'rejected' => 'quoted'][$data['status']]]);

            if ($lead = $quotation->lead) {
                $target = ['sent' => 'Quotation Sent', 'accepted' => 'LOI'][$data['status']] ?? null;
                $stage = $target ? LeadStatus::where('name', $target)->first() : null;
                if ($stage && !$lead->isClosed() && ($lead->leadStatus?->position ?? 0) < $stage->position) {
                    $lead->update(['lead_status_id' => $stage->id]);
                }
                LeadActivity::log($lead->id, 'quotation', $data['response_note'] ?? null,
                    'Quotation ' . $quotation->quotation_no . ' ' . $data['status'] . ' · ' . inr($quotation->grand_total));
            }
        });

        $msg = ['sent' => 'Marked as sent - the lead moved to Quotation Sent.', 'accepted' => 'Accepted. The lead moved to LOI - convert it to a client and project when the work order arrives.',
            'rejected' => 'Marked as rejected. Revise the estimate if you want to re-quote.'][$data['status']];

        return redirect()->route('admin.quotations.show', $quotation)->with('success', $msg);
    }

    public function destroy(Quotation $quotation)
    {
        if ($quotation->status !== 'draft') {
            return back()->with('error', 'Only drafts can be deleted - sent quotations are part of the record.');
        }
        $quotation->delete();

        return redirect()->route('admin.quotations.index')->with('success', 'Draft deleted.');
    }

    /* ------------------------------ helpers ------------------------------ */

    /** BOQ lines grouped by WBS section, in order. */
    private function groups(Quotation $q)
    {
        return $q->version->items->groupBy(fn ($i) => $i->wbs_code ?: '—')->map(fn ($g, $code) => [
            'code' => $code, 'name' => $g->first()->wbs_name ?: 'General', 'items' => $g, 'total' => (float) $g->sum('selling_amount'),
        ])->values();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'to_name' => 'required|string|max:255',
            'to_company' => 'nullable|string|max:255',
            'to_address' => 'nullable|string|max:500',
            'to_state' => 'nullable|string|max:50',
            'to_gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'subject' => 'required|string|max:255',
            'quotation_date' => 'required|date',
            'valid_until' => 'required|date|after_or_equal:quotation_date',
            'cover_letter' => 'nullable|string|max:10000',
            'scope' => 'nullable|string|max:10000',
            'exclusions' => 'nullable|string|max:10000',
            'assumptions' => 'nullable|string|max:10000',
            'timeline' => 'nullable|string|max:500',
            'warranty' => 'nullable|string|max:5000',
            'variation_terms' => 'nullable|string|max:5000',
            'terms' => 'nullable|string|max:10000',
            'discount_amount' => 'nullable|numeric|min:0',
            'gst_rate' => 'required|numeric|in:0,5,12,18,28',
            'schedule' => 'array|max:12',
            'schedule.*.milestone' => 'nullable|string|max:255',
            'schedule.*.percent' => 'nullable|numeric|min:0|max:100',
        ], ['to_gstin.regex' => 'That is not a valid GSTIN.', 'valid_until.after_or_equal' => 'Validity must end on or after the quotation date.']);

        $schedule = collect($data['schedule'] ?? [])->filter(fn ($r) => trim((string) ($r['milestone'] ?? '')) !== '' && (float) ($r['percent'] ?? 0) > 0)
            ->map(fn ($r) => ['milestone' => trim($r['milestone']), 'percent' => (float) $r['percent']])->values()->all();
        if ($schedule && abs(array_sum(array_column($schedule, 'percent')) - 100) > 0.01) {
            throw \Illuminate\Validation\ValidationException::withMessages(['schedule' => 'The payment schedule must add up to 100% (it is ' . array_sum(array_column($schedule, 'percent')) . '%).']);
        }
        unset($data['schedule']);
        $data['payment_schedule'] = $schedule;
        $data['discount_amount'] = (float) ($data['discount_amount'] ?? 0);
        $data['show_rates'] = $request->boolean('show_rates');
        $data['to_gstin'] = $data['to_gstin'] ? strtoupper($data['to_gstin']) : null;

        return $data;
    }

    private function defaults(Estimate $e): array
    {
        $company = setting('company_name', 'Chisel & Wood');

        return [
            'cover_letter' => "Thank you for the opportunity to work on {$e->title}. We are pleased to submit our quotation for the design and execution of the works described below.\n\nThe price is built up from the measured bill of quantities that follows, using current material and labour rates. Our team will be happy to walk you through any item.",
            'scope' => 'Supply, fabrication and installation of the items listed in the bill of quantities, including site supervision, protection of finished work and final cleaning before handover.',
            'exclusions' => "Civil and structural changes not listed in the BOQ\nElectrical mains, DG and UPS\nLoose furniture, appliances and décor not listed\nStatutory approvals and society charges",
            'assumptions' => "Site will be handed over clear, with power and water available\nWork hours as permitted by the building / society\nQuantities are measured from the drawings and will be re-measured on site",
            'timeline' => '60 working days from advance and final design sign-off',
            'payment_schedule' => [['milestone' => 'Advance with order', 'percent' => 40], ['milestone' => 'On material delivery to site', 'percent' => 30],
                ['milestone' => 'On installation', 'percent' => 25], ['milestone' => 'On handover', 'percent' => 5]],
            'warranty' => '12 months on workmanship from handover. Manufacturer warranty applies to hardware, fittings and appliances.',
            'variation_terms' => 'Any change in scope, specification or quantity will be priced at BOQ rates where available, otherwise at agreed rates, and carried out only after written approval.',
            'terms' => "Prices are in Indian Rupees and exclude GST, which is charged extra as applicable.\nThis quotation is valid until the date shown.\nPayments by bank transfer to {$company}.\nDelays caused by late payments, approvals or site readiness extend the timeline accordingly.",
        ];
    }
}
