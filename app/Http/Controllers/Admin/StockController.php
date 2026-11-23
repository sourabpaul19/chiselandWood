<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\MaterialIndent;
use App\Models\MaterialMovement;
use App\Models\Project;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Stock by location, stock ledger, site issue / return / transfer / wastage / adjustment, project consumption. */
class StockController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request)
    {
        $warehouses = Warehouse::where('status', 'active')->orderByDesc('is_default')->orderBy('type')->orderBy('name')->get();
        $items = InventoryItem::with('unit:id,short_name')->where('status', 'active')
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%' . $request->q . '%')->orWhere('sku', 'like', '%' . $request->q . '%')))
            ->orderBy('name')->get();
        $qty = WarehouseStock::whereIn('inventory_item_id', $items->pluck('id'))->get()->groupBy('inventory_item_id')
            ->map(fn ($g) => $g->pluck('quantity', 'warehouse_id'));

        if ($request->filter === 'low') {
            $items = $items->filter(fn ($i) => (float) $i->stocks <= (float) ($i->reorder_point ?? $i->minimum_stock ?? 0));
        }
        $value = $items->sum(fn ($i) => (float) $i->stocks * (float) $i->purchase_price);

        return view('admin.stock.index', [
            'warehouses' => $warehouses, 'items' => $items, 'qty' => $qty,
            'stats' => [
                'value' => $value,
                'low' => InventoryItem::where('status', 'active')->whereRaw('stocks <= COALESCE(reorder_point, minimum_stock, 0)')->count(),
                'at_sites' => (float) DB::table('warehouse_stock as s')->join('warehouses as w', 'w.id', '=', 's.warehouse_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
                    ->where('w.type', 'site')->selectRaw('COALESCE(SUM(s.quantity * i.purchase_price), 0) v')->value('v'),
                'moves_30' => StockLedger::where('posted_at', '>=', now()->subDays(30))->count(),
            ],
        ]);
    }

    public function ledger(Request $request, InventoryItem $item)
    {
        $q = StockLedger::with(['warehouse', 'project', 'user'])->where('inventory_item_id', $item->id)
            ->when($request->filled('warehouse'), fn ($w) => $w->where('warehouse_id', $request->warehouse))
            ->latest('posted_at')->latest('id');

        return view('admin.stock.ledger', [
            'item' => $item->load('unit', 'categories'),
            'rows' => $q->paginate(40)->withQueryString(),
            'byWarehouse' => WarehouseStock::with('warehouse')->where('inventory_item_id', $item->id)->where('quantity', '!=', 0)->get(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'totals' => StockLedger::where('inventory_item_id', $item->id)->selectRaw('type, SUM(qty_in) i, SUM(qty_out) o')->groupBy('type')->get()->keyBy('type'),
        ]);
    }

    public function movements(Request $request)
    {
        $q = MaterialMovement::with(['fromWarehouse', 'toWarehouse', 'project', 'items', 'creator'])
            ->when($request->filled('type'), fn ($w) => $w->where('type', $request->type))
            ->when($request->filled('project'), fn ($w) => $w->where('project_id', $request->project))
            ->latest('movement_date')->latest('id');

        return view('admin.stock.movements', [
            'movements' => $q->paginate(25)->withQueryString(),
            'counts' => MaterialMovement::selectRaw('type, COUNT(*) n')->groupBy('type')->pluck('n', 'type'),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request)
    {
        $type = array_key_exists((string) $request->type, MaterialMovement::TYPES) ? $request->type : 'issue';
        $m = new MaterialMovement(['type' => $type, 'movement_date' => today(), 'project_id' => $request->project, 'indent_id' => $request->indent]);
        $prefill = [];
        if ($indent = MaterialIndent::with('items.item')->find($request->indent)) {
            $m->project_id = $indent->project_id;
            $m->wbs_id = $indent->wbs_id;
            $m->to_warehouse_id = $indent->warehouse_id;
            $prefill = $indent->items->where('inventory_item_id', '!=', null)->map(fn ($i) => ['inventory_item_id' => $i->inventory_item_id, 'quantity' => (float) $i->quantity])->values()->all();
        }
        $m->from_warehouse_id = $m->from_warehouse_id ?? ($type === 'return' ? null : StockService::defaultWarehouseId());
        if ($type === 'return') {
            $m->to_warehouse_id = StockService::defaultWarehouseId();
            $m->from_warehouse_id = $m->project_id ? Warehouse::where('project_id', $m->project_id)->value('id') : null;
        }

        return view('admin.stock.movement-form', [
            'm' => $m, 'prefill' => $prefill,
            'warehouses' => Warehouse::where('status', 'active')->orderByDesc('is_default')->orderBy('name')->get(),
            'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name', 'project_id']),
            'items' => InventoryItem::with('unit:id,short_name')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'sku', 'unit_id', 'stocks']),
            'stockMap' => WarehouseStock::where('quantity', '>', 0)->get()->groupBy('warehouse_id')->map(fn ($g) => $g->pluck('quantity', 'inventory_item_id')),
        ]);
    }

    public function store(Request $request)
    {
        $type = $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(MaterialMovement::TYPES))],
            'movement_date' => 'required|date|before_or_equal:today',
            'from_warehouse_id' => ['nullable', Rule::requiredIf(in_array($type, ['issue', 'transfer', 'wastage'], true)), 'exists:warehouses,id'],
            'to_warehouse_id' => ['nullable', Rule::requiredIf(in_array($type, ['return', 'transfer', 'adjustment'], true)), 'exists:warehouses,id', 'different:from_warehouse_id'],
            'project_id' => ['nullable', Rule::requiredIf(in_array($type, ['issue', 'return'], true)), 'exists:projects,id'],
            'wbs_id' => ['nullable', Rule::exists('project_wbs', 'id')->where('project_id', $request->project_id)],
            'cost_code_id' => 'nullable|exists:cost_codes,id',
            'indent_id' => 'nullable|exists:material_indents,id',
            'received_by' => ['nullable', Rule::requiredIf($type === 'issue'), 'string', 'max:120'],
            'purpose' => ['nullable', Rule::requiredIf(in_array($type, ['wastage', 'adjustment'], true)), 'string', 'max:255'],
            'items' => 'required|array|min:1',
            'items.*.inventory_item_id' => 'required|exists:inventory_items,id',
            'items.*.quantity' => ['required', 'numeric', $type === 'adjustment' ? 'not_in:0' : 'min:0.001'],
            'items.*.note' => 'nullable|string|max:255',
        ], [
            'received_by.required' => 'Who at site received the material?',
            'purpose.required' => 'Give the reason (damage, theft, stock-count difference…).',
            'project_id.required' => 'Pick the project the material is for.',
            'to_warehouse_id.different' => 'Pick two different locations.',
        ]);
        if ($type === 'adjustment') {
            $data['from_warehouse_id'] = null;
        }
        if ($data['wbs_id'] ?? null) {
            $data['cost_code_id'] = $data['cost_code_id'] ?? \App\Models\ProjectWbs::find($data['wbs_id'])?->cost_code_id;
        }

        $m = DB::transaction(function () use ($data) {
            $m = MaterialMovement::create(collect($data)->except('items')->all());

            return $this->stock->postMovement($m, $data['items']);
        });

        return redirect()->route('admin.stock.movement', $m)->with('success', $m->movement_no . ' posted - ' . count($data['items']) . ' line(s), ' . inr($m->total_value) . '.');
    }

    public function movement(MaterialMovement $movement)
    {
        return view('admin.stock.movement', ['m' => $movement->load(['items.item.unit', 'fromWarehouse', 'toWarehouse', 'project', 'wbs', 'costCode', 'indent', 'creator'])]);
    }

    /** Project material consumption with wastage check (blueprint §33-35). */
    public function project(Project $project)
    {
        $rows = $this->stock->projectConsumption($project->id);

        return view('admin.stock.project', [
            'project' => $project,
            'rows' => $rows,
            'moves' => MaterialMovement::with('items.item')->where('project_id', $project->id)->latest('movement_date')->limit(30)->get(),
            'siteStock' => WarehouseStock::with('item.unit', 'warehouse')->whereHas('warehouse', fn ($w) => $w->where('project_id', $project->id))->where('quantity', '>', 0)->get(),
        ]);
    }
}
