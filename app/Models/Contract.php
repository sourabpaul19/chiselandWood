<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Contract register (blueprint §19): LOI, work order or agreement and its commercial terms. */
class Contract extends Model
{
    use SoftDeletes, BelongsToCompany, Auditable;

    public const TYPES = ['loi' => 'Letter of intent', 'work_order' => 'Work order', 'agreement' => 'Agreement'];
    public const STATUSES = ['draft' => 'Draft', 'active' => 'Active', 'completed' => 'Completed', 'closed' => 'Closed', 'terminated' => 'Terminated'];
    public const DOC_TYPES = ['loi' => 'LOI', 'work_order' => 'Work order', 'agreement' => 'Agreement', 'boq' => 'BOQ', 'drawing' => 'Drawings',
        'specification' => 'Specifications', 'insurance' => 'Insurance policy', 'bank_guarantee' => 'Bank guarantee', 'correspondence' => 'Correspondence', 'other' => 'Other'];

    protected $fillable = ['retention_released', 'retention_released_on', 'company_id', 'contract_no', 'title', 'contract_type', 'client_reference', 'client_id', 'lead_id', 'quotation_id', 'estimate_id',
        'estimate_version_id', 'project_id', 'contract_date', 'start_date', 'completion_date', 'contract_value', 'gst_rate', 'advance_pct', 'retention_pct',
        'retention_release_days', 'ld_pct_per_week', 'ld_cap_pct', 'security_deposit_pct', 'performance_guarantee_amount', 'pg_expiry_date',
        'insurance_policy', 'insurance_expiry_date', 'warranty_months', 'payment_terms_days', 'payment_terms', 'variation_rules',
        'allow_variation_before_approval', 'handover_date', 'status', 'created_by'];

    protected $casts = ['contract_date' => 'date', 'start_date' => 'date', 'completion_date' => 'date', 'pg_expiry_date' => 'date',
        'insurance_expiry_date' => 'date', 'handover_date' => 'date', 'contract_value' => 'decimal:2', 'performance_guarantee_amount' => 'decimal:2',
        'allow_variation_before_approval' => 'boolean'];

    public function client() { return $this->belongsTo(Client::class); }
    public function lead() { return $this->belongsTo(Lead::class); }
    public function quotation() { return $this->belongsTo(Quotation::class); }
    public function estimate() { return $this->belongsTo(Estimate::class); }
    public function estimateVersion() { return $this->belongsTo(EstimateVersion::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function documents() { return $this->hasMany(ContractDocument::class)->latest(); }
    public function milestones() { return $this->hasMany(BillingMilestone::class)->orderBy('sequence'); }
    public function variations() { return $this->hasMany(Variation::class)->latest('id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function approvedVariationsTotal(): float
    {
        return (float) $this->variations()->where('status', 'approved')->sum('amount');
    }

    /** Original value + approved variations (blueprint §44: ₹5 Cr + ₹25 L = ₹5.25 Cr). */
    public function revisedValue(): float
    {
        return (float) $this->contract_value + $this->approvedVariationsTotal();
    }

    public function advanceAmount(): float { return (float) $this->contract_value * (float) $this->advance_pct / 100; }
    public function retentionAmount(): float { return $this->revisedValue() * (float) $this->retention_pct / 100; }

    /** Completion date moved by approved variations' time impact. */
    public function revisedCompletion(): ?\Carbon\Carbon
    {
        if (!$this->completion_date) {
            return null;
        }
        $days = (int) $this->variations()->where('status', 'approved')->sum('time_impact_days');

        return $this->completion_date->copy()->addDays($days);
    }

    public function warrantyExpiry(): ?\Carbon\Carbon
    {
        return $this->handover_date && $this->warranty_months ? $this->handover_date->copy()->addMonths($this->warranty_months) : null;
    }

    public function retentionReleaseDate(): ?\Carbon\Carbon
    {
        return $this->handover_date && $this->retention_release_days ? $this->handover_date->copy()->addDays($this->retention_release_days) : null;
    }

    /** Maximum LD exposure at the cap. */
    public function ldCapAmount(): ?float
    {
        return $this->ld_cap_pct ? $this->revisedValue() * (float) $this->ld_cap_pct / 100 : null;
    }

    protected static function booted()
    {
        static::creating(function (Contract $c) {
            if (!$c->contract_no) {
                $last = static::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0;
                $c->contract_no = 'CON-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $c->created_by ??= auth()->id();
        });
    }

    public function clientRaBills() { return $this->hasMany(ClientRaBill::class)->orderBy('sequence'); }
}
