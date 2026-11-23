<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Client;
use App\Models\CostCode;
use App\Models\Estimate;
use App\Models\EstimateVersion;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadStatus;
use App\Models\Tender;
use App\Models\User;
use App\Models\WbsTemplate;
use App\Services\ApprovalService;
use App\Services\EstimateCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Estimates & BOQ (blueprint §14, §15, §17).
 * Each estimate has versions V1, V2 … - a version is edited while draft, frozen once sent for approval,
 * and revised by copying it into a new version with a recorded reason.
 */
class EstimateController extends Controller
{
    public function __construct(private EstimateCalculator $calc, private ApprovalService $approvals) {}

    public function index(Request $request)
    {
        $q = Estimate::with(['currentVersion', 'approvedVersion', 'lead', 'client.user', 'tender', 'owner'])
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%' . $request->q . '%')->orWhere('estimate_no', 'like', '%' . $request->q . '%')))
            ->latest('id');

        $all = Estimate::with('currentVersion')->get();
        $open = $all->whereIn('status', ['draft', 'in_approval', 'approved', 'quoted']);

        return view('admin.estimates.index', [
            'estimates' => $q->paginate(20)->withQueryString(),
            'counts' => $all->countBy('status'),
            'stats' => [
                'pipeline' => $open->sum(fn ($e) => (float) $e->currentVersion?->selling_value),
                'in_approval' => $all->where('status', 'in_approval')->count(),
                'avg_margin' => ($s = $open->sum(fn ($e) => (float) $e->currentVersion?->selling_value)) > 0
                    ? round($open->sum(fn ($e) => $e->currentVersion?->marginAmount() ?? 0) / $s * 100, 1) : null,
                'won' => $all->where('status', 'won')->sum(fn ($e) => (float) $e->currentVersion?->selling_value),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $e = new Estimate(['owner_user_id' => auth()->id()]);
        $tender = Tender::find($request->tender);
        if ($tender) {
            if ($tender->decision !== 'go') {
                return redirect()->route('admin.tenders.show', $tender)->with('success', 'Record a GO decision before estimating this tender.');
            }
            $e->fill(['tender_id' => $tender->id, 'lead_id' => $tender->lead_id, 'client_id' => $tender->client_id, 'title' => $tender->title, 'site_location' => $tender->location]);
        } elseif ($lead = Lead::find($request->lead)) {
            $e->fill(['lead_id' => $lead->id, 'client_id' => $lead->client_id, 'title' => $lead->project_name ?: (($lead->property_type ?: 'Interior') . ' - ' . ($lead->company_name ?: $lead->name)),
                'site_location' => collect([$lead->address, $lead->city])->filter()->implode(', '), 'area_sqft' => $lead->area_sqft]);
        } elseif ($client = Client::find($request->client)) {
            $e->fill(['client_id' => $client->id]);
        }

        return view('admin.estimates.create', [
            'estimate' => $e,
            'leads' => Lead::whereNull('converted_at')->orderByDesc('id')->get(['id', 'lead_id', 'name', 'company_name', 'project_name']),
            'clients' => Client::with('user:id,name')->orderBy('company_name')->get(['id', 'user_id', 'company_name']),
            'tenders' => Tender::where('decision', 'go')->where('status', 'open')->get(['id', 'tender_no', 'title']),
            'owners' => User::where('role', 'admin')->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'templates' => WbsTemplate::withCount('items')->orderByDesc('is_default')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'lead_id' => 'nullable|exists:leads,id',
            'tender_id' => 'nullable|exists:tenders,id',
            'client_id' => 'nullable|exists:clients,id',
            'site_location' => 'nullable|string|max:255',
            'area_sqft' => 'nullable|integer|min:1|max:10000000',
            'owner_user_id' => 'nullable|exists:users,id',
            'site_overhead_pct' => 'required|numeric|min:0|max:50',
            'corporate_overhead_pct' => 'required|numeric|min:0|max:50',
            'contingency_pct' => 'required|numeric|min:0|max:50',
            'margin_pct' => 'required|numeric|min:-50|max:200',
            'wbs_template_id' => 'nullable|exists:wbs_templates,id',
        ]);
        if (!empty($data['tender_id']) && Tender::find($data['tender_id'])->decision !== 'go') {
            throw ValidationException::withMessages(['tender_id' => 'That tender has no GO decision yet.']);
        }

        $estimate = DB::transaction(function () use ($data) {
            $est = Estimate::create(collect($data)->only(['title', 'lead_id', 'tender_id', 'client_id', 'site_location', 'area_sqft', 'owner_user_id'])->all() + ['status' => 'draft']);
            $v = $est->versions()->create(collect($data)->only(['site_overhead_pct', 'corporate_overhead_pct', 'contingency_pct', 'margin_pct'])->all()
                + ['version_no' => 1, 'reason' => 'First estimate', 'status' => 'draft', 'created_by' => auth()->id()]);
            $est->update(['current_version_id' => $v->id]);

            // Optional starter lines: one heading line per WBS template item
            if (!empty($data['wbs_template_id'])) {
                foreach (WbsTemplate::with('items')->find($data['wbs_template_id'])->items as $i => $w) {
                    $v->items()->create(['sort' => $i + 1, 'wbs_code' => $w->code, 'wbs_name' => $w->name, 'cost_code_id' => $w->cost_code_id,
                        'name' => $w->name . ' works', 'quantity' => 0, 'uom' => 'lot', 'markup_pct' => $data['margin_pct']]);
                }
                $this->calc->renumber($v);
            }

            return $est;
        });

        if ($estimate->lead_id) {
            $lead = $estimate->lead;
            $stage = LeadStatus::where('name', 'Estimation')->first();
            if ($stage && !$lead->isClosed() && ($lead->leadStatus?->position ?? 0) < $stage->position) {
                $lead->update(['lead_status_id' => $stage->id]);
            }
            LeadActivity::log($lead->id, 'note', 'Estimate ' . $estimate->estimate_no . ' started: ' . $estimate->title, 'Estimate started');
        }

        return redirect()->route('admin.estimates.show', $estimate)->with('success', $estimate->estimate_no . ' created. Add BOQ lines below.');
    }

    public function show(Request $request, Estimate $estimate)
    {
        $estimate->load(['versions.creator', 'lead.leadStatus', 'client.user', 'tender', 'owner', 'quotations']);
        $version = $request->filled('v') ? $estimate->versions->firstWhere('version_no', (int) $request->v) : null;
        $version ??= $estimate->versions->firstWhere('id', $estimate->current_version_id) ?? $estimate->versions->last();
        abort_unless($version, 404);
        $version->load('items.costCode');

        $byWbs = $version->items->groupBy(fn ($i) => $i->wbs_code ?: '—')->map(fn ($g) => [
            'name' => $g->first()->wbs_name ?: 'General', 'cost' => $g->sum('cost_amount'), 'sell' => $g->sum('selling_amount'), 'lines' => $g->count(),
        ]);
        $cost = [
            'Material' => $version->items->sum(fn ($i) => (float) $i->material_rate * (1 + (float) $i->wastage_pct / 100) * (float) $i->quantity),
            'Labour' => $version->items->sum(fn ($i) => (float) $i->labour_rate * (float) $i->quantity),
            'Subcontract' => $version->items->sum(fn ($i) => (float) $i->subcontract_rate * (float) $i->quantity),
            'Transport & equipment' => $version->items->sum(fn ($i) => (float) $i->transport_rate * (float) $i->quantity),
        ];
        $cost['Overheads & contingency'] = (float) $version->total_cost - array_sum($cost);

        $approval = $this->approvals->latestFor('estimate', $version->id);

        return view('admin.estimates.show', [
            'estimate' => $estimate,
            'version' => $version,
            'editable' => $version->isEditable() && $version->id === $estimate->current_version_id && auth()->user()->hasPermission('estimates.edit'),
            'byWbs' => $byWbs,
            'costSplit' => $cost,
            'approval' => $approval,
            'canDecide' => $approval && ($this->approvals->canAct($approval, auth()->user()) || auth()->user()->isSuperAdmin()),
            'costCodes' => CostCode::options(),
            'wbsOptions' => $this->wbsOptions($estimate),
        ]);
    }

    /** Save the BOQ grid (all lines + overhead %) of the current draft version. */
    public function saveItems(Request $request, Estimate $estimate)
    {
        $v = $estimate->currentVersion;
        abort_unless($v && $v->isEditable(), 422, 'This version is frozen. Create a revision to change it.');

        $rows = collect($request->input('items', []))->filter(fn ($r) => trim((string) ($r['name'] ?? '')) !== '')->values();
        $request->merge(['items' => $rows->all()]);
        $request->validate([
            'site_overhead_pct' => 'required|numeric|min:0|max:50',
            'corporate_overhead_pct' => 'required|numeric|min:0|max:50',
            'contingency_pct' => 'required|numeric|min:0|max:50',
            'margin_pct' => 'required|numeric|min:-50|max:200',
            'items' => 'array|max:1000',
            'items.*.name' => 'required|string|max:255',
            'items.*.description' => 'nullable|string|max:2000',
            'items.*.specification' => 'nullable|string|max:500',
            'items.*.wbs_code' => 'nullable|string|max:20',
            'items.*.cost_code_id' => 'nullable|exists:cost_codes,id',
            'items.*.rate_item_id' => 'nullable|exists:rate_items,id',
            'items.*.quantity' => 'required|numeric|min:0|max:99999999',
            'items.*.uom' => 'nullable|string|max:20',
            'items.*.material_rate' => 'nullable|numeric|min:0|max:99999999',
            'items.*.wastage_pct' => 'nullable|numeric|min:0|max:100',
            'items.*.labour_rate' => 'nullable|numeric|min:0|max:99999999',
            'items.*.subcontract_rate' => 'nullable|numeric|min:0|max:99999999',
            'items.*.transport_rate' => 'nullable|numeric|min:0|max:99999999',
            'items.*.markup_pct' => 'nullable|numeric|min:-50|max:500',
        ], ['items.*.name.required' => 'Every BOQ line needs an item name.']);

        $wbsNames = collect($this->wbsOptions($estimate))->pluck('name', 'code');
        DB::transaction(function () use ($request, $v, $rows, $wbsNames) {
            $v->update($request->only(['site_overhead_pct', 'corporate_overhead_pct', 'contingency_pct', 'margin_pct']));
            $v->items()->delete();
            foreach ($rows as $i => $r) {
                $v->items()->create([
                    'sort' => $i + 1,
                    'wbs_code' => $r['wbs_code'] ?? null,
                    'wbs_name' => !empty($r['wbs_code']) ? ($wbsNames[$r['wbs_code']] ?? ($r['wbs_name'] ?? null)) : null,
                    'cost_code_id' => $r['cost_code_id'] ?? null,
                    'rate_item_id' => $r['rate_item_id'] ?? null,
                    'name' => trim($r['name']),
                    'description' => $r['description'] ?? null,
                    'specification' => $r['specification'] ?? null,
                    'quantity' => (float) ($r['quantity'] ?? 0),
                    'uom' => $r['uom'] ?? null,
                    'material_rate' => (float) ($r['material_rate'] ?? 0),
                    'wastage_pct' => (float) ($r['wastage_pct'] ?? 0),
                    'labour_rate' => (float) ($r['labour_rate'] ?? 0),
                    'subcontract_rate' => (float) ($r['subcontract_rate'] ?? 0),
                    'transport_rate' => (float) ($r['transport_rate'] ?? 0),
                    'markup_pct' => ($r['markup_pct'] ?? '') === '' ? (float) $request->margin_pct : (float) $r['markup_pct'],
                ]);
            }
            $v->refresh();
            $this->calc->renumber($v);
            $this->calc->recalc($v);
        });

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'version' => $v->fresh()->only(['direct_cost', 'total_cost', 'selling_value'])]);
        }

        return redirect()->route('admin.estimates.show', $estimate)->with('success', 'BOQ saved - ' . $rows->count() . ' lines, selling value ' . inr($v->fresh()->selling_value) . '.');
    }

