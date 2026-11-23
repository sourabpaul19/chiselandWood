<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bom;
use App\Models\InventoryItem;
use App\Models\JobCard;
use App\Models\ProductionOrder;
use App\Models\Project;
use App\Models\Staff;
use App\Models\Warehouse;
use App\Services\ManufacturingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Manufacturing (blueprint §64-65): BOMs with costing, production plan & material requirement, work orders, job cards, QC, finished goods, dispatch. */
class ManufacturingController extends Controller
{
    public function __construct(private ManufacturingService $mfg) {}

    /* ---------------- BOM ---------------- */

    public function boms()
    {
        $boms = Bom::with(['product', 'items.item', 'operations'])->orderBy('bom_no')->get();

        return view('admin.manufacturing.boms', ['boms' => $boms, 'costing' => $boms->mapWithKeys(fn ($b) => [$b->id => $b->costing()])]);
    }

    public function bomForm(?Bom $bom = null)
    {
        return view('admin.manufacturing.bom-form', ['bom' => $bom?->load(['items', 'operations']) ?? new Bom(['overhead_pct' => 10, 'target_margin_pct' => 30]),
            'items' => InventoryItem::where('status', 'active')->orderBy('name')->get(['id', 'name', 'purchase_price', 'selling_price'])]);
    }

    public function saveBom(Request $r, ?Bom $bom = null)
    {
        $d = $r->validate(['product_item_id' => 'required|exists:inventory_items,id', 'name' => 'required|string|max:255', 'overhead_pct' => 'required|numeric|min:0|max:100',
            'target_margin_pct' => 'required|numeric|min:0|max:90', 'selling_price' => 'nullable|numeric|min:0', 'notes' => 'nullable|string|max:1000',
            'items' => 'required|array', 'items.*.inventory_item_id' => 'nullable|exists:inventory_items,id', 'items.*.quantity' => 'nullable|numeric|min:0', 'items.*.scrap_pct' => 'nullable|numeric|min:0|max:50',
            'ops' => 'nullable|array', 'ops.*.name' => 'nullable|string|max:80', 'ops.*.workstation' => 'nullable|string|max:60', 'ops.*.hours' => 'nullable|numeric|min:0', 'ops.*.rate_per_hour' => 'nullable|numeric|min:0']);
        $items = collect($d['items'])->filter(fn ($i) => !empty($i['inventory_item_id']) && (float) ($i['quantity'] ?? 0) > 0)->values();
        abort_if($items->isEmpty(), 422, 'Add at least one material.');
        abort_if($items->contains(fn ($i) => (int) $i['inventory_item_id'] === (int) $d['product_item_id']), 422, 'A product cannot be its own material.');
        $bom = DB::transaction(function () use ($d, $items, $bom) {
            $head = collect($d)->only(['product_item_id', 'name', 'overhead_pct', 'target_margin_pct', 'selling_price', 'notes'])->all();
            if ($bom?->exists) {
                abort_if($bom->orders()->whereIn('status', ['in_progress', 'qc'])->exists(), 422, 'Orders are in production on this BOM - make a new version instead.');
                $bom->update($head + ['version' => $bom->version + 1]);
                $bom->items()->delete();
                $bom->operations()->delete();
            } else {
                $bom = Bom::create($head);
            }
            foreach ($items as $k => $i) {
                $bom->items()->create(['inventory_item_id' => $i['inventory_item_id'], 'quantity' => $i['quantity'], 'scrap_pct' => $i['scrap_pct'] ?? 0, 'sort' => $k]);
            }
            foreach (collect($d['ops'] ?? [])->filter(fn ($o) => !empty($o['name']) && (float) ($o['hours'] ?? 0) > 0)->values() as $k => $o) {
                $bom->operations()->create(['sequence' => $k + 1, 'name' => $o['name'], 'workstation' => $o['workstation'] ?? null, 'hours' => $o['hours'], 'rate_per_hour' => $o['rate_per_hour'] ?? 0]);
            }

            return $bom;
        });
        $c = $bom->fresh()->costing();
        InventoryItem::whereKey($bom->product_item_id)->update(['purchase_price' => $c['cost'], 'standard_rate' => $c['cost']]);   // finished goods valued at manufacturing cost

        return redirect()->route('admin.boms.index')->with('success', $bom->bom_no . ' saved: cost ' . inr($c['cost']) . ', price ' . inr($c['price']) . ', margin ' . $c['margin_pct'] . '%.');
    }

