<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Running-account bill raised on the client: work done this period, less advance recovery and retention. */
class ClientRaBill extends Model
{
    use BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'With client', 'certified' => 'Certified by client', 'disputed' => 'Disputed',
        'invoiced' => 'Invoiced', 'partially_paid' => 'Part paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];
    public const TONES = ['draft' => 'muted', 'submitted' => 'warn', 'certified' => 'info', 'disputed' => 'neg', 'invoiced' => 'info', 'partially_paid' => 'info', 'paid' => 'pos', 'cancelled' => 'muted'];

    protected $fillable = ['company_id', 'ra_no', 'contract_id', 'project_id', 'client_id', 'sequence', 'period_from', 'period_to', 'is_final', 'previous_gross', 'gross_amount',
        'advance_recovery', 'retention_amount', 'other_deductions', 'deduction_note', 'gst_rate', 'gst_amount', 'tds_rate', 'tds_amount', 'net_receivable', 'status',
        'submitted_by', 'submitted_at', 'certified_by', 'certified_at', 'certified_via', 'client_comment', 'service_invoice_id', 'created_by'];

    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'submitted_at' => 'datetime', 'certified_at' => 'datetime', 'is_final' => 'boolean'];

    public function contract() { return $this->belongsTo(Contract::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function client() { return $this->belongsTo(Client::class); }
    public function items() { return $this->hasMany(ClientRaBillItem::class)->orderBy('sort'); }
    public function invoice() { return $this->belongsTo(ServiceInvoice::class, 'service_invoice_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function submitter() { return $this->belongsTo(User::class, 'submitted_by'); }
    public function certifier() { return $this->belongsTo(User::class, 'certified_by'); }

    public function isEditable(): bool { return in_array($this->status, ['draft', 'disputed'], true); }
    public function cumulativeGross(): float { return round((float) $this->previous_gross + (float) $this->gross_amount, 2); }

    /** Follow the tax invoice's payment status. */
    public function syncFromInvoice(): void
    {
        $inv = $this->invoice()->first();
        if (!$inv || !in_array($this->status, ['invoiced', 'partially_paid', 'paid'], true)) {
            return;
        }
        $this->update(['status' => ['paid' => 'paid', 'partial' => 'partially_paid'][$inv->payment_status] ?? 'invoiced']);
    }
}
