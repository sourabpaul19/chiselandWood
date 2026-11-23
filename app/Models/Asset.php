<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Fixed asset register (blueprint §67). Depreciation is written-down value at the category rate in config/assets.php. */
class Asset extends Model
{
    use BelongsToCompany, Auditable, SoftDeletes;

    public const STATUSES = ['in_use' => 'In use', 'in_store' => 'In store', 'at_site' => 'At site', 'under_repair' => 'Under repair', 'disposed' => 'Disposed'];
    public const TONES = ['in_use' => 'pos', 'in_store' => 'muted', 'at_site' => 'info', 'under_repair' => 'warn', 'disposed' => 'neg'];

    protected $fillable = ['company_id', 'asset_code', 'name', 'category', 'make_model', 'serial_no', 'purchase_date', 'supplier', 'invoice_ref', 'cost', 'opening_wdv', 'opening_date',
        'depreciation_rate', 'depreciation_to_date', 'warehouse_id', 'project_id', 'custodian_staff_id', 'warranty_until', 'maintenance_interval_days', 'next_maintenance_on',
        'status', 'capitalise_now', 'bank_account_id', 'disposed_on', 'disposal_value', 'disposal_note', 'notes', 'created_by'];

    protected $casts = ['purchase_date' => 'date', 'opening_date' => 'date', 'warranty_until' => 'date', 'next_maintenance_on' => 'date', 'disposed_on' => 'date', 'capitalise_now' => 'boolean'];

    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function custodian() { return $this->belongsTo(Staff::class, 'custodian_staff_id'); }
    public function events() { return $this->hasMany(AssetEvent::class)->latest('event_date')->latest('id'); }

    public function bookValue(): float { return round((float) $this->opening_wdv - (float) $this->depreciation_to_date, 2); }
    public function location(): string { return $this->project?->name ?? $this->warehouse?->name ?? '—'; }
    public function maintenanceDue(): bool { return $this->status !== 'disposed' && $this->next_maintenance_on && $this->next_maintenance_on->lte(today()->addDays(7)); }
    public function inWarranty(): bool { return $this->warranty_until && $this->warranty_until->gte(today()); }

    protected static function booted()
    {
        static::creating(function (Asset $a) {
            $a->asset_code ??= 'AST-' . str_pad((string) ((static::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
            $a->created_by ??= auth()->id();
        });
    }
}
