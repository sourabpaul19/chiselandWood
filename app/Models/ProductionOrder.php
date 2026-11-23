<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Factory work order (blueprint §64): plan -> materials issued -> job cards -> QC -> finished goods -> dispatch. */
class ProductionOrder extends Model
{
    use BelongsToCompany, Auditable;

    public const STATUSES = ['planned' => 'Planned', 'in_progress' => 'In production', 'qc' => 'Awaiting QC', 'completed' => 'Finished goods in store',
        'dispatched' => 'Dispatched', 'cancelled' => 'Cancelled'];
    public const TONES = ['planned' => 'muted', 'in_progress' => 'info', 'qc' => 'warn', 'completed' => 'pos', 'dispatched' => 'pos', 'cancelled' => 'muted'];

    protected $fillable = ['company_id', 'order_no', 'bom_id', 'product_item_id', 'quantity', 'project_id', 'warehouse_id', 'planned_start', 'planned_end', 'status',
        'material_cost', 'labour_cost', 'overhead_cost', 'unit_cost', 'qc_passed', 'qc_rejected', 'qc_notes', 'qc_by', 'completed_at', 'dispatch_warehouse_id', 'dispatched_on', 'notes', 'created_by'];

    protected $casts = ['planned_start' => 'date', 'planned_end' => 'date', 'completed_at' => 'datetime', 'dispatched_on' => 'date'];

    public function bom() { return $this->belongsTo(Bom::class); }
    public function product() { return $this->belongsTo(InventoryItem::class, 'product_item_id'); }
    public function project() { return $this->belongsTo(Project::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function dispatchWarehouse() { return $this->belongsTo(Warehouse::class, 'dispatch_warehouse_id'); }
    public function jobCards() { return $this->hasMany(JobCard::class)->orderBy('sequence'); }
    public function issues() { return $this->hasMany(StockLedger::class, 'reference_id')->where('reference_type', 'production_order'); }
    public function qcUser() { return $this->belongsTo(User::class, 'qc_by'); }

    public function materialsIssued(): bool { return (float) $this->material_cost > 0; }
    public function isLate(): bool { return in_array($this->status, ['planned', 'in_progress', 'qc'], true) && $this->planned_end->isPast(); }

    protected static function booted()
    {
        static::creating(function (ProductionOrder $p) {
            $p->order_no ??= 'PRD-' . str_pad((string) ((static::withoutGlobalScope('company')->max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $p->created_by ??= auth()->id();
        });
    }
}
