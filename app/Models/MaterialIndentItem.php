<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialIndentItem extends Model
{
    public $timestamps = false;

    protected $fillable = ["material_indent_id", "inventory_item_id", "procurement_plan_item_id", "cost_code_id", "description", "quantity", "uom", "budget_qty",
        "previously_requested", "available_stock", "estimated_rate", "ordered_qty", "over_budget"];

    protected $casts = ["quantity" => "decimal:3", "budget_qty" => "decimal:3", "previously_requested" => "decimal:3", "available_stock" => "decimal:3",
        "ordered_qty" => "decimal:3", "over_budget" => "boolean"];

    public function indent() { return $this->belongsTo(MaterialIndent::class, "material_indent_id"); }
    public function item() { return $this->belongsTo(InventoryItem::class, "inventory_item_id"); }
    public function planItem() { return $this->belongsTo(ProcurementPlanItem::class, "procurement_plan_item_id"); }
    public function costCode() { return $this->belongsTo(CostCode::class); }

    /** Budget left after earlier requests (null = not budgeted). */
    public function budgetBalance(): ?float
    {
        return $this->budget_qty === null ? null : (float) $this->budget_qty - (float) $this->previously_requested;
    }

    public function balanceToOrder(): float
    {
        return max(0, (float) $this->quantity - (float) $this->ordered_qty);
    }
}
