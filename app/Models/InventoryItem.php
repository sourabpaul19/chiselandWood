<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryItem extends Model
{
    use \App\Models\Concerns\Auditable;
    //
    use SoftDeletes;


    protected $fillable = [
        'inventory_category_id', 'is_catalogue', 'image_path', 'spec_path',
        'unit_id',
        'brand_id',
        'vendor_id',
        'name',
        'sku',
        'description',
        'stocks',
        'minimum_stock',
        'purchase_price',
        'selling_price',
        'status',
        'gst_rate',
        'discount_type',
        'discount_value',
        // C&W OS
        'hsn_code', 'standard_rate', 'max_stock', 'reorder_point', 'lead_time_days', 'warranty_months', 'batch_tracking', 'barcode',
    ];

    public function warehouseStock() { return $this->hasMany(WarehouseStock::class); }
    public function ledger() { return $this->hasMany(StockLedger::class)->latest('posted_at')->latest('id'); }

    /** Qty at one warehouse. */
    public function stockAt(int $warehouseId): float
    {
        return (float) WarehouseStock::where('warehouse_id', $warehouseId)->where('inventory_item_id', $this->id)->value('quantity');
    }

    /** Allowed wastage % from its categories (highest set). */
    public function allowedWastagePct(): ?float
    {
        $v = $this->categories()->whereNotNull('allowed_wastage_pct')->max('allowed_wastage_pct');
        return $v === null ? null : (float) $v;
    }


    // public function category()
    // {
    //     return $this->belongsTo(InventoryCategory::class, 'category_id');
    // }

    // public function categories()
    // {
    //     return $this->belongsToMany(
    //         InventoryCategory::class,
    //         'inventory_item_category'
    //     );
    // }


    // public function subCategory()
    // {
    //     return $this->belongsTo(InventoryCategory::class, 'sub_category_id');
    // }

    protected $casts = [
        'current_stock' => 'integer',
    ];

    // public function categories()
    // {
    //     return $this->belongsToMany(
    //         InventoryCategory::class,
    //         'inventory_item_category'
    //     )->wherePivot('type', 'category');
    // }

    // public function subCategories()
    // {
    //     return $this->belongsToMany(
    //         InventoryCategory::class,
    //         'inventory_item_category'
    //     )->wherePivot('type', 'sub_category');
    // }

    public function categories()
    {
        return $this->belongsToMany(
            InventoryCategory::class,
            'inventory_item_category',
            'inventory_item_id',
            'inventory_category_id'
        )->withPivot('type');
    }

    public function parentCategories()
    {
        return $this->categories()->wherePivot('type', 'category');
    }

    public function subCategories()
    {
        return $this->categories()->wherePivot('type', 'sub_category');
    }



    public function unit()
    {
        return $this->belongsTo(InventoryUnit::class);
    }
    public function brand()
    {
        return $this->belongsTo(InventoryBrand::class);
    }

    public function stockTransactions()
    {
        return $this->hasMany(StockTransaction::class);
    }

    public function vendor()
    {
        return $this->belongsTo(InventoryVendor::class);
    }

    public function category() { return $this->belongsTo(InventoryCategory::class, 'inventory_category_id'); }

    /** Stock that can be sold: experience centre + central warehouse. */
    public function sellableStock(): float
    {
        return round((float) WarehouseStock::where('inventory_item_id', $this->id)
            ->whereIn('warehouse_id', Warehouse::whereIn('type', ['experience_centre', 'warehouse'])->pluck('id'))->sum('quantity'), 2);
    }
}
