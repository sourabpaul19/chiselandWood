<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Tender;
use App\Models\TenderDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Tender register with GO / NO-GO (blueprint §13). Estimation is only allowed after GO. */
class TenderController extends Controller
{
    public function index(Request $request)
    {
        $q = Tender::with(['client.user', 'lead', 'owner'])
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%' . $request->q . '%')
                ->orWhere('tender_no', 'like', '%' . $request->q . '%')->orWhere('reference_no', 'like', '%' . $request->q . '%')
                ->orWhere('client_name', 'like', '%' . $request->q . '%')))
            ->when($request->filled('decision'), fn ($w) => $w->where('decision', $request->decision))
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->orderByRaw("status = 'open' DESC")->orderByRaw('submission_deadline IS NULL')->orderBy('submission_deadline');

        $open = Tender::where('status', 'open');
        $decided = Tender::whereIn('status', ['won', 'lost']);

        return view('admin.tenders.index', [
            'tenders' => $q->paginate(20)->withQueryString(),
            'stats' => [
                'open' => (clone $open)->count(),
                'open_value' => (clone $open)->where('decision', '!=', 'no_go')->sum('tender_value'),
                'awaiting' => Tender::where('decision', 'pending')->where('status', 'open')->count(),
                'due_week' => (clone $open)->where('decision', 'go')->whereBetween('submission_deadline', [now(), now()->addDays(7)->endOfDay()])->count(),
                'emd_locked' => Tender::where('emd_status', 'paid')->sum('emd_amount'),
                'win_rate' => ($d = (clone $decided)->count()) ? round(Tender::where('status', 'won')->count() / $d * 100) : null,
            ],
        ]);
    }

    public function create(Request $request)
    {
        $tender = new Tender(['emd_status' => 'pending', 'decision' => 'pending', 'status' => 'open', 'owner_user_id' => auth()->id()]);
        if ($lead = Lead::find($request->lead)) {
            $tender->fill(['lead_id' => $lead->id, 'client_id' => $lead->client_id, 'title' => $lead->project_name ?: ($lead->company_name ?: $lead->name),
                'client_name' => $lead->company_name ?: $lead->name, 'location' => $lead->city, 'tender_value' => $lead->estimated_value,
                'competition' => $lead->competition, 'probability' => $lead->probability]);
        }

        return view('admin.tenders.form', $this->formData($tender));
    }

    public function store(Request $request)
    {
        $tender = Tender::create($this->validated($request));
        if ($tender->lead_id) {
            LeadActivity::log($tender->lead_id, 'note', 'Tender ' . $tender->tender_no . ' registered: ' . $tender->title, 'Tender registered');
        }

        return redirect()->route('admin.tenders.show', $tender)->with('success', 'Tender ' . $tender->tender_no . ' registered. Record the GO / NO-GO decision before estimating.');
    }

    public function show(Tender $tender)
    {
        $tender->load(['client.user', 'lead.leadStatus', 'owner', 'decider', 'documents.uploader', 'estimates.currentVersion']);

        return view('admin.tenders.show', ['tender' => $tender]);
    }

    public function edit(Tender $tender)
    {
        return view('admin.tenders.form', $this->formData($tender));
    }

    public function update(Request $request, Tender $tender)
    {
        $tender->update($this->validated($request, $tender));

        return redirect()->route('admin.tenders.show', $tender)->with('success', 'Tender updated.');
    }

    /** GO / NO-GO with a recorded reason (needs tenders.approve). */
    public function decide(Request $request, Tender $tender)
    {
        $data = $request->validate([
            'decision' => 'required|in:go,no_go',
            'decision_reason' => 'required|string|min:10|max:2000',
        ], ['decision_reason.required' => 'Record why - this is the audit trail for the decision.', 'decision_reason.min' => 'Give a little more detail on the reason.']);

        $tender->update($data + ['decided_by' => auth()->id(), 'decided_at' => now(), 'status' => $data['decision'] === 'no_go' ? 'dropped' : 'open']);
        if ($tender->lead_id) {
            LeadActivity::log($tender->lead_id, 'note', 'Reason: ' . $data['decision_reason'], 'Tender ' . ($data['decision'] === 'go' ? 'GO' : 'NO-GO'));
        }

        return redirect()->route('admin.tenders.show', $tender)->with('success', $data['decision'] === 'go'
            ? 'GO recorded - estimation can start.' : 'NO-GO recorded. The tender is closed as dropped.');
    }

    /** Submitted / won / lost. */
    public function result(Request $request, Tender $tender)
    {
        $data = $request->validate([
            'status' => 'required|in:submitted,won,lost',
            'quoted_value' => 'nullable|numeric|min:0',
            'result_notes' => 'nullable|string|max:500',
            'emd_status' => 'nullable|in:not_required,pending,paid,refunded,forfeited',
        ]);
        abort_if($tender->decision !== 'go', 422, 'Only a GO tender can be submitted.');
        $tender->update(array_filter($data, fn ($v) => $v !== null));

        return redirect()->route('admin.tenders.show', $tender)->with('success', 'Tender marked ' . $data['status'] . '.');
    }

    public function destroy(Tender $tender)
    {
        $tender->delete();

        return redirect()->route('admin.tenders.index')->with('success', 'Tender ' . $tender->tender_no . ' moved to trash.');
    }

    /* ------------------------------ Documents ------------------------------ */

    public function upload(Request $request, Tender $tender)
    {
        $request->validate([
            'type' => ['required', Rule::in(array_keys(Tender::DOC_TYPES))],
            'title' => 'nullable|string|max:255',
            'files' => 'required|array|max:10',
            'files.*' => 'file|max:20480|mimes:pdf,xls,xlsx,csv,doc,docx,dwg,dxf,jpg,jpeg,png,zip',
        ], ['files.*.max' => 'Each file can be up to 20 MB.', 'files.*.mimes' => 'Allowed: PDF, Excel, Word, CAD (DWG/DXF), images and ZIP.']);

        foreach ($request->file('files') as $file) {
            $tender->documents()->create([
                'type' => $request->type,
                'title' => $request->title ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'path' => $file->store('tenders/' . $tender->id, 'local'),
                'original_name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'uploaded_by' => auth()->id(),
            ]);
        }

        return redirect(route('admin.tenders.show', $tender) . '#documents')->with('success', count($request->file('files')) . ' file(s) uploaded.');
    }

    public function download(TenderDocument $document)
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function deleteDocument(TenderDocument $document)
    {
        Storage::disk('local')->delete($document->path);
        $document->delete();

        return redirect(route('admin.tenders.show', $document->tender_id) . '#documents')->with('success', 'File removed.');
    }

    /* ------------------------------ helpers ------------------------------ */

    private function formData(Tender $tender): array
    {
        return [
            'tender' => $tender,
            'clients' => Client::with('user:id,name')->orderBy('company_name')->get(['id', 'user_id', 'company_name']),
            'leads' => Lead::whereNull('converted_at')->orderByDesc('id')->get(['id', 'lead_id', 'name', 'company_name', 'project_name']),
            'owners' => User::where('role', 'admin')->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function validated(Request $request, ?Tender $tender = null): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'reference_no' => 'nullable|string|max:100',
            'lead_id' => 'nullable|exists:leads,id',
            'client_id' => 'nullable|exists:clients,id',
            'client_name' => 'nullable|required_without:client_id|string|max:255',
            'location' => 'nullable|string|max:255',
            'tender_value' => 'nullable|numeric|min:0|max:99999999999',
            'submission_deadline' => 'nullable|date',
            'pre_bid_date' => 'nullable|date',
            'emd_amount' => 'nullable|numeric|min:0',
            'emd_mode' => ['nullable', Rule::in(Tender::EMD_MODES)],
            'emd_status' => 'required|in:not_required,pending,paid,refunded,forfeited',
            'security_deposit_pct' => 'nullable|numeric|min:0|max:100',
            'validity_days' => 'nullable|integer|min:1|max:730',
            'payment_terms' => 'nullable|string|max:500',
            'expected_margin_pct' => 'nullable|numeric|min:-100|max:100',
            'competition' => 'nullable|string|max:500',
            'risk_level' => 'nullable|in:low,medium,high',
            'risk_notes' => 'nullable|string|max:5000',
            'probability' => 'nullable|integer|min:0|max:100',
            'owner_user_id' => 'nullable|exists:users,id',
        ], ['client_name.required_without' => 'Pick a client or type the client\'s name.']);

        return $data;
    }
}
