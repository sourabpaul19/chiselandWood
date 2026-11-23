<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\InventoryVendor;
use App\Models\InventoryItem;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    /* ===============================
       LIST
    =============================== */
    public function index()
    {
        $orders = PurchaseOrder::with('vendor', 'project:id,name')->latest()->get();
        $requests = \App\Models\ApprovalRequest::where('document_type', 'purchase_order')->latest('id')->get()->keyBy('document_id');
        return view('admin.purchase-orders.index', compact('orders', 'requests'));
    }

    /* ===============================
       CREATE PAGE
    =============================== */
    public function create()
    {
        $vendors = InventoryVendor::all();
        $projects = \App\Models\Project::orderBy('name')->get(['id', 'name', 'project_id']);
        $costCodes = \App\Models\CostCode::options();
        return view('admin.purchase-orders.create', compact('vendors', 'projects', 'costCodes'));
    }

    /* ===============================
       VENDOR WISE ITEMS (AJAX)
    =============================== */
    public function getVendorItems($vendorId)
    {
        $items = InventoryItem::where('vendor_id', $vendorId)->get();
        return response()->json($items);
    }

    /* ===============================
       STORE (GST INCLUDED RATE)
    =============================== */
    public function store(Request $request)
    {
        //dd($request->all());
        $request->validate([
            'vendor_id' => 'required|exists:inventory_vendors,id',
            'project_id' => 'nullable|exists:projects,id',
            'wbs_id' => ['nullable', \Illuminate\Validation\Rule::exists('project_wbs', 'id')->where('project_id', $request->project_id)],
            'cost_code_id' => 'nullable|exists:cost_codes,id',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|exists:inventory_items,id',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($request) {

            $vendor = InventoryVendor::findOrFail($request->vendor_id);

            $gstType = gst_type_for($vendor->inventory_vendor_state);

            $po = PurchaseOrder::create([
                'po_number' => 'PO-' . now()->format('YmdHis'),
                'vendor_id' => $vendor->id,
                'project_id' => $request->project_id ?: null,
                'wbs_id' => $request->project_id ? ($request->wbs_id ?: null) : null,
                'cost_code_id' => $request->cost_code_id ?: ($request->wbs_id ? \App\Models\ProjectWbs::find($request->wbs_id)?->cost_code_id : null),
                'order_date'    => now(),
                'status' => 'draft',
                'gst_type' => $gstType,
                'subtotal' => 0,
                'taxable_amount' => 0,
                'cgst' => 0,
                'sgst' => 0,
                'igst' => 0,
                'tax_amount' => 0,
                'total_amount' => 0,
                'created_by' => auth()->id()
            ]);

            $subtotal = 0;
            $taxableTotal = 0;
            $cgstTotal = 0;
            $sgstTotal = 0;
            $igstTotal = 0;

            foreach ($request->items as $line) {

                $item = InventoryItem::findOrFail($line['item_id']);

                $qty = $line['quantity'];
                $rate = $line['unit_price']; // GST INCLUDED
                $gstRate = $item->gst_rate ?? 0;

                $lineTotal = $qty * $rate; // Final amount (GST included)

                // Extract GST from inclusive rate
                if ($gstRate > 0) {
                    $taxableAmount = $lineTotal / (1 + ($gstRate / 100));
                    $gstAmount = $lineTotal - $taxableAmount;
                } else {
                    $taxableAmount = $lineTotal;
                    $gstAmount = 0;
                }

                // Split tax
                if ($gstType === 'cgst_sgst') {
                    $cgst = $gstAmount / 2;
                    $sgst = $gstAmount / 2;
                    $igst = 0;
                } else {
                    $cgst = 0;
                    $sgst = 0;
                    $igst = $gstAmount;
                }

                $subtotal += $lineTotal;
                $taxableTotal += $taxableAmount;
                $cgstTotal += $cgst;
                $sgstTotal += $sgst;
                $igstTotal += $igst;

                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'inventory_item_id' => $item->id,
                    'hsn' => $item->hsn,
                    'quantity' => $qty,
                    'unit_price' => $rate,
                    'gst_rate' => $gstRate,
                    'item_subtotal' => $lineTotal,
                    'taxable_amount' => $taxableAmount,
                    'gst_type' => $gstType,
                    'cgst' => $cgst,
                    'sgst' => $sgst,
                    'igst' => $igst,
                    'total' => $lineTotal,
                ]);
            }

            $taxAmount = $cgstTotal + $sgstTotal + $igstTotal;

            $po->update([
                'subtotal' => $subtotal,
                'taxable_amount' => $taxableTotal,
                'cgst' => $cgstTotal,
                'sgst' => $sgstTotal,
                'igst' => $igstTotal,
                'tax_amount' => $taxAmount,
                'total_amount' => $subtotal, // GST already included
            ]);
        });

        return redirect()
            ->route('admin.purchase-orders.index')
            ->with('success', 'Purchase Order Created Successfully');
    }

    /* ===============================
       SHOW
    =============================== */
    public function show($id)
    {
        $po = PurchaseOrder::with('items.item', 'vendor', 'project', 'wbs', 'costCode', 'warehouse', 'indent', 'rfq')->findOrFail($id);
        $svc = app(\App\Services\ApprovalService::class);
        $approval = $svc->latestFor('purchase_order', $po->id);
        $canDecide = $approval && ($svc->canAct($approval, auth()->user()) || auth()->user()->isSuperAdmin());
        return view('admin.purchase-orders.show', compact('po', 'approval', 'canDecide'));
    }

    /* ===============================
       APPROVE
    =============================== */
    /**
     * Send a draft PO through the approval rules (Purchase review, Director above ₹1 lakh).
     * The PO becomes "approved" only when the last step signs off - see App\Services\ApprovalService.
     */
    public function submitForApproval($id)
    {
        $po = PurchaseOrder::with('vendor')->findOrFail($id);

        if ($po->status !== 'draft') {
            return back()->with('error', 'Only draft orders can be sent for approval.');
        }

        $req = app(\App\Services\ApprovalService::class)->submit('purchase_order', $po);

        return back()->with('success', $req
            ? $po->po_number . ' sent for approval - waiting for ' . ($req->currentStep()['label'] ?? 'the approver') . '.'
            : $po->po_number . ' approved (no approval rule applies).');
    }

    /* ===============================
       DESTROY
    =============================== */
    public function destroy($id)
    {
        $po = PurchaseOrder::findOrFail($id);

        if ($po->status !== 'draft') {
            return back()->with('error', 'Only draft orders can be deleted');
        }

        $po->items()->delete();
        $po->delete();

        return back()->with('success', 'Purchase Order Deleted');
    }
}
