<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SubcontractPayment extends Model
{
    use Auditable;

    protected $fillable = ['work_order_id', 'bank_account_id', 'ra_bill_id', 'payment_date', 'amount', 'mode', 'reference', 'created_by'];
    protected $casts = ['payment_date' => 'date'];
    public function bill() { return $this->belongsTo(RaBill::class, 'ra_bill_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function workOrder() { return $this->belongsTo(WorkOrder::class); }
    public function bank() { return $this->belongsTo(Account::class, 'bank_account_id'); }
}
