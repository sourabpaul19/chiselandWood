<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Bill of materials (blueprint §65): material + labour + overhead = manufacturing cost; selling price and margin. */
class Bom extends Model
{
    use Auditable;

    protected $fillable = ['bom_no', 'product_item_id', 'name', 'version', 'overhead_pct', 'target_margin_pct', 'selling_price', 'is_active', 'notes', 'created_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function product() { return $this->belongsTo(InventoryItem::class, 'product_item_id'); }
    public function items() { return $this->hasMany(BomItem::class)->orderBy('sort'); }
    public function operations() { return $this->hasMany(BomOperation::class)->orderBy('sequence'); }
    public function orders() { return $this->hasMany(ProductionOrder::class); }

    /** Cost roll-up per unit at today's purchase prices. */
    public function costing(): array
    {
        $this->loadMissing(['items.item', 'operations']);
        $mat = 0;
        $lines = [];
        foreach ($this->items as $i) {
            $q = (float) $i->quantity * (1 + (float) $i->scrap_pct / 100);
            $rate = (float) $i->item?->purchase_price;
            $lines[] = ['item' => $i->item?->name, 'qty' => round($q, 3), 'rate' => $rate, 'amount' => round($q * $rate, 2)];
            $mat += $q * $rate;
        }
        $lab = $this->operations->sum(fn ($o) => (float) $o->hours * (float) $o->rate_per_hour);
        $over = ($mat + $lab) * (float) $this->overhead_pct / 100;
        $cost = $mat + $lab + $over;
        $price = (float) $this->selling_price ?: ($this->target_margin_pct < 100 ? $cost / (1 - (float) $this->target_margin_pct / 100) : $cost);

        return ['lines' => $lines, 'material' => round($mat, 2), 'labour' => round($lab, 2), 'overhead' => round($over, 2), 'cost' => round($cost, 2),
            'price' => round($price, 0), 'margin' => round($price - $cost, 2), 'margin_pct' => $price > 0 ? round(($price - $cost) / $price * 100, 1) : null,
            'hours' => round($this->operations->sum('hours'), 2)];
    }

    protected static function booted()
    {
        static::creating(function (Bom $b) {
            $b->bom_no ??= 'BOM-' . str_pad((string) ((static::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $b->created_by ??= auth()->id();
        });
    }
}
