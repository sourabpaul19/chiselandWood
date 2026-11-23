<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Dealer, architect or contractor (blueprint §60-63). Dealers buy at a discount on credit; architects and contractors earn referral commission. */
class Partner extends Model
{
    use BelongsToCompany, Auditable;

    public const TYPES = ['dealer' => 'Dealer', 'architect' => 'Architect', 'contractor' => 'Contractor'];
    public const PREFIX = ['dealer' => 'DLR', 'architect' => 'ARC', 'contractor' => 'CTR'];

    protected $fillable = ['company_id', 'partner_code', 'type', 'name', 'firm', 'phone', 'email', 'gstin', 'state', 'city', 'address', 'user_id', 'discount_pct', 'commission_pct',
        'credit_limit', 'credit_days', 'status', 'notes'];

    public function user() { return $this->belongsTo(User::class); }
    public function orders() { return $this->hasMany(RetailOrder::class); }
    public function payouts() { return $this->hasMany(PartnerPayout::class)->latest('payout_date'); }
    public function requests() { return $this->hasMany(PartnerRequest::class)->latest('id'); }
    public function walkIns() { return $this->hasMany(WalkIn::class); }

    public function label(): string { return ($this->firm ?: $this->name) . ' (' . $this->partner_code . ')'; }

    /** What a dealer owes now: invoiced orders less payments and credited returns. */
    public function outstanding(): float
    {
        return round((float) $this->orders()->whereIn('status', RetailOrder::INVOICED)->get()->sum(fn ($o) => $o->balance()), 2);
    }

    public function creditAvailable(): float { return round(max(0, (float) $this->credit_limit - $this->outstanding()), 2); }

    /** Commission earned (on delivered orders) less paid out. */
    public function commissionEarned(): float
    {
        return round((float) RetailOrder::where('partner_id', $this->id)->whereIn('status', RetailOrder::INVOICED)->sum('commission_amount'), 2);
    }

    public function commissionDue(): float { return round($this->commissionEarned() - (float) $this->payouts()->sum('amount'), 2); }

    public static function forUser(?User $u): ?self { return $u ? self::where('user_id', $u->id)->first() : null; }

    protected static function booted()
    {
        static::creating(function (Partner $p) {
            $p->partner_code ??= self::PREFIX[$p->type] . '-' . str_pad((string) ((static::withoutGlobalScope('company')->where('type', $p->type)->count()) + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
