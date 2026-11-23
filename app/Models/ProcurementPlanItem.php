<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a project needs to buy, generated from its estimate (feeds indents / POs in Phase 3). */
class ProcurementPlanItem extends Model
{
    protected $fillable = ['project_id', 'wbs_id', 'rate_item_id', 'cost_code_id', 'type', 'name', 'specification', 'quantity', 'uom',
        'budget_rate', 'budget_amount', 'required_by', 'status'];

    protected $casts = ['required_by' => 'date', 'quantity' => 'decimal:3', 'budget_amount' => 'decimal:2', 'budget_rate' => 'decimal:2'];

    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function rateItem() { return $this->belongsTo(RateItem::class); }
}
