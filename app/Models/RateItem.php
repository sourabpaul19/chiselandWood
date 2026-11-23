<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Rate library entry (blueprint §16). Every rate change is kept in rate_history.
 * Shows current rate, last purchase rate, average, vendor-specific rates and the trend.
 */
class RateItem extends Model
{
    use Auditable;

    public const TYPES = ['material' => 'Material', 'labour' => 'Labour', 'subcontract' => 'Subcontract', 'equipment' => 'Equipment',
        'transport' => 'Transport', 'overhead' => 'Overhead'];
    public const UOMS = ['sq.ft', 'sq.m', 'r.ft', 'r.m', 'cu.m', 'nos', 'set', 'kg', 'litre', 'sheet', 'bag', 'day', 'man-day', 'trip', 'lot', 'month', 'point'];

    protected $fillable = ['code', 'name', 'type', 'uom', 'cost_code_id', 'inventory_item_id', 'current_rate', 'wastage_pct', 'gst_rate', 'specification', 'status'];

    protected $casts = ['current_rate' => 'decimal:2', 'wastage_pct' => 'decimal:2', 'gst_rate' => 'decimal:2'];

    public function costCode() { return $this->belongsTo(CostCode::class); }
    public function inventoryItem() { return $this->belongsTo(InventoryItem::class); }
    public function history() { return $this->hasMany(RateHistory::class)->orderByDesc('effective_from')->orderByDesc('id'); }

    /** Record a new rate (keeps history) and make it current when it is the latest. */
    public function setRate(float $rate, array $attrs = []): RateHistory
    {
        $h = $this->history()->create($attrs + [
            'rate' => $rate, 'effective_from' => now()->toDateString(), 'source' => 'manual', 'user_id' => auth()->id(),
        ]);
        $latest = $this->history()->first();
        if ($latest && $latest->id === $h->id) {
            $this->update(['current_rate' => $rate]);
        }

        return $h;
    }

    /** Last price actually paid on a purchase order for the linked inventory item. */
    public function lastPurchaseRate(): ?array
    {
        if (!$this->inventory_item_id) {
            $h = $this->history()->where('source', 'purchase')->first();

            return $h ? ['rate' => (float) $h->rate, 'date' => $h->effective_from, 'vendor' => $h->vendorLabel()] : null;
        }
        $row = DB::table('purchase_order_items as i')->join('purchase_orders as p', 'p.id', '=', 'i.purchase_order_id')
            ->leftJoin('inventory_vendors as v', 'v.id', '=', 'p.vendor_id')->leftJoin('users as u', 'u.id', '=', 'v.user_id')
            ->where('i.inventory_item_id', $this->inventory_item_id)->where('p.status', '!=', 'cancelled')
            ->orderByDesc('p.order_date')->orderByDesc('p.id')
            ->first(['i.unit_price', 'p.order_date', 'u.name as vendor']);

        return $row ? ['rate' => (float) $row->unit_price, 'date' => $row->order_date, 'vendor' => $row->vendor] : null;
    }

    /** Average over the last 12 months of history (falls back to all history). */
    public function averageRate(): ?float
    {
        $avg = $this->history()->where('effective_from', '>=', now()->subYear())->avg('rate') ?? $this->history()->avg('rate');

        return $avg !== null ? round((float) $avg, 2) : null;
    }

    /** Latest rate from each vendor. */
    public function vendorRates()
    {
        return $this->history()->where(fn ($q) => $q->whereNotNull('inventory_vendor_id')->orWhereNotNull('vendor_name'))->get()
            ->unique(fn ($h) => $h->inventory_vendor_id ? 'v' . $h->inventory_vendor_id : 'n' . strtolower($h->vendor_name))->values();
    }

    /** % change from the oldest rate in the last 12 months to the current one. */
    public function trendPct(): ?float
    {
        $first = $this->history()->where('effective_from', '>=', now()->subYear())->orderBy('effective_from')->orderBy('id')->first();
        if (!$first || (float) $first->rate == 0.0) {
            return null;
        }

        return round(((float) $this->current_rate - (float) $first->rate) / (float) $first->rate * 100, 1);
    }

    protected static function booted()
    {
        static::creating(function (RateItem $r) {
            if (!$r->code) {
                $prefix = ['material' => 'MAT', 'labour' => 'LAB', 'subcontract' => 'SUB', 'equipment' => 'EQP', 'transport' => 'TRN', 'overhead' => 'OVH'][$r->type] ?? 'RTE';
                $n = static::where('code', 'like', $prefix . '-%')->count() + 1;
                do {
                    $r->code = $prefix . '-' . str_pad((string) $n++, 3, '0', STR_PAD_LEFT);
                } while (static::where('code', $r->code)->exists());
            }
        });
    }
}
