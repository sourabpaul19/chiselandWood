<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Material indent / purchase requisition (blueprint §27-28). */
class MaterialIndent extends Model
{
    use SoftDeletes, BelongsToCompany, Auditable;

    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Rejected',
        'partially_ordered' => 'Partly ordered', 'ordered' => 'Ordered', 'closed' => 'Closed', 'cancelled' => 'Cancelled'];

    protected $fillable = ['company_id', 'indent_no', 'project_id', 'wbs_id', 'warehouse_id', 'required_by', 'priority', 'notes', 'over_budget_reason',
        'has_over_budget', 'estimated_value', 'status', 'requested_by'];

    protected $casts = ['required_by' => 'date', 'has_over_budget' => 'boolean', 'estimated_value' => 'decimal:2'];

    public function items() { return $this->hasMany(MaterialIndentItem::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function rfqs() { return $this->hasMany(Rfq::class, 'indent_id'); }
    public function purchaseOrders() { return $this->hasMany(PurchaseOrder::class, 'indent_id'); }

    public function isEditable(): bool { return in_array($this->status, ['draft', 'rejected'], true); }

    /** Order status from the item ordered quantities. */
    public function refreshOrderStatus(): void
    {
        if (!in_array($this->status, ['approved', 'partially_ordered', 'ordered'], true)) {
            return;
        }
        $items = $this->items()->get();
        $open = $items->filter(fn ($i) => $i->balanceToOrder() > 0.0001)->count();
        $any = $items->filter(fn ($i) => (float) $i->ordered_qty > 0)->count();
        $this->update(['status' => $open === 0 ? 'ordered' : ($any ? 'partially_ordered' : 'approved')]);
    }

    protected static function booted()
    {
        static::creating(function (MaterialIndent $i) {
            if (!$i->indent_no) {
                $last = static::withTrashed()->withoutGlobalScope('company')->max('id') ?? 0;
                $i->indent_no = 'IND-' . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
            }
            $i->requested_by ??= auth()->id();
        });
    }
}
