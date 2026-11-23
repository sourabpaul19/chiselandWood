<?php

namespace App\Services;

use App\Models\VendorBill;
use Illuminate\Support\Facades\DB;

/**
 * PO vs GRN vs invoice (blueprint §31).
 * For each bill line tied to a PO line: ordered, received (accepted), billed before, billed now, PO rate vs billed rate.
 * Flags: billed more than received, billed more than ordered, rate above PO (> 0.5%), lines not on the PO.
 */
class ThreeWayMatch
{
    public const RATE_TOLERANCE_PCT = 0.5;

    public function run(VendorBill $bill): VendorBill
    {
        if (!$bill->purchase_order_id) {
            $bill->update(['match_status' => 'not_applicable', 'match_report' => null]);

            return $bill;
        }
        $lines = [];
        $issues = 0;
        foreach ($bill->items()->with('poItem.inventoryItem')->get() as $it) {
            $po = $it->poItem;
            if (!$po) {
                $lines[] = ['description' => $it->description, 'billed' => (float) $it->quantity, 'rate' => (float) $it->rate, 'issues' => ['Not on the purchase order']];
                $issues++;
                continue;
            }
            $received = (float) DB::table('goods_receipt_items')->where('purchase_order_item_id', $po->id)->sum('received_quantity');
            $billedBefore = (float) DB::table('vendor_bill_items as i')->join('vendor_bills as b', 'b.id', '=', 'i.vendor_bill_id')
                ->where('i.purchase_order_item_id', $po->id)->where('b.id', '!=', $bill->id)->whereNull('b.deleted_at')
                ->whereNotIn('b.status', ['cancelled', 'rejected'])->sum('i.quantity');
            $billed = (float) $it->quantity;
            $found = [];
            if ($billedBefore + $billed > $received + 0.0001) {
                $found[] = round($billedBefore + $billed - $received, 3) . ' more billed than received (' . $received . ' received' . ($billedBefore ? ', ' . $billedBefore . ' already billed' : '') . ')';
            }
            if ($billedBefore + $billed > (float) $po->quantity + 0.0001) {
                $found[] = 'Billed beyond the ordered ' . (float) $po->quantity;
            }
            if ((float) $po->unit_price > 0 && (float) $it->rate > (float) $po->unit_price * (1 + self::RATE_TOLERANCE_PCT / 100)) {
                $found[] = 'Rate ₹' . number_format((float) $it->rate, 2) . ' vs PO ₹' . number_format((float) $po->unit_price, 2)
                    . ' (+' . round(((float) $it->rate / (float) $po->unit_price - 1) * 100, 1) . '%)';
            }
            $issues += count($found);
            $lines[] = ['description' => $it->description, 'ordered' => (float) $po->quantity, 'received' => $received, 'billed_before' => $billedBefore,
                'billed' => $billed, 'po_rate' => (float) $po->unit_price, 'rate' => (float) $it->rate, 'issues' => $found];
        }
        $bill->update(['match_status' => $issues ? 'mismatch' : 'matched', 'match_report' => $lines]);

        return $bill;
    }
}
