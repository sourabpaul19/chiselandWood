<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\Partner;
use App\Models\PartnerPayout;
use App\Models\RetailOrder;
use App\Models\RetailPayment;
use App\Models\RetailReturn;
use App\Models\User;
use App\Models\WalkIn;
use App\Notifications\AppNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Retail (blueprint §60-62): POS and dealer orders. quotation -> confirmed (dealer credit check) -> dispatched
 * (tax invoice, FIFO stock out, cost & margin) -> delivered -> installed. Payments, returns, referral commission and payouts
 * all post to the general ledger.
 */
class RetailService
{
    public function __construct(private StockService $stock) {}

    /** Save an order from lines [{inventory_item_id, quantity, discount_pct}]. Dealers get their discount off MRP by default. */
    public function save(array $head, array $lines, ?RetailOrder $o = null): RetailOrder
    {
        $partner = !empty($head['partner_id']) ? Partner::find($head['partner_id']) : null;
        $rows = collect($lines)->filter(fn ($l) => !empty($l['inventory_item_id']) && (float) ($l['quantity'] ?? 0) > 0)->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Add at least one product.']);
        }
        $intra = gst_type_for($head['customer_state'] ?? 'WB') === 'cgst_sgst';

        return DB::transaction(function () use ($head, $rows, $o, $partner, $intra) {
            if ($o) {
                abort_unless(in_array($o->status, ['quotation', 'confirmed'], true), 422, 'A dispatched order cannot be changed - make a return instead.');
                $o->items()->delete();
                $o->update($head);
            } else {
                $o = RetailOrder::create($head + ['status' => 'quotation']);
            }
            $mrp = $disc = $tax = $gst = 0;
            foreach ($rows as $l) {
                $it = InventoryItem::findOrFail($l['inventory_item_id']);
                $q = (float) $l['quantity'];
                $d = isset($l['discount_pct']) && $l['discount_pct'] !== '' ? (float) $l['discount_pct'] : ($partner?->type === 'dealer' ? (float) $partner->discount_pct : 0);
                $d = max(0, min(60, $d));
                $price = (float) $it->selling_price;        // MRP, GST-exclusive
                $rate = round($price * (1 - $d / 100), 2);
                $taxable = round($rate * $q, 2);
                $g = round($taxable * (float) ($it->gst_rate ?: 18) / 100, 2);
                $o->items()->create(['inventory_item_id' => $it->id, 'quantity' => $q, 'mrp' => $price, 'discount_pct' => $d, 'rate' => $rate, 'gst_rate' => $it->gst_rate ?: 18,
                    'taxable' => $taxable, 'gst' => $g, 'total' => round($taxable + $g, 2)]);
                $mrp += $price * $q;
                $disc += ($price - $rate) * $q;
                $tax += $taxable;
                $gst += $g;
            }
            $commission = $partner && in_array($partner->type, ['architect', 'contractor'], true) ? round($tax * (float) $partner->commission_pct / 100, 2) : 0;
            $o->update(['mrp_total' => round($mrp, 2), 'discount_amount' => round($disc, 2), 'taxable_amount' => round($tax, 2), 'cgst' => $intra ? round($gst / 2, 2) : 0,
                'sgst' => $intra ? round($gst - round($gst / 2, 2), 2) : 0, 'igst' => $intra ? 0 : round($gst, 2), 'grand_total' => round($tax + $gst, 2), 'commission_amount' => $commission]);
            if ($o->walk_in_id) {
                $this->walkInStage($o->walkIn, 'quotation');
            }

            return $o->fresh('items');
        });
    }

    public function confirm(RetailOrder $o): void
    {
        abort_unless($o->status === 'quotation', 422, 'Already ' . $o->status . '.');
        if ($o->on_credit) {
            $p = $o->partner;
            abort_unless($p && $p->type === 'dealer' && (float) $p->credit_limit > 0, 422, 'Only dealers with a credit limit can buy on credit.');
            if ((float) $o->grand_total > $p->creditAvailable()) {
                throw ValidationException::withMessages(['credit' => $p->label() . ' has ' . inr($p->creditAvailable()) . ' credit available (limit ' . inr($p->credit_limit) . ', outstanding ' . inr($p->outstanding()) . ') - this order is ' . inr($o->grand_total) . '. Collect payment or ask accounts to raise the limit.']);
            }
        }
        $o->update(['status' => 'confirmed']);   // credit days run from the invoice (dispatch), not from confirmation
        if ($o->walk_in_id) {
            $this->walkInStage($o->walkIn, 'order');
        }
        $o->partner?->user?->notify(new AppNotification('approved', 'Order ' . $o->order_no . ' confirmed', inr($o->grand_total), route('partner.orders')));
    }

    /** Dispatch: tax invoice, stock out FIFO (cost and margin), ledger posting. */
    public function dispatch(RetailOrder $o, array $d): void
    {
        abort_unless($o->status === 'confirmed', 422, 'Confirm the order before dispatch.');
        DB::transaction(function () use ($o, $d) {
            $cogs = 0;
            foreach ($o->items as $it) {
                $rate = $this->stock->consume($it->inventory_item_id, $o->warehouse_id, (float) $it->quantity, 'sale',
                    ['reference_type' => 'retail_order', 'reference_id' => $o->id, 'reference_no' => $o->order_no, 'note' => 'Sale ' . $o->order_no . ' · ' . $o->customer_name]);
                $it->update(['cost_rate' => $rate]);
                $cogs += $rate * (float) $it->quantity;
            }
            $date = Carbon::parse($d['dispatched_on'] ?? today());
            $o->update(['status' => 'dispatched', 'cogs' => round($cogs, 2), 'invoice_no' => $o->invoice_no ?? next_invoice_no('RTL', $date), 'invoice_date' => $date, 'dispatched_on' => $date,
                'vehicle_no' => $d['vehicle_no'] ?? null, 'lr_no' => $d['lr_no'] ?? null,
                'due_date' => $o->on_credit ? $date->copy()->addDays((int) ($o->partner?->credit_days ?: 30)) : $date]);
        });
        $o->partner?->user?->notify(new AppNotification('task', $o->order_no . ' dispatched', ($o->vehicle_no ? 'Vehicle ' . $o->vehicle_no : '') . ($o->lr_no ? ' · LR ' . $o->lr_no : ''), route('partner.orders')));
    }

    public function deliver(RetailOrder $o, Carbon $date): void
    {
        abort_unless($o->status === 'dispatched', 422);
        $o->update(['status' => $o->installation_required ? 'delivered' : 'delivered', 'delivered_on' => $date]);
        if ($o->walk_in_id) {
            $this->walkInStage($o->walkIn, 'delivery');
        }
    }

    public function install(RetailOrder $o, Carbon $date): void
    {
        abort_unless($o->status === 'delivered' && $o->installation_required, 422);
        $o->update(['status' => 'installed', 'installed_on' => $date]);
        if ($o->walk_in_id) {
            $this->walkInStage($o->walkIn, 'installation');
        }
    }

    public function pay(RetailOrder $o, array $d): RetailPayment
    {
        abort_if($o->status === 'cancelled', 422);
        $due = round((float) $o->grand_total - (float) $o->paid_amount - (float) $o->returned_amount, 2);
        if ((float) $d['amount'] > $due + 0.5) {
            throw ValidationException::withMessages(['amount' => 'More than the ' . inr($due) . ' still due.']);
        }

        return DB::transaction(function () use ($o, $d) {
            $p = $o->payments()->create($d + ['created_by' => auth()->id()]);
            $o->update(['paid_amount' => round((float) $o->payments()->sum('amount'), 2)]);
            if ($o->walk_in_id && $o->balance() <= 0.5) {
                $this->walkInStage($o->walkIn, 'payment');
            }

            return $p;
        });
    }

    /** Goods back: stock in at the cost they went out at; refund or credit the customer / dealer. */
    public function return(RetailOrder $o, array $qty, string $settlement, ?string $mode, ?int $bank, string $reason): RetailReturn
    {
        abort_unless($o->isInvoiced(), 422, 'Only dispatched orders can take returns.');

        return DB::transaction(function () use ($o, $qty, $settlement, $mode, $bank, $reason) {
            $lines = [];
            $tax = $gst = 0;
            foreach ($o->items as $it) {
                $q = (float) ($qty[$it->id] ?? 0);
                if ($q <= 0) {
                    continue;
                }
                if ($q > (float) $it->quantity - (float) $it->returned_qty + 0.001) {
                    throw ValidationException::withMessages(['qty' => $it->item->name . ': only ' . ((float) $it->quantity - (float) $it->returned_qty) . ' can come back.']);
                }
                $t = round((float) $it->rate * $q, 2);
                $g = round($t * (float) $it->gst_rate / 100, 2);
                $this->stock->receive($it->inventory_item_id, $o->warehouse_id, $q, (float) ($it->cost_rate ?? $it->item->purchase_price), 'sale_return',
                    ['reference_type' => 'retail_order', 'reference_id' => $o->id, 'reference_no' => $o->order_no, 'note' => 'Return on ' . $o->order_no]);
                $it->increment('returned_qty', $q);
                $lines[] = ['item_id' => $it->inventory_item_id, 'name' => $it->item->name, 'qty' => $q, 'rate' => (float) $it->rate, 'gst_rate' => (float) $it->gst_rate, 'taxable' => $t, 'gst' => $g];
                $tax += $t;
                $gst += $g;
            }
            if (!$lines) {
                throw ValidationException::withMessages(['qty' => 'Enter the quantity coming back.']);
            }
            $total = round($tax + $gst, 2);
            if ($settlement === 'refund' && $total > (float) $o->paid_amount + 0.5) {
                throw ValidationException::withMessages(['settlement' => 'Only ' . inr($o->paid_amount) . ' has been paid - credit the rest to the account instead of refunding.']);
            }
            if ($settlement === 'credit' && $total > $o->balance() + 0.5 && !$o->partner_id) {
                throw ValidationException::withMessages(['settlement' => 'This order is paid - refund the customer instead of crediting.']);
            }
            $r = RetailReturn::create(['retail_order_id' => $o->id, 'return_date' => today(), 'lines' => $lines, 'taxable' => round($tax, 2), 'gst' => round($gst, 2), 'total' => $total,
                'settlement' => $settlement, 'refund_mode' => $settlement === 'refund' ? $mode : null, 'bank_account_id' => $settlement === 'refund' ? $bank : null, 'reason' => $reason]);
            // Returned goods always come off what is owed; a refund also gives the cash back (so a paid order stays settled).
            // Referral commission is re-worked on what was finally kept.
            $kept = max(0, (float) $o->taxable_amount - (float) RetailReturn::where('retail_order_id', $o->id)->sum('taxable'));
            $pct = $o->partner && in_array($o->partner->type, ['architect', 'contractor'], true) ? (float) $o->partner->commission_pct : 0;
            $o->update(['returned_amount' => round((float) $o->returned_amount + $total, 2),
                'paid_amount' => round((float) $o->paid_amount - ($settlement === 'refund' ? $total : 0), 2),
                'commission_amount' => round($kept * $pct / 100, 2)]);

            return $r;
        });
    }

    public function payout(Partner $p, array $d): PartnerPayout
    {
        if ((float) $d['amount'] > $p->commissionDue() + 0.5) {
            throw ValidationException::withMessages(['amount' => 'Only ' . inr($p->commissionDue()) . ' commission is due.']);
        }
        $po = $p->payouts()->create($d + ['created_by' => auth()->id()]);
        $p->user?->notify(new AppNotification('approved', 'Commission paid', inr($d['amount']) . ' · ' . $d['mode'] . ' ' . ($d['reference'] ?? ''), route('partner.dashboard')));

        return $po;
    }

    /** Move a walk-in forward (never backwards). */
    public function walkInStage(?WalkIn $w, string $stage): void
    {
        if (!$w || $w->stage === 'lost') {
            return;
        }
        $keys = array_keys(WalkIn::STAGES);
        if (array_search($stage, $keys, true) > array_search($w->stage, $keys, true)) {
            $w->update(['stage' => $stage]);
        }
    }

    /** Experience-centre numbers for a period (blueprint §61). */
    public function metrics(Carbon $from, Carbon $to): array
    {
        $w = WalkIn::whereBetween('visit_date', [$from->toDateString(), $to->toDateString()])->get();
        $orders = RetailOrder::with('items.item.category')->where('channel', 'counter')->whereIn('status', RetailOrder::INVOICED)->whereBetween('invoice_date', [$from->toDateString(), $to->toDateString()])->get();
        $allSales = RetailOrder::whereIn('status', RetailOrder::INVOICED)->whereBetween('invoice_date', [$from->toDateString(), $to->toDateString()])->get();
        $cats = [];
        foreach ($orders as $o) {
            foreach ($o->items as $i) {
                $c = $i->item?->category?->name ?? 'Other';
                $cats[$c] = ($cats[$c] ?? 0) + (float) $i->taxable;
            }
        }
        arsort($cats);
        $closed = $w->filter(fn ($x) => $x->converted() || $x->stage === 'lost');

        return ['walk_ins' => $w->count(), 'converted' => $w->filter->converted()->count(), 'conversion' => $w->count() ? round($w->filter->converted()->count() / $w->count() * 100, 1) : null,
            'lost' => $w->where('stage', 'lost')->count(), 'avg_ticket' => $orders->count() ? round($orders->avg('grand_total')) : 0, 'sales' => round($allSales->sum('taxable_amount'), 2),
            'margin' => $allSales->sum('taxable_amount') > 0 && $allSales->sum('cogs') > 0 ? round(($allSales->sum('taxable_amount') - $allSales->sum('cogs')) / $allSales->sum('taxable_amount') * 100, 1) : null,
            'by_channel' => $allSales->groupBy('channel')->map(fn ($g) => round($g->sum('taxable_amount'), 2)),
            'categories' => $cats,
            'sources' => $w->groupBy('source')->map(fn ($g) => ['visits' => $g->count(), 'converted' => $g->filter->converted()->count()]),
            'salespeople' => $w->groupBy(fn ($x) => $x->salesperson?->name ?? 'Unassigned')->map(fn ($g, $n) => ['visits' => $g->count(), 'converted' => $g->filter->converted()->count(),
                'sales' => round($orders->filter(fn ($o) => ($o->salesperson?->name ?? 'Unassigned') === $n)->sum('taxable_amount'), 2)]),
            'funnel' => collect(array_keys(WalkIn::STAGES))->reject(fn ($s) => $s === 'lost')->mapWithKeys(fn ($s, $i) => [$s => $w->filter(fn ($x) => $i === 0 || ($x->stage !== 'lost' && $x->stageIndex() >= $i))->count()])];
    }
}
