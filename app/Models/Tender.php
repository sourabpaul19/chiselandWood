<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tender register (blueprint §13). Estimation may only start after a GO decision. */
class Tender extends Model
{
    use SoftDeletes, BelongsToCompany, Auditable;

    public const EMD_MODES = ['DD', 'Bank guarantee', 'Online', 'FDR', 'Exempt'];
    public const DOC_TYPES = ['nit' => 'Tender notice (NIT)', 'boq' => 'BOQ', 'drawing' => 'Drawings', 'specification' => 'Specifications',
        'corrigendum' => 'Corrigendum', 'submission' => 'Our submission', 'other' => 'Other'];

    protected $fillable = ['company_id', 'tender_no', 'title', 'reference_no', 'lead_id', 'client_id', 'client_name', 'location', 'tender_value',
        'submission_deadline', 'pre_bid_date', 'emd_amount', 'emd_mode', 'emd_status', 'security_deposit_pct', 'validity_days', 'payment_terms',
        'expected_margin_pct', 'competition', 'risk_level', 'risk_notes', 'probability', 'decision', 'decision_reason', 'decided_by', 'decided_at',
        'status', 'quoted_value', 'result_notes', 'owner_user_id', 'created_by'];

    protected $casts = ['submission_deadline' => 'datetime', 'pre_bid_date' => 'date', 'decided_at' => 'datetime',
        'tender_value' => 'decimal:2', 'emd_amount' => 'decimal:2', 'quoted_value' => 'decimal:2'];

    public function lead() { return $this->belongsTo(Lead::class); }
    public function client() { return $this->belongsTo(Client::class); }
    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
    public function documents() { return $this->hasMany(TenderDocument::class)->latest(); }
    public function estimates() { return $this->hasMany(Estimate::class); }

    public function clientLabel(): string
    {
        return $this->client?->company_name ?: ($this->client?->user?->name ?: ($this->client_name ?: ($this->lead?->company_name ?: ($this->lead?->name ?? '—'))));
    }

    public function daysLeft(): ?int
    {
        return $this->submission_deadline ? (int) now()->startOfDay()->diffInDays($this->submission_deadline->copy()->startOfDay(), false) : null;
    }

    protected static function booted()
    {
        static::creating(function (Tender $t) {
            if (!$t->tender_no) {
                $last = static::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0;
                $t->tender_no = 'TND-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $t->created_by ??= auth()->id();
        });
    }
}
