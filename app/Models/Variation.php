<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Variation request (blueprint §44). Changes the contract value only once approved. */
class Variation extends Model
{
    use SoftDeletes, BelongsToCompany, Auditable;

    public const REASONS = ['client_request' => 'Client request', 'design_change' => 'Design change', 'site_condition' => 'Site condition',
        'specification_change' => 'Specification change', 'omission' => 'Omission (scope removed)', 'other' => 'Other'];

    protected $fillable = ['company_id', 'variation_no', 'contract_id', 'project_id', 'wbs_id', 'title', 'description', 'reason', 'requested_by_name',
        'requested_on', 'amount', 'cost_estimate', 'time_impact_days', 'status', 'client_approved', 'client_approval_ref', 'execution_allowed',
        'approved_at', 'created_by'];

    protected $casts = ['requested_on' => 'date', 'approved_at' => 'datetime', 'amount' => 'decimal:2', 'cost_estimate' => 'decimal:2',
        'client_approved' => 'boolean', 'execution_allowed' => 'boolean'];

    public function contract() { return $this->belongsTo(Contract::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    /** Work may proceed if approved, or if the contract's rules allow starting before approval and it was explicitly permitted. */
    public function mayExecute(): bool
    {
        return $this->status === 'approved' || ($this->execution_allowed && $this->status === 'pending');
    }

    public function marginPct(): ?float
    {
        return (float) $this->amount > 0 && $this->cost_estimate !== null
            ? round(((float) $this->amount - (float) $this->cost_estimate) / (float) $this->amount * 100, 1) : null;
    }

    protected static function booted()
    {
        static::creating(function (Variation $v) {
            if (!$v->variation_no) {
                $last = static::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0;
                $v->variation_no = 'VO-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $v->created_by ??= auth()->id();
        });
    }
}
