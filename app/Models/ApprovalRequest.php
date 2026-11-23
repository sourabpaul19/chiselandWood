<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalRequest extends Model
{
    protected $fillable = ['document_type', 'document_id', 'title', 'amount', 'company_id', 'approval_rule_id', 'steps',
        'current_step', 'status', 'requested_by', 'decided_at'];

    protected $casts = ['steps' => 'array', 'amount' => 'decimal:2', 'decided_at' => 'datetime'];

    public function actions() { return $this->hasMany(ApprovalAction::class)->orderBy('id'); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function company() { return $this->belongsTo(Company::class); }
    public function rule() { return $this->belongsTo(ApprovalRule::class, 'approval_rule_id'); }

    public function currentStep(): ?array
    {
        foreach ($this->steps ?? [] as $s) {
            if ((int) $s['sequence'] === (int) $this->current_step) {
                return $s;
            }
        }

        return null;
    }

    public function document()
    {
        return match ($this->document_type) {
            'purchase_order' => PurchaseOrder::find($this->document_id),
            'expense' => Expense::find($this->document_id),
            'estimate' => EstimateVersion::with('estimate')->find($this->document_id),
            'variation' => Variation::with(['contract', 'project'])->find($this->document_id),
            'indent' => MaterialIndent::with(['project', 'items'])->find($this->document_id),
            'work_order' => WorkOrder::with(['project', 'vendor.user', 'items'])->find($this->document_id),
            'vendor_bill' => VendorBill::with(['vendor.user', 'purchaseOrder'])->find($this->document_id),
            default => null,
        };
    }

    public function documentUrl(): ?string
    {
        return match ($this->document_type) {
            'purchase_order' => route('admin.purchase-orders.show', $this->document_id),
            'expense' => route('admin.expenses.edit', $this->document_id),
            'estimate' => (($v = EstimateVersion::find($this->document_id)) ? route('admin.estimates.show', [$v->estimate_id, 'v' => $v->version_no]) : null),
            'variation' => route('admin.variations.show', $this->document_id),
            'indent' => route('admin.indents.show', $this->document_id),
            'work_order' => route('admin.work-orders.show', $this->document_id),
            'vendor_bill' => route('admin.vendor-bills.show', $this->document_id),
            default => null,
        };
    }

    public function typeLabel(): string
    {
        return ApprovalRule::DOCUMENT_TYPES[$this->document_type] ?? ucfirst(str_replace('_', ' ', $this->document_type));
    }
}
