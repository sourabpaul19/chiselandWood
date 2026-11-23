<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One BOQ line (blueprint §17). Amounts are computed by App\Services\EstimateCalculator. */
class EstimateItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['estimate_version_id', 'sort', 'item_no', 'wbs_code', 'wbs_name', 'cost_code_id', 'rate_item_id', 'name', 'description',
        'specification', 'quantity', 'uom', 'material_rate', 'wastage_pct', 'labour_rate', 'subcontract_rate', 'transport_rate', 'markup_pct',
        'unit_cost', 'cost_amount', 'selling_rate', 'selling_amount'];

    protected $casts = ['quantity' => 'decimal:3'];

    public function version() { return $this->belongsTo(EstimateVersion::class, 'estimate_version_id'); }
    public function costCode() { return $this->belongsTo(CostCode::class); }
    public function rateItem() { return $this->belongsTo(RateItem::class); }

    /** Direct cost per unit: material (with wastage) + labour + subcontract + transport. */
    public function directUnitCost(): float
    {
        return (float) $this->material_rate * (1 + (float) $this->wastage_pct / 100)
            + (float) $this->labour_rate + (float) $this->subcontract_rate + (float) $this->transport_rate;
    }
}