    /* ---------------- Production ---------------- */

    public function production(Request $r)
    {
        $orders = ProductionOrder::with(['product', 'project', 'bom'])->when($r->input('status', 'live') === 'live', fn ($q) => $q->whereNotIn('status', ['dispatched', 'cancelled']))->latest('id')->get();

        return view('admin.manufacturing.production', ['orders' => $orders, 'req' => $this->mfg->requirement(),
            'boms' => Bom::with('product')->where('is_active', true)->get(), 'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'done' => ProductionOrder::with('product')->whereIn('status', ['completed', 'dispatched'])->latest('completed_at')->limit(10)->get()]);
    }

    public function storeOrder(Request $r)
    {
        $d = $r->validate(['bom_id' => 'required|exists:boms,id', 'quantity' => 'required|numeric|min:1|max:500', 'project_id' => 'nullable|exists:projects,id',
            'planned_start' => 'required|date', 'planned_end' => 'required|date|after_or_equal:planned_start', 'notes' => 'nullable|string|max:1000']);
        $o = $this->mfg->create($d);

        return redirect()->route('admin.production.show', $o)->with('success', $o->order_no . ' planned with ' . $o->jobCards()->count() . ' job cards.');
    }

    public function indent()
    {
        $ind = $this->mfg->raiseIndent($this->mfg->requirement());

        return redirect()->route('admin.indents.show', $ind)->with('success', $ind->indent_no . ' raised for the factory shortfall - send it for approval.');
    }

    public function show(ProductionOrder $production)
    {
        return view('admin.manufacturing.order', ['o' => $production->load(['bom.items.item', 'product', 'project', 'jobCards.staff.user', 'warehouse', 'dispatchWarehouse', 'qcUser']),
            'req' => $this->mfg->requirement(collect([$production->load('bom.items.item')])), 'staff' => Staff::with('user')->where('status', 'active')->get()->sortBy(fn ($s) => $s->name()),
            'ledger' => \App\Models\StockLedger::with('item')->where('reference_type', 'production_order')->where('reference_id', $production->id)->orderBy('id')->get(),
            'destinations' => Warehouse::where('status', 'active')->where('type', '!=', 'factory')->orderBy('name')->get()]);
    }

    public function issue(ProductionOrder $production)
    {
        $this->mfg->issue($production->load('bom.items'));

        return back()->with('success', 'Materials issued from the factory store (' . inr($production->fresh()->material_cost) . ') - production started.');
    }

    public function job(Request $r, JobCard $card)
    {
        $d = $r->validate(['status' => 'required|in:pending,in_progress,done', 'staff_id' => 'nullable|exists:staff,id', 'worker_name' => 'nullable|string|max:80',
            'actual_hours' => 'nullable|required_if:status,done|numeric|min:0.1|max:999', 'notes' => 'nullable|string|max:500'], ['actual_hours.required_if' => 'Enter the hours taken.']);
        $this->mfg->updateJob($card->load('order'), $d);

        return back()->with('success', $card->operation . ' updated.');
    }

    public function qc(Request $r, ProductionOrder $production)
    {
        $d = $r->validate(['qc_passed' => 'required|numeric|min:0', 'qc_rejected' => 'required|numeric|min:0', 'qc_notes' => 'nullable|string|max:1000']);
        $this->mfg->qc($production->load('bom'), (float) $d['qc_passed'], (float) $d['qc_rejected'], $d['qc_notes'] ?? null, $r->user());

        return back()->with('success', (float) $d['qc_passed'] . ' good units received into the factory store at ' . inr($production->fresh()->unit_cost) . ' each.');
    }

    public function dispatch(Request $r, ProductionOrder $production)
    {
        $d = $r->validate(['dispatch_warehouse_id' => 'required|exists:warehouses,id', 'dispatched_on' => 'required|date|before_or_equal:today']);
        $this->mfg->dispatch($production, (int) $d['dispatch_warehouse_id'], Carbon::parse($d['dispatched_on']));

        return back()->with('success', 'Dispatched to ' . Warehouse::find($d['dispatch_warehouse_id'])->name . '.');
    }

    public function cancel(ProductionOrder $production)
    {
        abort_unless($production->status === 'planned', 422, 'Only an order that has not started can be cancelled.');
        $production->update(['status' => 'cancelled']);

        return back()->with('success', $production->order_no . ' cancelled.');
    }
}
