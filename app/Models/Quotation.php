<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Quotation built from an approved estimate version (blueprint §18). */
class Quotation extends Model
{
    use SoftDeletes, BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'expired' => 'Expired'];

    protected $fillable = ['company_id', 'quotation_no', 'estimate_id', 'estimate_version_id', 'lead_id', 'client_id', 'to_name', 'to_company',
        'to_address', 'to_state', 'to_gstin', 'subject', 'quotation_date', 'valid_until', 'cover_letter', 'scope', 'exclusions', 'assumptions',
        'timeline', 'payment_schedule', 'warranty', 'variation_terms', 'terms', 'show_rates', 'discount_amount', 'subtotal', 'gst_rate', 'gst_type',
        'cgst', 'sgst', 'igst', 'grand_total', 'status', 'sent_at', 'responded_at', 'response_note', 'created_by'];

    protected $casts = ['quotation_date' => 'date', 'valid_until' => 'date', 'sent_at' => 'datetime', 'responded_at' => 'datetime',
        'payment_schedule' => 'array', 'show_rates' => 'boolean', 'subtotal' => 'decimal:2', 'grand_total' => 'decimal:2',
        'discount_amount' => 'decimal:2', 'cgst' => 'decimal:2', 'sgst' => 'decimal:2', 'igst' => 'decimal:2', 'gst_rate' => 'decimal:2'];

    public function estimate() { return $this->belongsTo(Estimate::class); }
    public function version() { return $this->belongsTo(EstimateVersion::class, 'estimate_version_id'); }
    public function lead() { return $this->belongsTo(Lead::class); }
    public function client() { return $this->belongsTo(Client::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function isExpired(): bool
    {
        return in_array($this->status, ['draft', 'sent'], true) && $this->valid_until && $this->valid_until->endOfDay()->isPast();
    }

    /** Work out tax and totals from the version's selling value, the discount and the party's state. */
    public function recalculate(): void
    {
        $sub = max(0, (float) $this->version->selling_value - (float) $this->discount_amount);
        $tax = round($sub * (float) $this->gst_rate / 100, 2);
        $this->gst_type = gst_type_for($this->to_state ?: setting('company_state', 'WB'));
        $this->subtotal = round($sub, 2);
        [$this->cgst, $this->sgst, $this->igst] = $this->gst_type === 'cgst_sgst' ? [round($tax / 2, 2), round($tax / 2, 2), 0] : [0, 0, $tax];
        $this->grand_total = round($sub + $tax, 2);
    }

    protected static function booted()
    {
        static::creating(function (Quotation $q) {
            if (!$q->quotation_no) {
                $prefix = 'QT-' . now()->format('ym') . '-';
                $last = static::withTrashed()->withoutGlobalScope('company')->where('quotation_no', 'like', $prefix . '%')->max('quotation_no');
                $q->quotation_no = $prefix . str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
            }
            $q->created_by ??= auth()->id();
        });
    }
}
