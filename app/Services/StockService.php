<?php

namespace App\Services;

use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\MaterialMovement;
use App\Models\StockLedger;
use App\Models\StockTransaction;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Multi-warehouse stock (blueprint §32-35).
 *
 *  inventory_items.stocks      company-wide total (kept as before, used by sales / reports)
 *  warehouse_stock             balance per location
 *  stock_ledger                every movement with running balance, project / WBS / cost code
 *
 * Older screens (GRN, invoices, credit notes) still write stock_transactions; StockTransaction::created
 * forwards those to the ledger (see AppServiceProvider). Movements made here write the ledger directly and
 * a stock_transactions row for the old movement report, with $silent set so it is not posted twice.
 */
class StockService
{
    public static bool $silent = false;

    public static function defaultWarehouseId(): int
    {
        return (int) (Warehouse::where('is_default', true)->value('id') ?? Warehouse::orderBy('id')->value('id'));
    }

    /** Add/remove qty at a warehouse and write the ledger line. Does NOT touch inventory_items.stocks. */
    public function post(int $itemId, int $warehouseId, string $type, float $in, float $out, array $attrs = []): StockLedger
    {
        $row = WarehouseStock::where('warehouse_id', $warehouseId)->where('inventory_item_id', $itemId)->lockForUpdate()->first()
            ?? WarehouseStock::create(['warehouse_id' => $warehouseId, 'inventory_item_id' => $itemId, 'quantity' => 0]);
        $balance = round((float) $row->quantity + $in - $out, 3);
        $row->update(['quantity' => $balance]);

        $rate = $attrs['rate'] ?? null;

        return StockLedger::create($attrs + [
            'warehouse_id' => $warehouseId, 'inventory_item_id' => $itemId, 'type' => $type, 'qty_in' => $in, 'qty_out' => $out, 'balance' => $balance,
            'value' => $rate !== null ? round(($in ?: $out) * (float) $rate, 2) : null, 'user_id' => auth()->id(), 'posted_at' => now(),
        ]);
    }

    /** Forward an old-style stock_transactions row to the ledger. */
    public function fromTransaction(StockTransaction $t): void
    {
        if (self::$silent) {
            return;
        }
        $qty = abs((float) $t->quantity);
        $in = $t->type === 'IN' ? $qty : 0;
        $out = $t->type === 'OUT' ? $qty : 0;
        if ($t->type === 'ADJUSTMENT') {
            $in = (float) $t->quantity > 0 ? $qty : 0;
            $out = (float) $t->quantity < 0 ? $qty : 0;
        }
        $ref = (string) $t->reference_type;
        $type = match (true) {
            str_contains($ref, 'goods_receipt') => 'purchase',
            str_contains($ref, 'credit') => 'sale_return',
            str_contains($ref, 'invoice') => $in ? 'sale_return' : 'sale',
            $t->type === 'ADJUSTMENT' => 'adjustment',
            default => $in ? 'purchase' : 'sale',
        };
        $warehouse = str_contains($ref, 'goods_receipt')
            ? (int) (DB::table('goods_receipts')->where('id', $t->reference_id)->value('warehouse_id') ?: self::defaultWarehouseId())
            : self::defaultWarehouseId();
        // Value stock at what it actually cost (the receipt line / the batch put back), not the item's current price -
        // the ledger value must match the FIFO batches, because the books now carry stock at this value (Phase 8).
        $rate = match (true) {
            $in && str_contains($ref, 'goods_receipt') => DB::table('goods_receipt_items')->where('goods_receipt_id', $t->reference_id)
                ->where('inventory_item_id', $t->inventory_item_id)->orderByDesc('id')->value('unit_cost'),
            $in && str_contains($ref, 'credit') => DB::table('inventory_batches')->where('reference_type', 'credit_note')->where('reference_id', $t->reference_id)
                ->where('inventory_item_id', $t->inventory_item_id)->orderByDesc('id')->value('unit_cost'),
            default => null,
        };
        $rate = (float) ($rate ?? DB::table('inventory_items')->where('id', $t->inventory_item_id)->value('purchase_price') ?? 0);
        $this->post((int) $t->inventory_item_id, $warehouse, $type, $in, $out, [
            'rate' => $rate, 'reference_type' => $ref ?: 'stock_transaction', 'reference_id' => $t->reference_id, 'note' => $t->note,
        ]);
    }

