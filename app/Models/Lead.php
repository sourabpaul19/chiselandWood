<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use \App\Models\Concerns\BelongsToCompany, \App\Models\Concerns\Auditable;
    use SoftDeletes;

    public const PROPERTY_TYPES = ['Apartment', 'Independent House', 'Villa', 'Office', 'Shop / Showroom', 'Restaurant / Cafe', 'Hotel', 'Clinic', 'Other'];
    public const LEAD_TYPES = ['Residential', 'Commercial', 'Office', 'Modular Kitchen', 'Renovation', 'Supplier / Vendor', 'Other'];
    public const PRIORITIES = ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'];

    protected $fillable = [
        'lead_id', 'name', 'company_name', 'email', 'phone', 'alternate_phone', 'address', 'city', 'state', 'pincode',
        'lead_source_id', 'lead_type', 'property_type', 'area_sqft', 'requirements', 'expected_start_date',
        'inquiry_date', 'budget_expectation', 'project_type_id', 'lead_status_id', 'priority', 'lost_reason',
        'notes', 'follow_up_date', 'last_contacted_at', 'staff_id', 'status',
        'converted_type', 'converted_id', 'converted_at', 'converted_by',
        // C&W OS lead screen (blueprint §11)
        'client_id', 'project_name', 'sector', 'referred_by', 'estimated_value', 'expected_completion_date', 'competition',
        'probability', 'next_action', 'decision_maker_id',
    ];

    public const SECTORS = ['Residential', 'Hospitality', 'Corporate office', 'Retail', 'Healthcare', 'Education', 'F&B', 'Real estate', 'Industrial', 'Government', 'Other'];

    public function client() { return $this->belongsTo(Client::class); }
    public function contacts() { return $this->morphMany(Contact::class, 'contactable')->orderByDesc('is_decision_maker')->orderBy('name'); }
    public function decisionMaker() { return $this->belongsTo(Contact::class, 'decision_maker_id'); }
    public function tenders() { return $this->hasMany(Tender::class); }
    public function estimates() { return $this->hasMany(Estimate::class); }
    public function quotations() { return $this->hasMany(Quotation::class); }

    /** Weighted pipeline value = estimated value x probability. */
    public function weightedValue(): float
    {
        return (float) ($this->estimated_value ?: $this->budgetValue()) * (($this->probability ?? 0) / 100);
    }


    protected $casts = [
        'inquiry_date'        => 'date',
        'expected_start_date' => 'date',
        'follow_up_date'      => 'datetime',
        'last_contacted_at'   => 'datetime',
        'converted_at'        => 'datetime',
        'expected_completion_date' => 'date',
        'estimated_value'     => 'decimal:2',
    ];

    public function leadSource() {
        return $this->belongsTo(LeadSource::class,'lead_source_id');
    }

    public function leadStatus() {
        return $this->belongsTo(LeadStatus::class,'lead_status_id');
    }

    public function type()
    {
        return $this->belongsTo(ProjectType::class, 'project_type_id');
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function activities()
    {
        return $this->hasMany(LeadActivity::class)->latest('created_at')->latest('id');
    }

    public function convertedBy()
    {
        return $this->belongsTo(User::class, 'converted_by');
    }

    /** The client or vendor record this lead became (or null). */
    public function convertedRecord()
    {
        return match ($this->converted_type) {
            'client' => Client::with('user')->find($this->converted_id),
            'vendor' => Vendor::with('user')->find($this->converted_id),
            default  => null,
        };
    }

    /**
     * Which lead each converted client / vendor came from, keyed by their user id:
     * [user_id => (object) {id, lead_id, converted_at}]
     */
    public static function sourceMap(string $type): \Illuminate\Support\Collection
    {
        $table = $type === 'vendor' ? 'vendors' : 'clients';

        return \Illuminate\Support\Facades\DB::table('leads as l')
            ->join("$table as r", 'r.id', '=', 'l.converted_id')
            ->where('l.converted_type', $type)->whereNull('l.deleted_at')
            ->get(['r.user_id', 'l.id', 'l.lead_id', 'l.converted_at'])
            ->keyBy('user_id');
    }

    public function isClosed(): bool
    {
        return (bool) ($this->leadStatus->is_won ?? false) || (bool) ($this->leadStatus->is_lost ?? false) || $this->converted_at !== null;
    }

    public function isFollowUpOverdue(): bool
    {
        return !$this->isClosed() && $this->follow_up_date && $this->follow_up_date->isPast();
    }

    /** Budget expectation as a number when it is one (the field is free text). */
    public function budgetValue(): float
    {
        if ($this->estimated_value) {
            return (float) $this->estimated_value;
        }
        return (float) preg_replace('/[^\d.]/', '', (string) $this->budget_expectation);
    }

    protected static function booted()
    {
        static::creating(function ($lead) {
            if (!$lead->lead_id) {
                $last = self::withTrashed()->withoutGlobalScope('company')->orderBy('id', 'desc')->first();
                $number = ($last && $last->lead_id) ? (int) substr($last->lead_id, 4) + 1 : 1;
                $lead->lead_id = 'LEAD' . str_pad($number, 5, '0', STR_PAD_LEFT);
            }
        });

        static::created(function (Lead $lead) {
            if (auth()->check()) {
                LeadActivity::log($lead->id, 'created', null, null, ['source' => $lead->leadSource->name ?? null]);
            }
        });

        // Stage, owner and follow-up changes are logged automatically, from any screen.
        static::updated(function (Lead $lead) {
            if (!auth()->check()) {
                return;
            }
            $c = $lead->getChanges();
            $o = $lead->getOriginal();

            if (array_key_exists('lead_status_id', $c)) {
                $from = LeadStatus::find($o['lead_status_id'] ?? null)->name ?? '—';
                $to = LeadStatus::find($c['lead_status_id'])->name ?? '—';
                LeadActivity::log($lead->id, 'stage', $lead->lost_reason && $to === 'Lost' ? 'Reason: ' . $lead->lost_reason : null,
                    "{$from} → {$to}", ['from' => $o['lead_status_id'] ?? null, 'to' => $c['lead_status_id']]);
            }
            if (array_key_exists('staff_id', $c)) {
                $name = optional(optional(Staff::find($c['staff_id']))->user)->name;
                LeadActivity::log($lead->id, 'assignment', null, $name ? 'Assigned to ' . $name : 'Unassigned');
            }
            if (array_key_exists('follow_up_date', $c) && $c['follow_up_date']) {
                LeadActivity::log($lead->id, 'follow_up', null, 'Next follow-up ' . \Carbon\Carbon::parse($c['follow_up_date'])->format('D d M, h:i A'));
            }
        });
    }
}
