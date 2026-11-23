<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstimateVersion extends Model
{
    protected $fillable = ['estimate_id', 'version_no', 'reason', 'site_overhead_pct', 'corporate_overhead_pct', 'contingency_pct', 'margin_pct',
        'direct_cost', 'total_cost', 'selling_value', 'status', 'is_final', 'created_by', 'locked_at'];

    protected $casts = ['is_final' => 'boolean', 'locked_at' => 'datetime', 'site_overhead_pct' => 'decimal:2', 'corporate_overhead_pct' => 'decimal:2',
        'contingency_pct' => 'decimal:2', 'margin_pct' => 'decimal:2', 'direct_cost' => 'decimal:2', 'total_cost' => 'decimal:2', 'selling_value' => 'decimal:2'];

    public function estimate() { return $this->belongsTo(Estimate::class); }
    public function items() { return $this->hasMany(EstimateItem::class)->orderBy('sort'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function label(): string
    {
        return 'V' . $this->version_no . ($this->is_final ? ' (Final)' : '');
    }

    /** Draft versions can be edited; anything submitted, approved or superseded is frozen. */
    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true) && !$this->locked_at;
    }

    public function marginAmount(): float
    {
        return (float) $this->selling_value - (float) $this->total_cost;
    }

    public function marginPct(): ?float
    {
        return (float) $this->selling_value > 0 ? round($this->marginAmount() / (float) $this->selling_value * 100, 1) : null;
    }

    public function overheadFactor(): float
    {
        return 1 + ((float) $this->site_overhead_pct + (float) $this->corporate_overhead_pct + (float) $this->contingency_pct) / 100;
    }
}
