<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceInvoice extends Model
{
    use \App\Models\Concerns\BelongsToCompany, \App\Models\Concerns\Auditable;
    protected $fillable = ['project_id', 'company_id', 'due_date', 'advance_adjusted', 'retention_held', 'due_amount', 'finalized_at', 'irn', 'ack_no', 'ack_date', 'einvoice_status', 'einvoice_by', 
        'invoice_no','client_id','invoice_date',
        'subtotal','taxable_amount',
        'cgst','sgst','igst',
        'discount','grand_total',
        'gst_type','payment_status','status','is_final'
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function items()
    {
        return $this->hasMany(ServiceInvoiceItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
    // ================= SERVICE INVOICE PAYMENT STATUS =================
    protected $casts = ['due_date' => 'date', 'ack_date' => 'datetime', 'finalized_at' => 'datetime'];

    /** Received in the bank + TDS the client deducted. */
    public function settled(): float
    {
        // uses withSum() totals when the list query preloaded them (Phase 8: avoids two queries per invoice on dashboards)
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return round((float) $this->payments_sum_amount + (float) $this->payments_sum_tds_amount, 2);
        }

        return round((float) $this->payments()->sum('amount') + (float) $this->payments()->sum('tds_amount'), 2);
    }

    /** What the client still owes now: retention is not due until it is released. */
    public function balanceDue(): float
    {
        return round(max(0, (float) $this->grand_total - (float) $this->advance_adjusted - (float) $this->retention_held - $this->settled()), 2);
    }

    public function recalcInvoiceStatus()
    {
        $received = $this->settled();   // only money / TDS actually received makes an invoice "part paid"
        $due = $this->grand_total - $received - (float) $this->advance_adjusted - (float) $this->retention_held;

        try {
            $this->recalcStatusFor($due, $received);
        } finally {
            $this->raBill()->first()?->syncFromInvoice();
        }
    }

    private function recalcStatusFor(float $due, float $paymentTotal): void
    {
        if ($due <= 0.009) {
            $this->update([
                'payment_status' => 'paid',
                'due_amount'     => 0,
            ]);
        } elseif ($paymentTotal > 0) {
            $this->update([
                'payment_status' => 'partial',
                'due_amount'     => $due,
            ]);
        } else {
            $this->update([
                'payment_status' => 'unpaid',
                'due_amount'     => max(0, $due),
            ]);
        }
    }

    public function project() { return $this->belongsTo(Project::class); }
    public function raBill() { return $this->hasOne(ClientRaBill::class, 'service_invoice_id'); }
}
