<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use \App\Models\Concerns\BelongsToCompany, \App\Models\Concerns\Auditable;
    protected $fillable = ['tds_amount', 'bank_account_id', 'reference', 'tds_certificate_received', 'company_id', 
        'invoice_id','amount','payment_method','payment_date', 'receipt_no','service_invoice_id','due_amount'
    ];
    // ✅ ADD THIS
    protected $casts = [
        'payment_date' => 'datetime',
        'created_at'   => 'datetime',
        'updated_at'   => 'datetime',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
    public function serviceInvoice()
    {
        return $this->belongsTo(ServiceInvoice::class);
    }

    public function bank() { return $this->belongsTo(Account::class, 'bank_account_id'); }
    public function totalSettled(): float { return round((float) $this->amount + (float) $this->tds_amount, 2); }
}
