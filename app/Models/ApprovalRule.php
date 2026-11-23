<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class ApprovalRule extends Model
{
    use Auditable;

    public const DOCUMENT_TYPES = ['purchase_order' => 'Purchase order', 'expense' => 'Expense', 'estimate' => 'Estimate', 'variation' => 'Variation', 'indent' => 'Material indent', 'vendor_bill' => 'Vendor bill', 'work_order' => 'Work order'];

    protected $fillable = ['document_type', 'name', 'company_id', 'min_amount', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'min_amount' => 'decimal:2'];

    public function steps() { return $this->hasMany(ApprovalRuleStep::class)->orderBy('sequence'); }
    public function company() { return $this->belongsTo(Company::class); }
}
