<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** One line of a project's billing schedule. */
class BillingMilestone extends Model
{
    use Auditable;

    protected $fillable = ['is_advance', 'contract_id', 'project_id', 'sequence', 'milestone', 'percent', 'amount', 'due_date', 'status', 'invoice_type', 'invoice_id', 'notes'];

    protected $casts = ['due_date' => 'date', 'amount' => 'decimal:2', 'percent' => 'decimal:2'];

    public function contract() { return $this->belongsTo(Contract::class); }
    public function project() { return $this->belongsTo(Project::class); }

    public function invoice()
    {
        if (!$this->invoice_id) {
            return null;
        }

        return $this->invoice_type === 'product' ? Invoice::find($this->invoice_id) : ServiceInvoice::find($this->invoice_id);
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['planned', 'due'], true) && $this->due_date && $this->due_date->isPast();
    }

    public function amountWithGst(): float
    {
        return (float) $this->amount * (1 + (float) ($this->contract?->gst_rate ?? 18) / 100);
    }
}
