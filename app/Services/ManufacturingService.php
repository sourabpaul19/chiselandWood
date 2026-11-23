<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\MaterialIndent;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\AppNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manufacturing (blueprint §64): product -> BOM -> production plan -> material requirement -> purchase / stock -> work order
 * -> job cards -> production -> QC -> finished goods -> dispatch. Material is issued FIFO from the factory store;
 * finished goods come into stock at actual cost (material + labour + overhead) per good unit.
 */
class ManufacturingService
{
    public function __construct(private StockService $stock) {}

    public static function factoryId(): int
    {
        return (int) (Warehouse::where('type', 'factory')->value('id') ?? StockService::defaultWarehouseId());
    }

    public function create(array $d): ProductionOrder
    {
        $bom = \App\Models\Bom::with('operations')->findOrFail($d['bom_id']);
        abort_unless($bom->is_active, 422, 'That BOM is not active.');

        return DB::transaction(function () use ($bom, $d) {
            $o = ProductionOrder::create($d + ['product_item_id' => $bom->product_item_id, 'warehouse_id' => self::factoryId(), 'status' => 'planned']);
            foreach ($bom->operations as $op) {
                $o->jobCards()->create(['sequence' => $op->sequence, 'operation' => $op->name, 'workstation' => $op->workstation,
                    'planned_hours' => round((float) $op->hours * (float) $o->quantity, 2), 'rate_per_hour' => $op->rate_per_hour, 'status' => 'pending']);
            }

            return $o;
        });
    }

    /** Material needed by open orders (not yet issued) against stock in the factory and central stores. */
    public function requirement(?Collection $orders = null): Collection
    {
        $orders ??= ProductionOrder::with('bom.items.item')->where('status', 'planned')->get();
        $need = [];
        foreach ($orders as $o) {
            foreach ($o->bom->items as $i) {
                $q = (float) $i->quantity * (1 + (float) $i->scrap_pct / 100) * (float) $o->quantity;
                $need[$i->inventory_item_id]['qty'] = ($need[$i->inventory_item_id]['qty'] ?? 0) + $q;
                $need[$i->inventory_item_id]['orders'][] = $o->order_no;
            }
        }
        $factory = self::factoryId();
        $central = StockService::defaultWarehouseId();
        $open = DB::table('material_indent_items as i')->join('material_indents as m', 'm.id', '=', 'i.material_indent_id')->whereNull('m.deleted_at')
            ->whereIn('m.status', ['draft', 'pending', 'approved', 'partially_ordered'])->where('m.warehouse_id', $factory)->groupBy('i.inventory_item_id')
            ->selectRaw('i.inventory_item_id, SUM(i.quantity - i.ordered_qty) q')->pluck('q', 'inventory_item_id');

        return collect($need)->map(function ($n, $id) use ($factory, $central, $open) {
            $item = InventoryItem::with('unit')->find($id);
            $atFactory = $item->stockAt($factory);
            $atCentral = $item->stockAt($central);
            $short = max(0, round($n['qty'] - $atFactory, 3));

            return (object) ['item' => $item, 'required' => round($n['qty'], 3), 'factory' => $atFactory, 'central' => $atCentral, 'short_at_factory' => $short,
                'to_buy' => max(0, round($short - $atCentral - (float) ($open[$id] ?? 0), 3)), 'on_indent' => (float) ($open[$id] ?? 0), 'orders' => array_values(array_unique($n['orders']))];
        })->sortByDesc('to_buy')->values();
    }

    /** Indent for what must be bought (goes through the normal indent approval). */
    public function raiseIndent(Collection $req): ?MaterialIndent
    {
        $buy = $req->filter(fn ($r) => $r->to_buy > 0);
        if ($buy->isEmpty()) {
            throw ValidationException::withMessages(['indent' => 'Nothing to buy - stock in the factory and central store covers the plan.']);
        }

        return DB::transaction(function () use ($buy) {
            $last = MaterialIndent::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0;
            $ind = MaterialIndent::create(['indent_no' => 'IND-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT), 'warehouse_id' => self::factoryId(), 'required_by' => today()->addDays(7),
                'priority' => 'high', 'notes' => 'Factory material for ' . $buy->flatMap(fn ($r) => $r->orders)->unique()->implode(', '),
                'estimated_value' => round($buy->sum(fn ($r) => $r->to_buy * (float) $r->item->purchase_price), 2), 'status' => 'draft', 'requested_by' => auth()->id()]);
            foreach ($buy as $r) {
                $ind->items()->create(['inventory_item_id' => $r->item->id, 'description' => $r->item->name, 'quantity' => $r->to_buy, 'uom' => $r->item->unit?->name,
                    'available_stock' => $r->factory + $r->central, 'estimated_rate' => $r->item->purchase_price]);
            }

            return $ind;
        });
    }

