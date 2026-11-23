<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** A stock document: site issue, return, transfer, wastage write-off or count adjustment. */
class MaterialMovement extends Model
{
    use BelongsToCompany, Auditable;

    public const TYPES = ['issue' => 'Issue to site', 'return' => 'Return from site', 'transfer' => 'Transfer', 'wastage' => 'Wastage / damage', 'adjustment' => 'Stock adjustment'];
    public const PREFIX = ['issue' => 'MIS', 'return' => 'MRN', 'transfer' => 'STN', 'wastage' => 'WST', 'adjustment' => 'ADJ'];

    protected $fillable = ['company_id', 'movement_no', 'type', 'movement_date', 'from_warehouse_id', 'to_warehouse_id', 'project_id', 'wbs_id', 'cost_code_id',
        'indent_id', 'received_by', 'purpose', 'total_value', 'created_by'];

    protected $casts = ['movement_date' => 'date', 'total_value' => 'decimal:2'];

    public function items() { return $this->hasMany(MaterialMovementItem::class); }
    public function fromWarehouse() { return $this->belongsTo(Warehouse::class, 'from_warehouse_id'); }
    public function toWarehouse() { return $this->belongsTo(Warehouse::class, 'to_warehouse_id'); }
    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function costCode() { return $this->belongsTo(CostCode::class); }
    public function indent() { return $this->belongsTo(MaterialIndent::class, 'indent_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    protected static function booted()
    {
        static::creating(function (MaterialMovement $m) {
            if (!$m->movement_no) {
                $prefix = self::PREFIX[$m->type] . '-' . now()->format('ym') . '-';
                $last = static::withoutGlobalScope('company')->where('movement_no', 'like', $prefix . '%')->max('movement_no');
                $m->movement_no = $prefix . str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
            }
            $m->created_by ??= auth()->id();
        });
    }
}
