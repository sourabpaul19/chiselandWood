<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Every stock movement at every location (blueprint §32). */
class StockLedger extends Model
{
    public const UPDATED_AT = null;

    protected $table = "stock_ledger";

    public const TYPES = ["opening" => "Opening", "purchase" => "Purchase (GRN)", "sale" => "Sale", "sale_return" => "Sale return", "transfer_in" => "Transfer in",
        "transfer_out" => "Transfer out", "issue" => "Issue to site", "return" => "Return from site", "wastage" => "Wastage / damage", "adjustment" => "Adjustment",
        "production_issue" => "Issued to production", "production_receipt" => "Finished goods from production", "service_issue" => "Used in after-sales service"];

    protected $fillable = ["warehouse_id", "inventory_item_id", "type", "qty_in", "qty_out", "balance", "rate", "value", "project_id", "wbs_id", "cost_code_id",
        "reference_type", "reference_id", "reference_no", "note", "user_id", "posted_at"];

    protected $casts = ["posted_at" => "datetime", "qty_in" => "decimal:3", "qty_out" => "decimal:3", "balance" => "decimal:3"];

    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function item() { return $this->belongsTo(InventoryItem::class, "inventory_item_id"); }
    public function project() { return $this->belongsTo(Project::class); }
    public function user() { return $this->belongsTo(User::class); }
}
