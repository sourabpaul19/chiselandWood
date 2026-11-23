<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

class JournalEntry extends Model
{
    use BelongsToCompany;

    public const TYPES = ['sales' => 'Sales', 'receipt' => 'Receipt', 'purchase' => 'Purchase', 'payment' => 'Payment', 'journal' => 'Journal', 'contra' => 'Contra',
        'expense' => 'Expense', 'credit_note' => 'Credit note', 'subcontract' => 'Subcontract bill'];

    protected $fillable = ['company_id', 'voucher_no', 'voucher_type', 'entry_date', 'source_type', 'source_id', 'project_id', 'narration', 'amount', 'is_manual', 'created_by'];

    protected $casts = ['entry_date' => 'date', 'is_manual' => 'boolean', 'amount' => 'decimal:2'];

    public function lines() { return $this->hasMany(JournalLine::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    /** Where the source document can be opened. */
    public function sourceUrl(): ?string
    {
        $r = fn ($name, $id) => Route::has($name) ? route($name, $id) : null;

        return match ($this->source_type) {
            ServiceInvoice::class => $r('admin.service-invoices.show', $this->source_id),
            Invoice::class => $r('admin.invoices.show', $this->source_id),
            RaBill::class => $r('admin.ra-bills.show', $this->source_id),
            VendorBill::class => $r('admin.vendor-bills.show', $this->source_id),
            ClientRaBill::class => $r('admin.client-ra-bills.show', $this->source_id),
            Payment::class => ($p = Payment::find($this->source_id)) ? ($p->service_invoice_id ? $r('admin.service-invoices.show', $p->service_invoice_id) : $r('admin.invoices.show', $p->invoice_id)) : null,
            SubcontractPayment::class => ($p = SubcontractPayment::find($this->source_id)) ? ($p->ra_bill_id ? $r('admin.ra-bills.show', $p->ra_bill_id) : $r('admin.work-orders.show', $p->work_order_id)) : null,
            default => null,
        };
    }
}
