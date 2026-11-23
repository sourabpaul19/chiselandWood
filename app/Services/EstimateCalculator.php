<?php

namespace App\Services;

use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\EstimateVersion;
use Illuminate\Support\Facades\DB;

/**
 * Estimation engine (blueprint §14):
 *
 *   direct unit cost = material x (1 + wastage%) + labour + subcontract + transport
 *   loaded unit cost = direct x (1 + site overhead% + corporate overhead% + contingency%)
 *   selling rate     = loaded x (1 + markup%)
 *
 * Version totals: direct cost, total (loaded) cost, selling value; margin = selling - total cost.
 */
class EstimateCalculator
{
    public function priceLine(EstimateItem $item, EstimateVersion $v): void
    {
        $direct = $item->directUnitCost();
        $loaded = $direct * $v->overheadFactor();
        $qty = (float) $item->quantity;
        $item->unit_cost = round($loaded, 2);
        $item->cost_amount = round($loaded * $qty, 2);
        $item->selling_rate = round($loaded * (1 + (float) $item->markup_pct / 100), 2);
        $item->selling_amount = round($item->selling_rate * $qty, 2);
    }

    /** Re-price every line and refresh the version totals. */
    public function recalc(EstimateVersion $v): EstimateVersion
    {
        $direct = $cost = $sell = 0;
        foreach ($v->items()->get() as $i => $item) {
            $this->priceLine($item, $v);
            $item->item_no = $item->item_no ?: null;
            $item->save();
            $direct += $item->directUnitCost() * (float) $item->quantity;
            $cost += (float) $item->cost_amount;
            $sell += (float) $item->selling_amount;
        }
        $v->update(['direct_cost' => round($direct, 2), 'total_cost' => round($cost, 2), 'selling_value' => round($sell, 2)]);

        return $v;
    }

    /** Number lines 1.01, 1.02 … grouped by WBS in order of appearance. */
    public function renumber(EstimateVersion $v): void
    {
        $groups = [];
        foreach ($v->items()->get() as $item) {
            $key = $item->wbs_code ?: '—';
            $groups[$key] ??= ['n' => count($groups) + 1, 'i' => 0];
            $groups[$key]['i']++;
            $item->update(['item_no' => $groups[$key]['n'] . '.' . str_pad((string) $groups[$key]['i'], 2, '0', STR_PAD_LEFT)]);
        }
    }

    /** New version copied from the current one; the old one is frozen as superseded. */
    public function revise(Estimate $estimate, string $reason, ?array $pcts = null): EstimateVersion
    {
        return DB::transaction(function () use ($estimate, $reason, $pcts) {
            $from = $estimate->currentVersion()->with('items')->first();
            $new = $estimate->versions()->create([
                'version_no' => (int) $estimate->versions()->max('version_no') + 1,
                'reason' => $reason,
                'site_overhead_pct' => $pcts['site_overhead_pct'] ?? $from->site_overhead_pct,
                'corporate_overhead_pct' => $pcts['corporate_overhead_pct'] ?? $from->corporate_overhead_pct,
                'contingency_pct' => $pcts['contingency_pct'] ?? $from->contingency_pct,
                'margin_pct' => $pcts['margin_pct'] ?? $from->margin_pct,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ]);
            foreach ($from->items as $item) {
                $new->items()->create($item->only($item->getFillable()));
            }
            if ($from->status !== 'approved') {
                $from->update(['status' => 'superseded', 'locked_at' => $from->locked_at ?? now()]);
            } else {
                $from->update(['locked_at' => $from->locked_at ?? now()]);
            }
            $estimate->update(['current_version_id' => $new->id, 'status' => 'draft']);

            return $this->recalc($new);
        });
    }

    /**
     * Line-by-line comparison of two versions: matched by item number, then by name.
     * @return array{rows: array, totals: array}
     */
    public function compare(EstimateVersion $a, EstimateVersion $b): array
    {
        $key = fn ($i) => mb_strtolower(trim($i->wbs_code . '|' . $i->name));
        $left = $a->items()->get()->keyBy($key);
        $right = $b->items()->get()->keyBy($key);
        $rows = [];
        foreach ($left->keys()->merge($right->keys())->unique() as $k) {
            $x = $left[$k] ?? null;
            $y = $right[$k] ?? null;
            $before = (float) ($x->selling_amount ?? 0);
            $after = (float) ($y->selling_amount ?? 0);
            $state = !$x ? 'added' : (!$y ? 'removed' : (abs($before - $after) < 0.01 && (float) $x->quantity == (float) $y->quantity ? 'same' : 'changed'));
            $rows[] = ['item' => $y ?? $x, 'before' => $x, 'after' => $y, 'change' => $after - $before, 'state' => $state];
        }

        return ['rows' => $rows, 'totals' => [
            'before' => (float) $a->selling_value, 'after' => (float) $b->selling_value, 'change' => (float) $b->selling_value - (float) $a->selling_value,
            'cost_before' => (float) $a->total_cost, 'cost_after' => (float) $b->total_cost,
        ]];
    }
}
