<?php

namespace App\Services;

use App\Models\InventoryVendor;
use App\Models\MaterialIndent;
use App\Models\MaterialIndentItem;
use App\Models\ProcurementPlanItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Rfq;
use App\Models\RfqVendor;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;

/**
 * Indent -> RFQ -> comparison -> award -> PO (blueprint §27-30).
 */
class ProcurementService
{
    /**
     * Fill budget qty, earlier requests, stock on hand and the over-budget flag for each line (blueprint §28).
     * Budget = procurement plan qty for the item on the project, plus the item's allowed wastage.
     */
    public function evaluate(MaterialIndent $indent): MaterialIndent
    {
        $total = 0;
        $over = false;
        foreach ($indent->items()->with('item.categories')->get() as $line) {
            $budget = null;
            $plan = $line->procurement_plan_item_id ? ProcurementPlanItem::with('rateItem')->find($line->procurement_plan_item_id) : null;
            if (!$plan && $indent->project_id && $line->inventory_item_id) {
                $plan = ProcurementPlanItem::with('rateItem')->where('project_id', $indent->project_id)
                    ->whereHas('rateItem', fn ($q) => $q->where('inventory_item_id', $line->inventory_item_id))->first();
            }
            if ($plan) {
                $sameItem = $plan->rateItem?->inventory_item_id
                    ? ProcurementPlanItem::where('project_id', $indent->project_id)->whereHas('rateItem', fn ($q) => $q->where('inventory_item_id', $plan->rateItem->inventory_item_id))
                    : ProcurementPlanItem::where('id', $plan->id);
                $planQty = (float) $sameItem->sum('quantity');
                $wastage = (float) ($plan->rateItem?->wastage_pct ?? $line->item?->allowedWastagePct() ?? 0);
                $budget = round($planQty * (1 + $wastage / 100), 3);
            }
            $earlier = $indent->project_id && $line->inventory_item_id
                ? (float) MaterialIndentItem::where('inventory_item_id', $line->inventory_item_id)->where('id', '!=', $line->id)
                    ->whereHas('indent', fn ($q) => $q->where('project_id', $indent->project_id)->whereNotIn('status', ['draft', 'rejected', 'cancelled']))
                    ->sum('quantity')
                : 0;
            $stock = $line->inventory_item_id
                ? (float) WarehouseStock::where('inventory_item_id', $line->inventory_item_id)
                    ->whereIn('warehouse_id', array_filter([$indent->warehouse_id, StockService::defaultWarehouseId()]))->sum('quantity')
                : 0;
            $isOver = $indent->project_id ? ($budget === null || $earlier + (float) $line->quantity > $budget + 0.0001) : false;
            $rate = (float) $line->estimated_rate ?: (float) ($line->item?->purchase_price ?? $plan?->budget_rate ?? 0);

            $line->update([
                'procurement_plan_item_id' => $plan?->id ?? $line->procurement_plan_item_id,
                'cost_code_id' => $line->cost_code_id ?? $plan?->cost_code_id,
                'budget_qty' => $budget, 'previously_requested' => $earlier, 'available_stock' => $stock,
                'estimated_rate' => $rate, 'over_budget' => $isOver,
            ]);
            $total += $rate * (float) $line->quantity;
            $over = $over || $isOver;
        }
        $indent->update(['estimated_value' => round($total, 2), 'has_over_budget' => $over]);

        return $indent->fresh('items');
    }

    /** L1 vendor per RFQ (lowest landed total among quoted vendors). */
    public function lowest(Rfq $rfq): ?RfqVendor
    {
        return $rfq->vendors->where('status', 'quoted')->where('landed_total', '>', 0)->sortBy('landed_total')->first();
    }

    /**
     * Award the RFQ to one vendor and raise a draft PO with its quoted rates.
     * The PO then goes through the normal purchase-order approval.
     */
    public function award(Rfq $rfq, RfqVendor $winner, ?string $reason): PurchaseOrder
    {
        return DB::transaction(function () use ($rfq, $winner, $reason) {
            $vendor = InventoryVendor::findOrFail($winner->inventory_vendor_id);
            $gstType = gst_type_for($vendor->inventory_vendor_state);
            $indent = $rfq->indent;
            $po = PurchaseOrder::create([
                'po_number' => 'PO-' . now()->format('YmdHis'),
                'vendor_id' => $vendor->id,
                'order_date' => now(),
                'expected_delivery_date' => $winner->delivery_days ? now()->addDays($winner->delivery_days) : $rfq->required_by,
                'status' => 'draft',
                'gst_type' => $gstType,
                'project_id' => $rfq->project_id,
                'wbs_id' => $indent?->wbs_id,
                'cost_code_id' => $indent?->items->first()?->cost_code_id,
                'warehouse_id' => $rfq->warehouse_id,
                'indent_id' => $rfq->indent_id,
                'rfq_id' => $rfq->id,
                'payment_terms' => $winner->credit_days ? $winner->credit_days . ' days credit' : null,
                'warranty' => $winner->warranty,
                'freight' => $winner->freight,
                'notes' => 'From ' . $rfq->rfq_no . ($reason ? ' - ' . $reason : ''),
                'created_by' => auth()->id(),
                'subtotal' => 0, 'taxable_amount' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'tax_amount' => 0, 'total_amount' => 0, 'discount_amount' => 0,
            ]);

            $taxable = $cg = $sg = $ig = 0;
            $quotes = $winner->quotes()->get()->keyBy('rfq_item_id');
            foreach ($rfq->items as $ri) {
                $q = $quotes[$ri->id] ?? null;
                if (!$q || !$ri->inventory_item_id) {
                    continue;
                }
                $qty = (float) $ri->quantity;
                $line = round($qty * (float) $q->rate, 2);
                $tax = round($line * (float) $q->gst_rate / 100, 2);
                [$c, $s, $i] = $gstType === 'cgst_sgst' ? [$tax / 2, $tax / 2, 0] : [0, 0, $tax];
                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id, 'inventory_item_id' => $ri->inventory_item_id, 'hsn' => $ri->item?->hsn_code,
                    'quantity' => $qty, 'unit_price' => $q->rate, 'gst_rate' => $q->gst_rate, 'item_subtotal' => $line, 'taxable_amount' => $line,
                    'gst_type' => $gstType, 'cgst' => $c, 'sgst' => $s, 'igst' => $i, 'total' => $line + $tax, 'indent_item_id' => $ri->indent_item_id,
                ]);
                if ($ri->indent_item_id) {
                    MaterialIndentItem::where('id', $ri->indent_item_id)->increment('ordered_qty', $qty);
                }
                $taxable += $line; $cg += $c; $sg += $s; $ig += $i;
            }
            $tax = $cg + $sg + $ig;
            $po->update(['subtotal' => round($taxable, 2), 'taxable_amount' => round($taxable, 2), 'cgst' => round($cg, 2), 'sgst' => round($sg, 2),
                'igst' => round($ig, 2), 'tax_amount' => round($tax, 2), 'total_amount' => round($taxable + $tax + (float) $winner->freight, 2)]);

            $rfq->update(['status' => 'awarded', 'awarded_vendor_id' => $vendor->id, 'award_reason' => $reason]);
            $indent?->refreshOrderStatus();
            // Plan lines move to "ordered"
            if ($indent) {
                ProcurementPlanItem::whereIn('id', $indent->items()->pluck('procurement_plan_item_id')->filter())->whereIn('status', ['planned', 'requested'])->update(['status' => 'ordered']);
            }

            return $po;
        });
    }
}
