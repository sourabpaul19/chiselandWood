<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Material approval (blueprint §26): proposed -> sample -> designer -> client approval -> approved material for procurement. */
class MaterialApproval extends Model
{
    use Auditable;

    public const STATUSES = ['proposed' => 'Proposed', 'sample_submitted' => 'Sample submitted', 'designer_approved' => 'Designer approved - with client',
        'client_approved' => 'Approved by client', 'rejected' => 'Rejected'];

    protected $fillable = ['ma_no', 'project_id', 'inventory_item_id', 'material', 'brand', 'specification', 'location_use', 'proposed_by', 'sample_submitted_on', 'status',
        'designer_comment', 'designer_id', 'designer_at', 'client_comment', 'client_user_id', 'client_at'];

    protected $casts = ['sample_submitted_on' => 'date', 'designer_at' => 'datetime', 'client_at' => 'datetime'];

    public function project() { return $this->belongsTo(Project::class); }
    public function item() { return $this->belongsTo(InventoryItem::class, 'inventory_item_id'); }
    public function proposer() { return $this->belongsTo(User::class, 'proposed_by'); }
    public function designer() { return $this->belongsTo(User::class, 'designer_id'); }
    public function clientUser() { return $this->belongsTo(User::class, 'client_user_id'); }
    public function photos() { return $this->morphMany(SitePhoto::class, 'photoable'); }

    protected static function booted()
    {
        static::creating(function (MaterialApproval $m) {
            $m->ma_no ??= 'MA-' . str_pad((string) ((static::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $m->proposed_by ??= auth()->id();
        });
    }
}
