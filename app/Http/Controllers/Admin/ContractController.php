<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BillingMilestone;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Invoice;
use App\Models\ProjectType;
use App\Models\Quotation;
use App\Models\ServiceInvoice;
use App\Models\Staff;
use App\Models\User;
use App\Services\ContractAlerts;
use App\Services\ContractService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Contract register (blueprint §19) and contract -> project (§20). */
class ContractController extends Controller
{
    public function __construct(private ContractService $service) {}

    public function index(Request $request)
    {
        $q = Contract::with(['client.user', 'project', 'variations'])
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%' . $request->q . '%')
                ->orWhere('contract_no', 'like', '%' . $request->q . '%')->orWhere('client_reference', 'like', '%' . $request->q . '%')))
            ->orderByRaw("FIELD(status, 'draft', 'active', 'completed', 'closed', 'terminated')")->latest('contract_date');

        $active = Contract::where('status', 'active')->get();
        $alerts = ContractAlerts::all();

        return view('admin.contracts.index', [
            'contracts' => $q->paginate(20)->withQueryString(),
            'counts' => Contract::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'alerts' => $alerts,
            'stats' => [
                'active' => $active->count(),
                'value' => $active->sum(fn ($c) => $c->revisedValue()),
                'variations' => (float) DB::table('variations')->where('status', 'approved')->whereNull('deleted_at')
                    ->whereIn('contract_id', $active->pluck('id'))->sum('amount'),
                'retention' => $active->sum(fn ($c) => $c->retentionAmount()),
                'urgent' => $alerts->where('days', '<=', 7)->count(),
            ],
            'awaiting' => Quotation::with('estimate')->where('status', 'accepted')->whereNotIn('id', Contract::whereNotNull('quotation_id')->select('quotation_id'))->get(),
        ]);
    }

    public function create(Request $request)
    {
        $c = new Contract(['contract_type' => 'work_order', 'contract_date' => today(), 'gst_rate' => 18, 'status' => 'draft', 'warranty_months' => 12]);
        $quote = Quotation::with(['estimate.lead', 'estimate.client', 'version'])->find($request->quotation);
        if ($quote) {
            $lead = $quote->estimate->lead;
            $c->fill([
                'title' => $quote->estimate->title, 'quotation_id' => $quote->id, 'estimate_id' => $quote->estimate_id,
                'estimate_version_id' => $quote->estimate_version_id, 'lead_id' => $quote->lead_id,
                'client_id' => $quote->client_id ?? $quote->estimate->client_id ?? $lead?->client_id ?? ($lead?->converted_type === 'client' ? $lead->converted_id : null),
                'contract_value' => $quote->subtotal, 'gst_rate' => $quote->gst_rate,
                'advance_pct' => collect($quote->payment_schedule ?? [])->first()['percent'] ?? null,
                'start_date' => today()->addDays(7),
                'payment_terms' => collect($quote->payment_schedule ?? [])->map(fn ($r) => $r['percent'] . '% ' . $r['milestone'])->implode("\n"),
                'variation_rules' => $quote->variation_terms,
            ]);
            if ($quote->timeline && preg_match('/(\d+)\s*(working\s*)?days/i', $quote->timeline, $m)) {
                $c->completion_date = today()->addDays(7 + (int) round($m[1] * (empty($m[2]) ? 1 : 1.2)));
            }
        }

        return view('admin.contracts.form', $this->formData($c) + ['quote' => $quote]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $contract = Contract::create($data + ['status' => 'draft']);

        if ($request->boolean('activate') && !$request->user()->hasPermission('contracts.approve')) {
            return redirect()->route('admin.contracts.show', $contract)->with('success', $contract->contract_no
                . ' saved as draft. Activating it creates the project - someone with contract approval rights (Director) has to do that.');
        }
        if ($request->boolean('activate')) {
            $project = $this->service->createProject($contract, $this->projectOptions($request));

            return redirect()->route('admin.projects.show', $project)->with('success', $contract->contract_no . ' signed and project ' . $project->project_id
                . ' created with its WBS, budget, billing schedule and procurement plan.');
        }

        return redirect()->route('admin.contracts.show', $contract)->with('success', $contract->contract_no . ' saved as draft. Upload the signed documents, then activate it to create the project.');
    }

    public function show(Contract $contract)
    {
        $contract->load(['client.user', 'lead', 'quotation', 'estimate', 'estimateVersion', 'project', 'documents.uploader', 'milestones', 'variations.creator', 'creator']);
        $invoices = $contract->client_id ? ServiceInvoice::where('client_id', $contract->client_id)->where('is_final', 1)->where('status', '!=', 'cancelled')->latest('id')->get(['id', 'invoice_no', 'grand_total', 'project_id'])
            ->map(fn ($i) => ['key' => 'service:' . $i->id, 'label' => $i->invoice_no . ' · ' . inr($i->grand_total) . ' (service)'])
            ->merge(Invoice::where('client_id', $contract->client_id)->where('is_final', 1)->where('status', '!=', 'cancelled')->latest('id')->get(['id', 'invoice_no', 'grand_total'])
                ->map(fn ($i) => ['key' => 'product:' . $i->id, 'label' => $i->invoice_no . ' · ' . inr($i->grand_total) . ' (goods)'])) : collect();

        return view('admin.contracts.show', [
            'contract' => $contract,
            'alerts' => ContractAlerts::all($contract->id),
            'invoices' => $invoices,
            'projectTypes' => ProjectType::orderBy('name')->get(['id', 'name']),
            'managers' => User::where('role', 'admin')->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'staff' => Staff::with('user:id,name')->where('status', 'active')->get(['id', 'user_id']),
        ]);
    }

    public function edit(Contract $contract)
    {
        return view('admin.contracts.form', $this->formData($contract) + ['quote' => $contract->quotation]);
    }

    public function update(Request $request, Contract $contract)
    {
        $data = $this->validated($request, $contract);
        if ($contract->status !== 'draft') {
            unset($data['client_id']); // the client of a live contract cannot change
        }
        $contract->update($data);
        if ($contract->project) {
            $contract->project->update(array_filter(['estimated_end_date' => $contract->completion_date, 'retention_pct' => $contract->retention_pct,
                'advance_pct' => $contract->advance_pct], fn ($v) => $v !== null));
        }

        return redirect()->route('admin.contracts.show', $contract)->with('success', 'Contract updated.');
    }

    /** Activate a draft: create the project from it (blueprint §20). */
    public function activate(Request $request, Contract $contract)
    {
        $request->validate(['project_type_id' => 'nullable|exists:project_types,id', 'project_manager_id' => 'nullable|exists:users,id',
            'project_director_id' => 'nullable|exists:users,id', 'staff_ids' => 'array', 'staff_ids.*' => 'exists:staff,id']);
        if ($contract->status !== 'draft' || $contract->project_id) {
            return back()->with('error', 'This contract is already active.');
        }
        $project = $this->service->createProject($contract, $this->projectOptions($request));

        return redirect()->route('admin.projects.show', $project)->with('success', $contract->contract_no . ' is active. Project ' . $project->project_id
            . ' created with ' . $project->wbs()->count() . ' WBS lines, ' . $project->milestones()->count() . ' billing milestones and '
            . $project->procurementPlan()->count() . ' procurement plan items.');
    }

    /** Handover / close / terminate. */
    public function status(Request $request, Contract $contract)
    {
        $data = $request->validate(['status' => 'required|in:completed,closed,terminated', 'handover_date' => 'nullable|required_if:status,completed|date']);
        $contract->update($data);
        if ($data['status'] === 'completed' && $contract->project) {
            $done = \App\Models\ProjectStatus::where('name', 'Completed')->value('id');
            $contract->project->update(array_filter(['actual_end_date' => $data['handover_date'], 'project_status_id' => $done, 'progress' => 100]));
        }

        return back()->with('success', 'Contract marked ' . $data['status'] . '.'
            . ($data['status'] === 'completed' && $contract->warrantyExpiry() ? ' Warranty runs to ' . $contract->warrantyExpiry()->format('d M Y') . '.' : ''));
    }

    public function destroy(Contract $contract)
    {
        if ($contract->status !== 'draft') {
            return back()->with('error', 'Only draft contracts can be deleted. Terminate or close a live one instead.');
        }
        $contract->delete();

        return redirect()->route('admin.contracts.index')->with('success', 'Draft contract deleted.');
    }

    /* ------------------------------ Documents ------------------------------ */

    public function upload(Request $request, Contract $contract)
    {
        $request->validate([
            'type' => ['required', Rule::in(array_keys(Contract::DOC_TYPES))],
            'title' => 'nullable|string|max:255',
            'files' => 'required|array|max:10',
            'files.*' => 'file|max:20480|mimes:pdf,xls,xlsx,doc,docx,dwg,dxf,jpg,jpeg,png,zip',
        ]);
        foreach ($request->file('files') as $file) {
            $contract->documents()->create([
                'type' => $request->type, 'title' => $request->title ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'path' => $file->store('contracts/' . $contract->id, 'local'), 'original_name' => $file->getClientOriginalName(),
                'size' => $file->getSize(), 'uploaded_by' => auth()->id(),
            ]);
        }

        return redirect(route('admin.contracts.show', $contract) . '#documents')->with('success', count($request->file('files')) . ' file(s) uploaded.');
    }

    public function download(ContractDocument $document)
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function deleteDocument(ContractDocument $document)
    {
        Storage::disk('local')->delete($document->path);
        $document->delete();

        return redirect(route('admin.contracts.show', $document->contract_id) . '#documents')->with('success', 'File removed.');
    }

    /* ------------------------------ Billing schedule ------------------------------ */

    public function storeMilestone(Request $request, Contract $contract)
    {
        $data = $this->milestoneData($request, $contract);
        $contract->milestones()->create($data + ['project_id' => $contract->project_id, 'sequence' => (int) $contract->milestones()->max('sequence') + 1]);

        return redirect(route('admin.contracts.show', $contract) . '#billing')->with('success', 'Billing milestone added.');
    }

    public function updateMilestone(Request $request, BillingMilestone $milestone)
    {
        $contract = $milestone->contract;
        $data = $this->milestoneData($request, $contract);

        // Linking an invoice tags it to the project and moves the milestone on
        if ($request->filled('invoice')) {
            [$type, $id] = explode(':', $request->invoice) + [null, null];
            $model = $type === 'product' ? Invoice::find($id) : ServiceInvoice::find($id);
            abort_unless($model && (int) $model->client_id === (int) $contract->client_id, 422, 'That invoice belongs to another client.');
            $model->update(['project_id' => $contract->project_id]);
            $data += ['invoice_type' => $type, 'invoice_id' => $model->id];
            if (in_array($data['status'], ['planned', 'due'], true)) {
                $data['status'] = $model->payment_status === 'paid' ? 'paid' : 'invoiced';
            }
        } elseif ($request->has('invoice') && $request->invoice === '') {
            $data += ['invoice_type' => null, 'invoice_id' => null];
        }
        $milestone->update($data);

        return redirect(route('admin.contracts.show', $contract) . '#billing')->with('success', 'Milestone “' . $milestone->milestone . '” updated.');
    }

    public function destroyMilestone(BillingMilestone $milestone)
    {
        abort_if($milestone->invoice_id, 422, 'This milestone is invoiced - unlink the invoice first.');
        $id = $milestone->contract_id;
        $milestone->delete();

        return redirect(route('admin.contracts.show', $id) . '#billing')->with('success', 'Milestone removed.');
    }

    private function milestoneData(Request $request, Contract $contract): array
    {
        $data = $request->validate([
            'milestone' => 'required|string|max:255',
            'percent' => 'nullable|numeric|min:0|max:100',
            'amount' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
            'status' => 'required|in:planned,due,invoiced,paid',
            'notes' => 'nullable|string|max:255',
        ]);
        // Either side can be typed - fill the other from the contract value
        $value = $contract->revisedValue();
        if (($data['amount'] ?? null) === null && ($data['percent'] ?? null) !== null) {
            $data['amount'] = round($value * $data['percent'] / 100, 2);
        } elseif (($data['percent'] ?? null) === null && ($data['amount'] ?? null) !== null && $value > 0) {
            $data['percent'] = round($data['amount'] / $value * 100, 2);
        }
        $data['amount'] = (float) ($data['amount'] ?? 0);
        $data['percent'] = (float) ($data['percent'] ?? 0);

        return $data;
    }

    /* ------------------------------ helpers ------------------------------ */

    private function projectOptions(Request $request): array
    {
        return $request->only(['project_type_id', 'project_manager_id', 'project_director_id', 'staff_ids']);
    }

    private function formData(Contract $c): array
    {
        return [
            'contract' => $c,
            'clients' => Client::with('user:id,name')->orderBy('company_name')->get(['id', 'user_id', 'company_name']),
            'projectTypes' => ProjectType::orderBy('name')->get(['id', 'name']),
            'managers' => User::where('role', 'admin')->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'staff' => Staff::with('user:id,name')->where('status', 'active')->get(['id', 'user_id']),
        ];
    }

    private function validated(Request $request, ?Contract $contract = null): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'contract_type' => ['required', Rule::in(array_keys(Contract::TYPES))],
            'client_reference' => 'nullable|string|max:100',
            'client_id' => ($contract && $contract->status !== 'draft' ? 'nullable' : 'required') . '|exists:clients,id',
            'quotation_id' => 'nullable|exists:quotations,id',
            'estimate_id' => 'nullable|exists:estimates,id',
            'estimate_version_id' => 'nullable|exists:estimate_versions,id',
            'lead_id' => 'nullable|exists:leads,id',
            'contract_date' => 'required|date',
            'start_date' => 'nullable|date',
            'completion_date' => 'nullable|date|after_or_equal:start_date',
            'contract_value' => 'required|numeric|min:1|max:99999999999',
            'gst_rate' => 'required|numeric|in:0,5,12,18,28',
            'advance_pct' => 'nullable|numeric|min:0|max:100',
            'retention_pct' => 'nullable|numeric|min:0|max:25',
            'retention_release_days' => 'nullable|integer|min:0|max:1095',
            'ld_pct_per_week' => 'nullable|numeric|min:0|max:10',
            'ld_cap_pct' => 'nullable|numeric|min:0|max:100',
            'security_deposit_pct' => 'nullable|numeric|min:0|max:25',
            'performance_guarantee_amount' => 'nullable|numeric|min:0',
            'pg_expiry_date' => 'nullable|date',
            'insurance_policy' => 'nullable|string|max:120',
            'insurance_expiry_date' => 'nullable|date',
            'warranty_months' => 'nullable|integer|min:0|max:120',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',
            'payment_terms' => 'nullable|string|max:5000',
            'variation_rules' => 'nullable|string|max:5000',
        ], ['client_id.required' => 'Pick the client. If the lead is not a client yet, convert it from the lead page first.',
            'completion_date.after_or_equal' => 'Completion cannot be before the start.']);
        $data['allow_variation_before_approval'] = $request->boolean('allow_variation_before_approval');

        return $data;
    }
}
