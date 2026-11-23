<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Retail / dealer sale (blueprint §60): quotation -> confirmed -> dispatched (tax invoice, stock out) -> delivered -> installed. */
class RetailOrder extends Model
{
    use BelongsToCompany, Auditable;

    public const STATUSES = ['quotation' => 'Quotation', 'confirmed' => 'Confirmed', 'dispatched' => 'Dispatched', 'delivered' => 'Delivered', 'installed' => 'Installed', 'cancelled' => 'Cancelled'];
    public const TONES = ['quotation' => 'muted', 'confirmed' => 'info', 'dispatched' => 'warn', 'delivered' => 'pos', 'installed' => 'pos', 'cancelled' => 'muted'];
    public const INVOICED = ['dispatched', 'delivered', 'installed'];
    public const CHANNELS = ['counter' => 'Experience centre', 'dealer' => 'Dealer', 'architect' => 'Architect quote'];

    protected $fillable = ['company_id', 'order_no', 'channel', 'status', 'walk_in_id', 'partner_id', 'customer_name', 'customer_phone', 'customer_gstin', 'customer_state', 'delivery_address',
        'salesperson_id', 'warehouse_id', 'order_date', 'mrp_total', 'discount_amount', 'taxable_amount', 'cgst', 'sgst', 'igst', 'grand_total', 'paid_amount', 'returned_amount',
        'on_credit', 'due_date', 'commission_amount', 'cogs', 'invoice_no', 'invoice_date', 'dispatched_on', 'vehicle_no', 'lr_no', 'delivered_on', 'installation_required', 'installed_on', 'notes', 'created_by'];

    protected $casts = ['order_date' => 'date', 'due_date' => 'date', 'invoice_date' => 'date', 'dispatched_on' => 'date', 'delivered_on' => 'date', 'installed_on' => 'date',
        'on_credit' => 'boolean', 'installation_required' => 'boolean'];

    public function items() { return $this->hasMany(RetailOrderItem::class); }
    public function payments() { return $this->hasMany(RetailPayment::class)->orderBy('payment_date'); }
    public function returns() { return $this->hasMany(RetailReturn::class); }
    public function partner() { return $this->belongsTo(Partner::class); }
    public function walkIn() { return $this->belongsTo(WalkIn::class); }
    public function salesperson() { return $this->belongsTo(User::class, 'salesperson_id'); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }

    public function isInvoiced(): bool { return in_array($this->status, self::INVOICED, true); }
    public function balance(): float { return round(max(0, (float) $this->grand_total - (float) $this->paid_amount - (float) $this->returned_amount), 2); }
    public function margin(): ?float { return (float) $this->taxable_amount > 0 && (float) $this->cogs > 0 ? round(((float) $this->taxable_amount - (float) $this->cogs) / (float) $this->taxable_amount * 100, 1) : null; }

    protected static function booted()
    {
        static::creating(function (RetailOrder $o) {
            $o->order_no ??= next_doc_no('retail_orders', 'order_no', 'SO-');
            $o->created_by ??= auth()->id();
        });
    }
}