    /**
     * Post a material movement document (issue / return / transfer / wastage / adjustment).
     * $lines: [['inventory_item_id' => , 'quantity' => (+/- for adjustment), 'note' => ]]
     */
    public function postMovement(MaterialMovement $m, array $lines): MaterialMovement
    {
        return DB::transaction(function () use ($m, $lines) {
            $total = 0;
            foreach ($lines as $l) {
                $item = InventoryItem::lockForUpdate()->findOrFail($l['inventory_item_id']);
                $qty = (float) $l['quantity'];
                $ctx = ['project_id' => $m->project_id, 'wbs_id' => $m->wbs_id, 'cost_code_id' => $m->cost_code_id,
                    'reference_type' => 'material_movement', 'reference_id' => $m->id, 'reference_no' => $m->movement_no, 'note' => $l['note'] ?? $m->purpose];

                switch ($m->type) {
                    case 'issue':
                    case 'wastage':
                        $this->assertAvailable($item, $m->from_warehouse_id, $qty);
                        $rate = $this->consumeFifo($item, $qty);
                        $item->decrement('stocks', $qty);
                        $this->post($item->id, $m->from_warehouse_id, $m->type, 0, $qty, $ctx + ['rate' => $rate]);
                        $this->legacy($item->id, 'OUT', $qty, $m);
                        break;
                    case 'return':
                        $rate = $this->projectIssueRate($item->id, $m->project_id) ?? (float) $item->purchase_price;
                        InventoryBatch::create(['inventory_item_id' => $item->id, 'quantity' => $qty, 'remaining_quantity' => $qty, 'unit_cost' => $rate,
                            'selling_price' => $item->selling_price, 'reference_type' => 'material_return', 'reference_id' => $m->id]);
                        $item->increment('stocks', $qty);
                        $this->post($item->id, $m->to_warehouse_id, 'return', $qty, 0, $ctx + ['rate' => $rate]);
                        $this->legacy($item->id, 'IN', $qty, $m);
                        break;
                    case 'transfer':
                        $this->assertAvailable($item, $m->from_warehouse_id, $qty);
                        $rate = (float) $item->purchase_price;
                        $this->post($item->id, $m->from_warehouse_id, 'transfer_out', 0, $qty, $ctx + ['rate' => $rate]);
                        $this->post($item->id, $m->to_warehouse_id, 'transfer_in', $qty, 0, $ctx + ['rate' => $rate]);
                        break;
                    case 'adjustment':
                        $wh = $m->to_warehouse_id ?? $m->from_warehouse_id;
                        if ($qty < 0) {
                            $this->assertAvailable($item, $wh, -$qty);
                            $rate = $this->consumeFifo($item, -$qty);
                            $item->decrement('stocks', -$qty);
                            $this->post($item->id, $wh, 'adjustment', 0, -$qty, $ctx + ['rate' => $rate]);
                            $this->legacy($item->id, 'OUT', -$qty, $m);
                        } else {
                            $rate = (float) $item->purchase_price;
                            InventoryBatch::create(['inventory_item_id' => $item->id, 'quantity' => $qty, 'remaining_quantity' => $qty, 'unit_cost' => $rate,
                                'selling_price' => $item->selling_price, 'reference_type' => 'stock_adjustment', 'reference_id' => $m->id]);
                            $item->increment('stocks', $qty);
                            $this->post($item->id, $wh, 'adjustment', $qty, 0, $ctx + ['rate' => $rate]);
                            $this->legacy($item->id, 'IN', $qty, $m);
                        }
                        $qty = abs($qty);
                        break;
                }
                $value = round($qty * (float) ($rate ?? 0), 2);
                $m->items()->create(['inventory_item_id' => $item->id, 'quantity' => (float) $l['quantity'], 'rate' => $rate ?? 0, 'value' => $value, 'note' => $l['note'] ?? null]);
                $total += $value;
            }
            $m->update(['total_value' => round($total, 2)]);

            return $m;
        });
    }

    /** Take stock out of a store at FIFO cost (production issue, service parts). Returns the unit rate. */
    public function consume(int $itemId, int $warehouseId, float $qty, string $type, array $ctx = []): float
    {
        return DB::transaction(function () use ($itemId, $warehouseId, $qty, $type, $ctx) {
            $item = InventoryItem::lockForUpdate()->findOrFail($itemId);
            $this->assertAvailable($item, $warehouseId, $qty);
            $rate = $this->consumeFifo($item, $qty);
            $item->decrement('stocks', $qty);
            $this->post($item->id, $warehouseId, $type, 0, $qty, $ctx + ['rate' => $rate]);

            return $rate;
        });
    }

    /** Bring stock in at a known unit cost (finished goods from production). */
    public function receive(int $itemId, int $warehouseId, float $qty, float $unitCost, string $type, array $ctx = []): void
    {
        DB::transaction(function () use ($itemId, $warehouseId, $qty, $unitCost, $type, $ctx) {
            $item = InventoryItem::lockForUpdate()->findOrFail($itemId);
            InventoryBatch::create(['inventory_item_id' => $item->id, 'quantity' => $qty, 'remaining_quantity' => $qty, 'unit_cost' => $unitCost,
                'selling_price' => $item->selling_price, 'reference_type' => $ctx['reference_type'] ?? $type, 'reference_id' => $ctx['reference_id'] ?? null]);
            $item->increment('stocks', $qty);
            $this->post($item->id, $warehouseId, $type, $qty, 0, $ctx + ['rate' => $unitCost]);
        });
    }