    /** Header details (title, links, owner). */
    public function update(Request $request, Estimate $estimate)
    {
        $estimate->update($request->validate([
            'title' => 'required|string|max:255',
            'site_location' => 'nullable|string|max:255',
            'area_sqft' => 'nullable|integer|min:1|max:10000000',
            'owner_user_id' => 'nullable|exists:users,id',
        ]));

        return back()->with('success', 'Estimate details saved.');
    }

    /** New version from the current one, with the reason recorded (blueprint §15: never overwrite). */
    public function revise(Request $request, Estimate $estimate)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:500'], ['reason.required' => 'Say why the estimate is being revised.']);
        $open = ApprovalRequest::where('document_type', 'estimate')->where('document_id', $estimate->current_version_id)->where('status', 'pending')->first();
        if ($open) {
            $this->approvals->cancel($open, auth()->user());
        }
        $v = $this->calc->revise($estimate, $data['reason']);

        return redirect()->route('admin.estimates.show', $estimate)->with('success', 'Version V' . $v->version_no . ' created from V' . ($v->version_no - 1) . '. Make your changes and send it for approval.');
    }

    /** Send the current version for pricing approval. */
    public function submit(Estimate $estimate)
    {
        $v = $estimate->currentVersion;
        if (!$v || !$v->isEditable()) {
            return back()->with('error', 'This version is not a draft.');
        }
        if ($v->items()->count() === 0 || (float) $v->selling_value <= 0) {
            return back()->with('error', 'Add priced BOQ lines before sending for approval.');
        }
        $req = $this->approvals->submit('estimate', $v->fresh('estimate'));

        return redirect()->route('admin.estimates.show', $estimate)->with('success', $req
            ? 'V' . $v->version_no . ' sent for approval - waiting for ' . ($req->currentStep()['label'] ?? 'the approver') . '. It is frozen until decided.'
            : 'V' . $v->version_no . ' approved (no approval rule applies). You can now make a quotation.');
    }

    public function compare(Request $request, Estimate $estimate)
    {
        $versions = $estimate->versions;
        abort_if($versions->count() < 2, 404);
        $b = $versions->firstWhere('version_no', (int) $request->b) ?? $versions->last();
        $a = $versions->firstWhere('version_no', (int) $request->a) ?? $versions->where('version_no', '<', $b->version_no)->last() ?? $versions->first();

        return view('admin.estimates.compare', ['estimate' => $estimate, 'a' => $a, 'b' => $b, 'versions' => $versions] + $this->calc->compare($a, $b));
    }

    public function destroy(Estimate $estimate)
    {
        if ($estimate->quotations()->whereIn('status', ['sent', 'accepted'])->exists()) {
            return back()->with('error', 'This estimate has quotations sent to the client - it cannot be deleted.');
        }
        $estimate->delete();

        return redirect()->route('admin.estimates.index')->with('success', $estimate->estimate_no . ' moved to trash.');
    }

    /** WBS lines the BOQ can be grouped by: the linked project's WBS, else the default template. */
    private function wbsOptions(Estimate $estimate): array
    {
        if ($estimate->project_id && ($lines = $estimate->project?->wbs) && $lines->isNotEmpty()) {
            return $lines->map(fn ($w) => ['code' => $w->code, 'name' => $w->name, 'cost_code_id' => $w->cost_code_id])->all();
        }
        $tpl = WbsTemplate::with('items')->where('is_default', true)->first() ?? WbsTemplate::with('items')->first();

        return $tpl ? $tpl->items->map(fn ($w) => ['code' => $w->code, 'name' => $w->name, 'cost_code_id' => $w->cost_code_id])->all() : [];
    }
}