    /** Issue the BOM quantities from the factory store (FIFO cost) and start production. */
    public function issue(ProductionOrder $o): void
    {
        abort_unless($o->status === 'planned', 422, 'Materials are issued once, when production starts.');
        DB::transaction(function () use ($o) {
            $cost = 0;
            foreach ($o->bom->items as $i) {
                $q = round((float) $i->quantity * (1 + (float) $i->scrap_pct / 100) * (float) $o->quantity, 3);
                $rate = $this->stock->consume($i->inventory_item_id, $o->warehouse_id, $q, 'production_issue',
                    ['project_id' => $o->project_id, 'reference_type' => 'production_order', 'reference_id' => $o->id, 'reference_no' => $o->order_no, 'note' => 'For ' . $o->order_no]);
                $cost += $q * $rate;
            }
            $o->update(['material_cost' => round($cost, 2), 'status' => 'in_progress']);
        });
    }

    public function updateJob($card, array $d): void
    {
        abort_unless(in_array($card->order->status, ['in_progress'], true), 422, 'Job cards are worked while the order is in production.');
        $card->update($d + ($d['status'] === 'in_progress' && !$card->started_at ? ['started_at' => now()] : []) + ($d['status'] === 'done' ? ['finished_at' => now()] : []));
        $o = $card->order->fresh('jobCards');
        $lab = $o->jobCards->sum(fn ($c) => $c->cost());
        $o->update(['labour_cost' => round($lab, 2)] + ($o->jobCards->every(fn ($c) => $c->status === 'done') ? ['status' => 'qc'] : []));
    }

    /** QC: good units go to finished goods at actual cost; rejects are written off in the unit cost. */
    public function qc(ProductionOrder $o, float $passed, float $rejected, ?string $notes, User $by): void
    {
        abort_unless($o->status === 'qc', 422, 'Finish all job cards first.');
        if (abs($passed + $rejected - (float) $o->quantity) > 0.001) {
            throw ValidationException::withMessages(['qc_passed' => 'Passed + rejected must equal the ' . (float) $o->quantity . ' made.']);
        }
        if ($passed <= 0) {
            throw ValidationException::withMessages(['qc_passed' => 'Nothing passed - remake before closing the order.']);
        }
        DB::transaction(function () use ($o, $passed, $rejected, $notes, $by) {
            $over = round(((float) $o->material_cost + (float) $o->labour_cost) * (float) $o->bom->overhead_pct / 100, 2);
            $unit = round(((float) $o->material_cost + (float) $o->labour_cost + $over) / $passed, 2);
            $o->update(['overhead_cost' => $over, 'unit_cost' => $unit, 'qc_passed' => $passed, 'qc_rejected' => $rejected, 'qc_notes' => $notes, 'qc_by' => $by->id,
                'status' => 'completed', 'completed_at' => now()]);
            $this->stock->receive($o->product_item_id, $o->warehouse_id, $passed, $unit, 'production_receipt',
                ['project_id' => $o->project_id, 'reference_type' => 'production_order', 'reference_id' => $o->id, 'reference_no' => $o->order_no, 'note' => 'Finished goods ' . $o->order_no]);
        });
    }

    /** Send finished goods to a site store / the experience centre. */
    public function dispatch(ProductionOrder $o, int $toWarehouseId, Carbon $date): void
    {
        abort_unless($o->status === 'completed', 422, 'Only finished goods in store can be dispatched.');
        DB::transaction(function () use ($o, $toWarehouseId, $date) {
            $this->stock->transfer($o->product_item_id, $o->warehouse_id, $toWarehouseId, (float) $o->qc_passed,
                ['rate' => $o->unit_cost, 'project_id' => $o->project_id, 'reference_type' => 'production_order', 'reference_id' => $o->id, 'reference_no' => $o->order_no, 'note' => 'Dispatch ' . $o->order_no]);
            $o->update(['status' => 'dispatched', 'dispatch_warehouse_id' => $toWarehouseId, 'dispatched_on' => $date]);
        });
        if ($pm = $o->project?->project_manager_id) {
            User::find($pm)?->notify(new AppNotification('task', $o->order_no . ' dispatched from the factory', (float) $o->qc_passed . ' x ' . $o->product?->name, route('admin.production.show', $o)));
        }
    }
}
