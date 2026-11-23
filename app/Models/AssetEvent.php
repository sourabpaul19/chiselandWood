<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetEvent extends Model
{
    public const TYPES = ['transfer' => 'Moved', 'maintenance' => 'Maintenance', 'repair' => 'Repair', 'depreciation' => 'Depreciation', 'disposal' => 'Disposal', 'note' => 'Note'];

    protected $fillable = ['asset_id', 'type', 'event_date', 'summary', 'cost', 'vendor', 'meta', 'user_id'];

    protected $casts = ['event_date' => 'date', 'meta' => 'array'];

    public function asset() { return $this->belongsTo(Asset::class); }
    public function user() { return $this->belongsTo(User::class); }
}
