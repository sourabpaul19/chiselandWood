<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Subcontract work order (blueprint §37). */
class WorkOrder extends Model
{
    use SoftDeletes, BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Awaiting approval', 'approved' => 'Issued', 'rejected' => 'Rejected', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    protected $fillable = ['company_id', 'wo_no', 'project_id', 'wbs_id', 'vendor_id', 'title', 'scope', 'start_date', 'end_date', 'value', 'advance_pct', 'retention_pct',
        'gst_rate', 'tds_rate', 'payment_terms', 'status', 'created_by'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'value' => 'decimal:2'];

    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function vendor() { return $this->belongsTo(Vendor::class); }
    public function items() { return $this->hasMany(WorkOrderItem::class)->orderBy('sort'); }
    public function raBills() { return $this->hasMany(RaBill::class)->orderBy('sequence'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function isEditable(): bool { return in_array($this->status, ['draft', 'rejected'], true); }

    /** Certified so far across RA bills (gross, excl. GST). */
    public function certifiedValue(): float
    {
        return (float) $this->raBills()->whereNotIn('status', ['draft', 'submitted', 'rejected'])->sum('gross_amount');
    }

    public function advanceAmount(): float { return round((float) $this->value * (float) $this->advance_pct / 100, 2); }

    public function advanceRecovered(?int $exceptBillId = null): float
    {
        return (float) $this->raBills()->where('status', '!=', 'rejected')->when($exceptBillId, fn ($q) => $q->where('id', '!=', $exceptBillId))->sum('advance_recovery');
    }

    protected static function booted()
    {
        static::creating(function (WorkOrder $w) {
            if (!$w->wo_no) {
                $last = static::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0;
                $w->wo_no = 'WO-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $w->created_by ??= auth()->id();
        });
    }

    public function advancePayments() { return $this->hasMany(SubcontractPayment::class)->whereNull('ra_bill_id'); }
    public function advancePaid(): float { return (float) $this->advancePayments()->sum('amount'); }
}
