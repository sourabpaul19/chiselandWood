<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An estimate / BOQ. Its content lives in versions (V1, V2 …) that are never overwritten:
 * a revision copies the current version into a new one with a recorded reason.
 */
class Estimate extends Model
{
    use SoftDeletes, BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'in_approval' => 'In approval', 'approved' => 'Approved', 'quoted' => 'Quoted', 'won' => 'Won', 'lost' => 'Lost'];

    protected $fillable = ['company_id', 'estimate_no', 'title', 'lead_id', 'tender_id', 'client_id', 'project_id', 'site_location', 'area_sqft',
        'current_version_id', 'approved_version_id', 'status', 'owner_user_id', 'created_by'];

    public function lead() { return $this->belongsTo(Lead::class); }
    public function tender() { return $this->belongsTo(Tender::class); }
    public function client() { return $this->belongsTo(Client::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function versions() { return $this->hasMany(EstimateVersion::class)->orderBy('version_no'); }
    public function currentVersion() { return $this->belongsTo(EstimateVersion::class, 'current_version_id'); }
    public function approvedVersion() { return $this->belongsTo(EstimateVersion::class, 'approved_version_id'); }
    public function quotations() { return $this->hasMany(Quotation::class)->latest('id'); }

    public function partyLabel(): string
    {
        return $this->client?->company_name ?: ($this->client?->user?->name
            ?: ($this->lead ? ($this->lead->company_name ?: $this->lead->name) : ($this->tender?->clientLabel() ?? '—')));
    }

    protected static function booted()
    {
        static::creating(function (Estimate $e) {
            if (!$e->estimate_no) {
                $last = static::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0;
                $e->estimate_no = 'EST-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $e->created_by ??= auth()->id();
        });
    }
}
