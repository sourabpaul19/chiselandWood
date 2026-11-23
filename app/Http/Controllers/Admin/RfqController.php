<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\InventoryVendor;
use App\Models\MaterialIndent;
use App\Models\Project;
use App\Models\Rfq;
use App\Models\RfqVendor;
use App\Models\Warehouse;
use App\Services\ProcurementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RFQ to several suppliers -> quotes -> comparison -> award -> PO (blueprint §29). */
class RfqController extends Controller
{
    public function __construct(private ProcurementService $procurement) {}

    public function index(Request $request)
    {
        $q = Rfq::with(['project', 'indent', 'vendors', 'awardedVendor.user'])
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->latest('id');

        return view('admin.rfqs.index', [
            'rfqs' => $q->paginate(20)->withQueryString(),
            'counts' => Rfq::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'toQuote' => MaterialIndent::with('project')->whereIn('status', ['approved', 'partially_ordered'])->whereDoesntHave('rfqs', fn ($r) => $r->where('status', '!=', 'cancelled'))->get(),
        ]);
    }

    public function create(Request $request)
    {
        $indent = MaterialIndent::with(['items.item', 'project'])->find($request->indent);
        if ($indent && !in_array($indent->status, ['approved', 'partially_ordered'], true)) {
            return redirect()->route('admin.indents.show', $indent)->with('error', 'Only approved indents can go out for quotation.');
        }

        return view('admin.rfqs.create', [
            'indent' => $indent,
            'rfq' => new Rfq(['title' => $indent ? 'Materials for ' . ($indent->project?->name ?? $indent->indent_no) : '', 'project_id' => $indent?->project_id,
                'warehouse_id' => $indent?->warehouse_id, 'required_by' => $indent?->required_by, 'quote_due_date' => today()->addDays(3),
                'terms' => "Rates exclusive of GST.\nDelivery to the location shown, unloading included.\nQuote valid for 30 days."]),
            'vendors' => InventoryVendor::with('user:id,name')->where('status', 'active')->where('approval_status', '!=', 'blacklisted')->orderBy('grade')->get(),
            'items' => InventoryItem::with('unit:id,short_name')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'unit_id', 'vendor_id']),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::where('status', 'active')->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'indent_id' => 'nullable|exists:material_indents,id',
            'project_id' => 'nullable|exists:projects,id',
            'warehouse_id' => 'required|exists:warehouses,id',
            'quote_due_date' => 'required|date',
            'required_by' => 'nullable|date',
            'terms' => 'nullable|string|max:3000',
            'vendor_ids' => 'required|array|min:1',
            'vendor_ids.*' => 'exists:inventory_vendors,id',
            'items' => 'required|array|min:1',
            'items.*.inventory_item_id' => 'required|exists:inventory_items,id',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.indent_item_id' => 'nullable|exists:material_indent_items,id',
        ], ['vendor_ids.required' => 'Invite at least one supplier - ideally three.', 'items.required' => 'Add the items to quote for.']);

        $rfq = DB::transaction(function () use ($data) {
            $rfq = Rfq::create(collect($data)->except(['vendor_ids', 'items'])->all() + ['status' => 'draft']);
            foreach ($data['items'] as $it) {
                $item = InventoryItem::with('unit')->find($it['inventory_item_id']);
                $rfq->items()->create(['inventory_item_id' => $item->id, 'indent_item_id' => $it['indent_item_id'] ?? null, 'description' => $item->name,
                    'quantity' => $it['quantity'], 'uom' => $item->unit?->short_name]);
            }
            foreach (array_unique($data['vendor_ids']) as $vid) {
                $rfq->vendors()->create(['inventory_vendor_id' => $vid, 'status' => 'invited']);
            }

            return $rfq;
        });

        return redirect()->route('admin.rfqs.show', $rfq)->with('success', $rfq->rfq_no . ' created for ' . count(array_unique($data['vendor_ids'])) . ' suppliers. Print it or share it, then enter each vendor\'s quote below.');
    }

    public function show(Rfq $rfq)
    {
        $rfq->load(['items.item', 'vendors.vendor.user', 'vendors.quotes', 'indent', 'project', 'warehouse', 'awardedVendor.user', 'purchaseOrders']);
        $quoted = $rfq->vendors->where('status', 'quoted');
        // Per-item lowest rate
        $best = [];
        foreach ($rfq->items as $it) {
            $rates = $quoted->map(fn ($v) => optional($v->quotes->firstWhere('rfq_item_id', $it->id))->rate)->filter(fn ($r) => $r !== null && (float) $r > 0);
            $best[$it->id] = $rates->isEmpty() ? null : (float) $rates->min();
        }

        return view('admin.rfqs.show', ['rfq' => $rfq, 'best' => $best, 'l1' => $this->procurement->lowest($rfq)]);
    }

    /** Enter / update one vendor's quote. */
    public function quote(Request $request, RfqVendor $rfqVendor)
    {
        $rfq = $rfqVendor->rfq()->with('items')->first();
        abort_if(in_array($rfq->status, ['awarded', 'cancelled'], true), 422, 'This RFQ is closed.');
        $data = $request->validate([
            'status' => 'required|in:quoted,declined',
            'freight' => 'nullable|numeric|min:0',
            'delivery_days' => 'nullable|integer|min:0|max:365',
            'credit_days' => 'nullable|integer|min:0|max:365',
            'warranty' => 'nullable|string|max:120',
            'valid_until' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
            'rates' => 'array',
            'rates.*' => 'nullable|numeric|min:0',
            'gst' => 'array',
            'gst.*' => 'nullable|numeric|in:0,5,12,18,28',
        ]);
        DB::transaction(function () use ($rfqVendor, $rfq, $data) {
            $rfqVendor->update(collect($data)->except(['rates', 'gst'])->all() + ['freight' => (float) ($data['freight'] ?? 0)]);
            $rfqVendor->quotes()->delete();
            if ($data['status'] === 'quoted') {
                foreach ($rfq->items as $it) {
                    $rate = $data['rates'][$it->id] ?? null;
                    if ($rate !== null && $rate !== '') {
                        $rfqVendor->quotes()->create(['rfq_item_id' => $it->id, 'rate' => $rate, 'gst_rate' => $data['gst'][$it->id] ?? 18]);
                    }
                }
            }
            $rfqVendor->setRelation('rfq', $rfq);
            $rfqVendor->recalc();
            if ($rfq->status !== 'awarded' && $rfq->vendors()->where('status', 'quoted')->exists()) {
                $rfq->update(['status' => 'quotes_in']);
            }
        });

        return redirect(route('admin.rfqs.show', $rfq) . '#compare')->with('success', 'Quote from ' . $rfqVendor->vendor->displayName() . ' saved.');
    }

    public function addVendor(Request $request, Rfq $rfq)
    {
        $data = $request->validate(['inventory_vendor_id' => 'required|exists:inventory_vendors,id']);
        $rfq->vendors()->firstOrCreate(['inventory_vendor_id' => $data['inventory_vendor_id']], ['status' => 'invited']);

        return back()->with('success', 'Supplier added to the RFQ.');
    }

    public function markSent(Rfq $rfq)
    {
        if ($rfq->status === 'draft') {
            $rfq->update(['status' => 'sent']);
        }

        return back()->with('success', $rfq->rfq_no . ' marked as sent.');
    }

    /** Award to one supplier -> draft PO with the quoted rates. Not-lowest awards need a reason. */
    public function award(Request $request, Rfq $rfq)
    {
        $data = $request->validate(['rfq_vendor_id' => 'required|exists:rfq_vendors,id', 'award_reason' => 'nullable|string|max:1000']);
        abort_if(in_array($rfq->status, ['awarded', 'cancelled'], true), 422, 'Already ' . $rfq->status . '.');
        $rfq->load(['items.item', 'vendors', 'indent.items']);
        $winner = $rfq->vendors->firstWhere('id', (int) $data['rfq_vendor_id']);
        abort_unless($winner && $winner->status === 'quoted', 422, 'That supplier has not quoted.');
        $l1 = $this->procurement->lowest($rfq);
        if ($l1 && $l1->id !== $winner->id && trim((string) ($data['award_reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['award_reason' => 'This is not the lowest quote (L1 is ' . $l1->vendor->displayName() . ' at ' . inr($l1->landed_total) . '). Record why.']);
        }
        $po = $this->procurement->award($rfq, $winner, $data['award_reason'] ?? null);

        return redirect()->route('admin.purchase-orders.show', $po->id)->with('success', 'Awarded to ' . $winner->vendor->displayName() . '. Draft ' . $po->po_number
            . ' created for ' . inr($po->total_amount) . ' - send it for approval.');
    }

    public function cancel(Rfq $rfq)
    {
        abort_if($rfq->status === 'awarded', 422, 'An awarded RFQ cannot be cancelled.');
        $rfq->update(['status' => 'cancelled']);

        return back()->with('success', $rfq->rfq_no . ' cancelled.');
    }
}
