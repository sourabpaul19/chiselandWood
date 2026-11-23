<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Concerns\HasAadhaar;

class Client extends Model
{
    use \App\Models\Concerns\Auditable;
    use SoftDeletes, HasAadhaar;

    protected $fillable = [
        'user_id',
        'client_id',
        'name',
        'email',
        'company_name',
        'phone',
        'address',
        'client_state', // ✅ ADD
        'social_media',
        'preferred_communication',
        'budget_range',
        'notes',
        'document',
        'status',
        'gstin',
        'cin',
        'pincode',
        // C&W OS customer master
        'trade_name', 'customer_type', 'industry', 'pan', 'credit_limit', 'payment_terms_days', 'tds_applicable', 'tds_rate',
        'gst_treatment', 'relationship_owner_id', 'rating', 'payment_behaviour',
    ];

    public const CUSTOMER_TYPES = ['Individual', 'Corporate', 'Developer', 'Hotel / Hospitality', 'Retail chain', 'Architect / PMC', 'Government / PSU', 'Institution', 'Other'];
    public const INDUSTRIES = ['Residential', 'Hospitality', 'Corporate office', 'Retail', 'Healthcare', 'Education', 'F&B', 'Real estate', 'Manufacturing', 'Other'];
    public const GST_TREATMENTS = ['registered' => 'Registered (B2B)', 'unregistered' => 'Unregistered (B2C)', 'composition' => 'Composition', 'sez' => 'SEZ', 'overseas' => 'Overseas'];
    public const RATINGS = ['A' => 'A - strategic', 'B' => 'B - good', 'C' => 'C - average', 'D' => 'D - watch'];
    public const PAYMENT_BEHAVIOURS = ['prompt' => 'Pays on time', 'average' => 'Average', 'slow' => 'Slow payer', 'defaulter' => 'Defaulter'];

    protected $casts = ['tds_applicable' => 'boolean', 'credit_limit' => 'decimal:2', 'tds_rate' => 'decimal:2'];

    public function contacts() { return $this->morphMany(Contact::class, 'contactable')->orderByDesc('is_primary')->orderByDesc('is_decision_maker')->orderBy('name'); }
    public function sites() { return $this->hasMany(ClientSite::class)->orderBy('label'); }
    public function relationshipOwner() { return $this->belongsTo(User::class, 'relationship_owner_id'); }
    public function leads() { return $this->hasMany(Lead::class); }
    public function estimates() { return $this->hasMany(Estimate::class); }
    public function quotations() { return $this->hasMany(Quotation::class); }


    public function user()
    {
        return $this->belongsTo(User::class);
    }
    

    // Auto-generate client ID
    protected static function booted()
    {
        static::creating(function ($client) {

            if (!$client->client_id) {

                $last = self::withTrashed()
                    ->orderBy('id', 'desc')
                    ->first();

                $number = 1;

                if ($last && $last->client_id) {
                    $number = (int) substr($last->client_id, 5) + 1;
                }

                $client->client_id = 'CLINT' . str_pad($number, 5, '0', STR_PAD_LEFT);
            }
        });
    }

    public function projects()
    {
        return $this->hasMany(Project::class, 'client_id');
    }


}
