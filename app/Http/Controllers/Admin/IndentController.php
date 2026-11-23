<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\InventoryItem;
use App\Models\MaterialIndent;
use App\Models\ProcurementPlanItem;
use App\Models\Project;
use App\Models\Warehouse;
use App\Services\ApprovalService;
use App\Services\ProcurementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Material indent / purchase requisition (blueprint §27-28) with budget checks and approval. */
class IndentController extends Controller
{
    public function __construct(private ProcurementService $procurement, private ApprovalService $approvals) {}

    public function index(Request $request)
    {
        $q = MaterialIndent::with(['project', 'requester', 'items'])
            ->when($request->filled('status'), fn ($w) => $request->status === 'open'
                ? $w->whereIn('status', ['approved', 'partially_ordered']) : $w->where('status', $request->status))
            ->when($request->filled('project'), fn ($w) => $w->where('project_id', $request->project))
            ->when($request->filled('q'), fn ($w) => $w->where('indent_no', 'like', '%' . $request->q . '%'))
            ->orderByRaw("FIELD(status, 'pending', 'approved', 'partially_ordered', 'draft', 'rejected', 'ordered', 'closed', 'cancelled')")->latest('id');

        return view('admin.indents.index', [
            'indents' => $q->paginate(20)->withQueryString(),
            'counts' => MaterialIndent::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'projects' => Project::orderBy('name')->get(['id', 'name', 'project_id']),
            'stats' => [
                'pending' => MaterialIndent::where('status', 'pending')->count(),
                'to_order' => MaterialIndent::whereIn('status', ['approved', 'partially_ordered'])->count(),
                'over' => MaterialIndent::where('has_over_budget', true)->whereNotIn('status', ['draft', 'cancelled', 'closed'])->count(),
                'urgent' => MaterialIndent::where('priority', 'urgent')->whereIn('status', ['pending', 'approved', 'partially_ordered'])->count(),
                'late' => MaterialIndent::whereIn('status', ['approved', 'partially_ordered'])->where('required_by', '<', today())->count(),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $indent = new MaterialIndent(['project_id' => $request->project, 'required_by' => today()->addDays(7), 'priority' => 'normal']);
        if ($indent->project_id) {
            $indent->warehouse_id = Warehouse::where('project_id', $indent->project_id)->where('type', 'site')->value('id');
        }

        return view('admin.indents.form', $this->formData($indent));
    }

    public function store(Request $request)
    {
        $indent = DB::transaction(function () use ($request) {
            $indent = MaterialIndent::create($this->header($request) + ['status' => 'draft']);
            $this->saveLines($indent, $request);

            return $this->procurement->evaluate($indent);
        });

        return $this->afterSave($request, $indent);
    }

    public function show(MaterialIndent $indent)
    {
        $indent->load(['items.item.unit', 'items.planItem', 'items.costCode', 'project', 'wbs', 'warehouse', 'requester', 'rfqs.vendors', 'purchaseOrders.vendor.user']);
        $approval = $this->approvals->latestFor('indent', $indent->id);

        return view('admin.indents.show', [
            'indent' => $indent,
            'approval' => $approval,
            'canDecide' => $approval && ($this->approvals->canAct($approval, auth()->user()) || auth()->user()->isSuperAdmin()),
        ]);
    }

    public function edit(MaterialIndent $indent)
    {
        abort_unless($indent->isEditable(), 422, 'Only draft or rejected indents can be changed.');

        return view('admin.indents.form', $this->formData($indent->load('items')));
    }

    public function update(Request $request, MaterialIndent $indent)
    {
        abort_unless($indent->isEditable(), 422, 'Only draft or rejected indents can be changed.');
        DB::transaction(function () use ($request, $indent) {
            $indent->update($this->header($request) + ['status' => 'draft']);
            $indent->items()->delete();
            $this->saveLines($indent, $request);
            $this->procurement->evaluate($indent);
        });

        return $this->afterSave($request, $indent->fresh());
    }

    public function submit(Request $request, MaterialIndent $indent)
    {
        if (!$indent->isEditable()) {
            return back()->with('error', 'This indent is already ' . $indent->status . '.');
        }
        $indent = $this->procurement->evaluate($indent);
        if ($indent->has_over_budget && trim((string) $indent->over_budget_reason) === '') {
            return redirect()->route('admin.indents.edit', $indent)->with('error', 'Some lines are over the project budget or not in the plan. Give a reason before sending it for approval.');
        }
        $req = $this->approvals->submit('indent', $indent->fresh('project'));

        return redirect()->route('admin.indents.show', $indent)->with('success', $req
            ? $indent->indent_no . ' sent for approval - waiting for ' . ($req->currentStep()['label'] ?? 'the approver') . '.'
            : $indent->indent_no . ' approved.');
    }

    public function status(Request $request, MaterialIndent $indent)
    {
        $data = $request->validate(['status' => 'required|in:cancelled,closed']);
        $open = ApprovalRequest::where('document_type', 'indent')->where('document_id', $indent->id)->where('status', 'pending')->first();
        if ($open) {
            $this->approvals->cancel($open, $request->user());
        }
        $indent->update(['status' => $data['status']]);

        return back()->with('success', $indent->indent_no . ' ' . $data['status'] . '.');
    }

    public function destroy(MaterialIndent $indent)
    {
        abort_unless($indent->status === 'draft', 422, 'Only drafts can be deleted.');
        $indent->delete();

        return redirect()->route('admin.indents.index')->with('success', 'Draft indent deleted.');
    }

    /** JSON: the project's procurement plan lines (for picking budgeted items). */
    public function plan(Project $project)
    {
        return response()->json(ProcurementPlanItem::with(['rateItem:id,inventory_item_id', 'wbs:id,code'])->where('project_id', $project->id)
            ->where('status', '!=', 'cancelled')->get()->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'type' => $p->type, 'qty' => (float) $p->quantity, 'uom' => $p->uom, 'rate' => (float) $p->budget_rate,
                'item_id' => $p->rateItem?->inventory_item_id, 'wbs' => $p->wbs?->code, 'cost_code_id' => $p->cost_code_id,
            ]));
    }

    private function afterSave(Request $request, MaterialIndent $indent)
    {
        if ($request->boolean('submit')) {
            return $this->submit($request, $indent);
        }

        return redirect()->route('admin.indents.show', $indent)->with('success', $indent->indent_no . ' saved as draft.'
            . ($indent->has_over_budget ? ' Some lines are over budget - check before sending.' : ''));
    }

    private function header(Request $request): array
    {
        return $request->validate([
            'project_id' => 'nullable|exists:projects,id',
            'wbs_id' => ['nullable', Rule::exists('project_wbs', 'id')->where('project_id', $request->project_id)],
            'warehouse_id' => 'required|exists:warehouses,id',
            'required_by' => 'required|date|after_or_equal:today',
            'priority' => 'required|in:normal,urgent',
            'notes' => 'nullable|string|max:2000',
            'over_budget_reason' => 'nullable|string|max:2000',
        ], ['required_by.after_or_equal' => 'The required date cannot be in the past.']);
    }

    private function saveLines(MaterialIndent $indent, Request $request): void
    {
        $rows = collect($request->input('items', []))->filter(fn ($r) => !empty($r['inventory_item_id']) || trim((string) ($r['description'] ?? '')) !== '')->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Add at least one item.']);
        }
        $request->merge(['items' => $rows->all()]);
        $request->validate([
            'items.*.inventory_item_id' => 'nullable|exists:inventory_items,id',
            'items.*.procurement_plan_item_id' => 'nullable|exists:procurement_plan_items,id',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.001|max:9999999',
            'items.*.uom' => 'nullable|string|max:20',
            'items.*.estimated_rate' => 'nullable|numeric|min:0',
        ], ['items.*.quantity.required' => 'Every line needs a quantity.']);
        foreach ($rows as $r) {
            $item = !empty($r['inventory_item_id']) ? InventoryItem::with('unit')->find($r['inventory_item_id']) : null;
            $indent->items()->create([
                'inventory_item_id' => $item?->id, 'procurement_plan_item_id' => $r['procurement_plan_item_id'] ?? null,
                'description' => trim((string) ($r['description'] ?? '')) ?: ($item?->name ?? 'Item'),
                'quantity' => $r['quantity'], 'uom' => $r['uom'] ?? $item?->unit?->short_name, 'estimated_rate' => (float) ($r['estimated_rate'] ?? 0),
            ]);
        }
    }

    private function formData(MaterialIndent $indent): array
    {
        return [
            'indent' => $indent,
            'projects' => Project::whereIn('status', ['active'])->orderBy('name')->get(['id', 'name', 'project_id']),
            'warehouses' => Warehouse::where('status', 'active')->orderByRaw("type = 'site' DESC")->orderBy('name')->get(['id', 'code', 'name', 'type', 'project_id']),
            'items' => InventoryItem::with('unit:id,short_name')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'sku', 'unit_id', 'purchase_price']),
            'wbs' => $indent->project_id ? \App\Models\ProjectWbs::where('project_id', $indent->project_id)->orderBy('sort')->get(['id', 'code', 'name']) : collect(),
        ];
    }
}
