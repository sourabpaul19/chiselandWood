<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Subcontractor running-account bill (blueprint §38):
 * claimed -> site verified -> engineer certified -> PM approved -> accounts verified (deductions) -> paid.
 */
class RaBill extends Model
{
    use BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Claimed', 'site_verified' => 'Site verified', 'certified' => 'Engineer certified',
        'pm_approved' => 'PM approved', 'accounts_verified' => 'Ready to pay', 'partially_paid' => 'Part paid', 'paid' => 'Paid', 'rejected' => 'Rejected'];

    /** stage => [next status, label of the action, permission needed] */
    public const FLOW = [
        'submitted' => ['site_verified', 'Verify at site', 'subcontract.edit'],
        'site_verified' => ['certified', 'Certify quantities', 'subcontract.edit'],
        'certified' => ['pm_approved', 'PM approval', 'subcontract.approve'],
        'pm_approved' => ['accounts_verified', 'Accounts verification', 'payables.approve'],
    ];

    protected $fillable = ['company_id', 'ra_no', 'work_order_id', 'sequence', 'period_from', 'period_to', 'gross_amount', 'advance_recovery', 'retention_amount',
        'other_deductions', 'deduction_note', 'gst_amount', 'tds_amount', 'net_payable', 'paid_amount', 'status', 'rejection_reason', 'created_by',
        'verified_by', 'verified_at', 'certified_by', 'certified_at', 'approved_by', 'approved_at', 'accounts_by', 'accounts_at'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'verified_at' => 'datetime', 'certified_at' => 'datetime', 'approved_at' => 'datetime',
        'accounts_at' => 'datetime', 'gross_amount' => 'decimal:2', 'net_payable' => 'decimal:2', 'paid_amount' => 'decimal:2'];

    public function workOrder() { return $this->belongsTo(WorkOrder::class); }
    public function items() { return $this->hasMany(RaBillItem::class); }
    public function payments() { return $this->hasMany(SubcontractPayment::class)->latest('payment_date'); }
    public function photos() { return $this->morphMany(SitePhoto::class, 'photoable'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function verifier() { return $this->belongsTo(User::class, 'verified_by'); }
    public function certifier() { return $this->belongsTo(User::class, 'certified_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function accountant() { return $this->belongsTo(User::class, 'accounts_by'); }

    public function balance(): float { return round((float) $this->net_payable - (float) $this->paid_amount, 2); }
    public function isPayable(): bool { return in_array($this->status, ['accounts_verified', 'partially_paid'], true) && $this->balance() > 0; }

    /**
     * Amounts from the certified quantities and the work order terms:
     * gross = Σ certified × rate; advance recovered pro-rata to gross (until the advance is fully recovered);
     * retention % of gross; GST on gross; TDS on gross; net = gross + GST − advance − retention − TDS − other.
     */
    public function recalc(): void
    {
        $wo = $this->workOrder;
        $gross = 0;
        foreach ($this->items()->get() as $it) {
            $it->update(['amount' => round((float) $it->certified_qty * (float) $it->rate, 2)]);
            $gross += (float) $it->amount;
        }
        // recover only what was actually paid as advance (and not yet recovered)
        $advLeft = max(0, min($wo->advanceAmount(), $wo->advancePaid()) - $wo->advanceRecovered($this->id));
        $adv = min($advLeft, round($gross * (float) $wo->advance_pct / 100, 2));
        $ret = round($gross * (float) $wo->retention_pct / 100, 2);
        $gst = round($gross * (float) $wo->gst_rate / 100, 2);
        $tds = round($gross * (float) $wo->tds_rate / 100, 2);
        $this->update(['gross_amount' => round($gross, 2), 'advance_recovery' => $adv, 'retention_amount' => $ret, 'gst_amount' => $gst, 'tds_amount' => $tds,
            'net_payable' => round($gross + $gst - $adv - $ret - $tds - (float) $this->other_deductions, 2)]);
    }

    public function refreshPaid(): void
    {
        $paid = (float) $this->payments()->sum('amount');
        $this->update(['paid_amount' => round($paid, 2), 'status' => $paid <= 0 ? 'accounts_verified' : ($paid + 0.01 >= (float) $this->net_payable ? 'paid' : 'partially_paid')]);
    }
}
