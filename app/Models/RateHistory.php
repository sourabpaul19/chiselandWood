<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RateHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'rate_history';

    protected $fillable = ['rate_item_id', 'rate', 'inventory_vendor_id', 'vendor_name', 'source', 'effective_from', 'note', 'user_id'];

    protected $casts = ['rate' => 'decimal:2', 'effective_from' => 'date'];

    public function item() { return $this->belongsTo(RateItem::class, 'rate_item_id'); }
    public function vendor() { return $this->belongsTo(InventoryVendor::class, 'inventory_vendor_id'); }
    public function user() { return $this->belongsTo(User::class); }

    public function vendorLabel(): ?string
    {
        return $this->vendor?->user?->name ?? $this->vendor_name;
    }
}