    /** Move stock between stores at its purchase price (dispatch of finished goods). */
    public function transfer(int $itemId, int $from, int $to, float $qty, array $ctx = []): void
    {
        DB::transaction(function () use ($itemId, $from, $to, $qty, $ctx) {
            $item = InventoryItem::lockForUpdate()->findOrFail($itemId);
            $this->assertAvailable($item, $from, $qty);
            $rate = $ctx['rate'] ?? (float) $item->purchase_price;
            $this->post($item->id, $from, 'transfer_out', 0, $qty, $ctx + ['rate' => $rate]);
            $this->post($item->id, $to, 'transfer_in', $qty, 0, $ctx + ['rate' => $rate]);
        });
    }

    private function assertAvailable(InventoryItem $item, ?int $warehouseId, float $qty): void
    {
        $have = $warehouseId ? $item->stockAt($warehouseId) : 0;
        if ($qty > $have + 0.0001) {
            $wh = Warehouse::find($warehouseId)?->name ?? 'that location';
            throw ValidationException::withMessages(['items' => "Only {$have} of {$item->name} at {$wh} - cannot move {$qty}."]);
        }
    }

    /** FIFO cost of consuming $qty; any shortfall in batches is valued at the purchase price instead of failing. */
    private function consumeFifo(InventoryItem $item, float $qty): float
    {
        $left = $qty;
        $cost = 0;
        foreach (InventoryBatch::where('inventory_item_id', $item->id)->where('remaining_quantity', '>', 0)->orderBy('id')->lockForUpdate()->get() as $b) {
            if ($left <= 0) {
                break;
            }
            $take = min((float) $b->remaining_quantity, $left);
            $b->decrement('remaining_quantity', $take);
            $cost += $take * (float) $b->unit_cost;
            $left -= $take;
        }
        $cost += $left * (float) $item->purchase_price;

        return $qty > 0 ? round($cost / $qty, 2) : 0;
    }

    /** Average rate the project was charged for this item (so returns credit the same value). */
    private function projectIssueRate(int $itemId, ?int $projectId): ?float
    {
        if (!$projectId) {
            return null;
        }
        $r = StockLedger::where('inventory_item_id', $itemId)->where('project_id', $projectId)->where('type', 'issue')
            ->selectRaw('SUM(value) v, SUM(qty_out) q')->first();

        return $r && (float) $r->q > 0 ? round((float) $r->v / (float) $r->q, 2) : null;
    }

    private function legacy(int $itemId, string $type, float $qty, MaterialMovement $m): void
    {
        self::$silent = true;
        try {
            StockTransaction::create(['inventory_item_id' => $itemId, 'type' => $type, 'quantity' => $qty, 'reference_type' => 'material_movement',
                'reference_id' => $m->id, 'note' => MaterialMovement::TYPES[$m->type] . ' ' . $m->movement_no]);
        } finally {
            self::$silent = false;
        }
    }

    /**
     * Project material consumption vs plan and allowed wastage (blueprint §33-35).
     * @return \Illuminate\Support\Collection rows: item, planned, issued, returned, wasted, net, value, allowed_pct, actual_pct, exceeds
     */
    public function projectConsumption(int $projectId)
    {
        $moves = StockLedger::with('item.categories')->where('project_id', $projectId)->whereIn('type', ['issue', 'return', 'wastage'])->get()->groupBy('inventory_item_id');
        $plan = DB::table('procurement_plan_items as p')->join('rate_items as r', 'r.id', '=', 'p.rate_item_id')
            ->where('p.project_id', $projectId)->whereNotNull('r.inventory_item_id')->where('p.type', 'material')
            ->selectRaw('r.inventory_item_id, SUM(p.quantity) qty, MAX(r.wastage_pct) wastage')->groupBy('r.inventory_item_id')->get()->keyBy('inventory_item_id');

        return $moves->map(function ($rows, $itemId) use ($plan) {
            $item = $rows->first()->item;
            $issued = (float) $rows->where('type', 'issue')->sum('qty_out');
            $returned = (float) $rows->where('type', 'return')->sum('qty_in');
            $wasted = (float) $rows->where('type', 'wastage')->sum('qty_out');
            $net = $issued - $returned + $wasted;
            $planned = isset($plan[$itemId]) ? (float) $plan[$itemId]->qty : null;
            $allowed = isset($plan[$itemId]) && $plan[$itemId]->wastage !== null ? (float) $plan[$itemId]->wastage : $item?->allowedWastagePct();
            $actual = $planned ? round(($net - $planned) / $planned * 100, 1) : null;

            return (object) [
                'item' => $item, 'planned' => $planned, 'issued' => $issued, 'returned' => $returned, 'wasted' => $wasted, 'net' => $net,
                'value' => (float) $rows->where('type', 'issue')->sum('value') - (float) $rows->where('type', 'return')->sum('value') + (float) $rows->where('type', 'wastage')->sum('value'),
                'allowed_pct' => $allowed, 'actual_pct' => $actual,
                'exceeds' => $actual !== null && $allowed !== null && $actual > $allowed,
            ];
        })->values();
    }
}
