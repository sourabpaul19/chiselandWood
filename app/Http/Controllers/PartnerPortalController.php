<?php

namespace App\Http\Controllers;

use App\Models\CatalogueSave;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\Partner;
use App\Models\PartnerRequest;
use App\Models\RetailOrder;
use App\Models\Scheme;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\RetailService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Dealer / architect / contractor portal (blueprint §62-63).
 * Dealers: catalogue at their price with stock, cart → order (staff confirm against credit), dispatch tracking, invoices, scheme.
 * Architects & contractors: catalogue with specs, saved list / BOQ, quotation / sample / design-help requests, referred sales and commission.
 */
class PartnerPortalController extends Controller
{
    private function partner(): Partner
    {
        $p = Partner::withoutGlobalScope('company')->where('user_id', auth()->id())->first();
        abort_unless($p && $p->status === 'active', 403, 'Your partner account is not active. Please contact the office.');

        return $p;
    }

    public function dashboard()
    {
        $p = $this->partner();
        $orders = RetailOrder::withoutGlobalScope('company')->where('partner_id', $p->id)->latest('id')->get();
        $schemes = Scheme::where('partner_type', $p->type)->where('is_active', true)->whereDate('ends_on', '>=', today()->subDays(30))->orderBy('ends_on')->get()
            ->map(fn ($s) => ['s' => $s, 'achieved' => $s->achieved($p), 'pct' => min(100, round($s->achieved($p) / max(1, (float) $s->target_value) * 100))]);

        return view('partner.dashboard', ['p' => $p, 'orders' => $orders, 'schemes' => $schemes, 'outstanding' => $p->outstanding(), 'available' => $p->creditAvailable(),
            'earned' => $p->commissionEarned(), 'due' => $p->commissionDue(), 'payouts' => $p->payouts()->take(8)->get(),
            'requests' => $p->requests()->take(5)->get(), 'listCount' => CatalogueSave::where('user_id', auth()->id())->count(),
            'overdue' => $orders->filter(fn ($o) => $o->balance() > 0.5 && $o->due_date && $o->due_date->isPast())]);
    }

    public function catalogue(Request $r)
    {
        $p = $this->partner();
        $items = InventoryItem::with(['category', 'unit'])->where('status', 'active')->where('is_catalogue', true)
            ->when($r->filled('category'), fn ($q) => $q->where('inventory_category_id', $r->category))
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $r->q . '%')->orWhere('sku', $r->q)))->orderBy('name')->get();

        return view('partner.catalogue', ['p' => $p, 'items' => $items, 'categories' => InventoryCategory::whereIn('id', InventoryItem::where('is_catalogue', true)->pluck('inventory_category_id'))->orderBy('name')->get(),
            'saved' => CatalogueSave::where('user_id', auth()->id())->pluck('quantity', 'inventory_item_id')]);
    }

    public function spec(InventoryItem $item)
    {
        abort_unless($item->is_catalogue, 404);
        $this->partner();
        if ($item->spec_path && Storage::disk('local')->exists($item->spec_path)) {
            return Storage::disk('local')->download($item->spec_path, $item->sku . '-spec.' . pathinfo($item->spec_path, PATHINFO_EXTENSION));
        }

        return view('partner.spec', ['i' => $item->load(['category', 'unit'])]);    // printable spec sheet
    }

    /* ------------- saved list: the dealer's cart / the architect's BOQ ------------- */

    public function save(Request $r)
    {
        $this->partner();
        $d = $r->validate(['inventory_item_id' => 'required|exists:inventory_items,id', 'quantity' => 'nullable|numeric|min:0']);
        $q = (float) ($d['quantity'] ?? 1);
        $q > 0 ? CatalogueSave::updateOrCreate(['user_id' => auth()->id(), 'inventory_item_id' => $d['inventory_item_id']], ['quantity' => $q])
            : CatalogueSave::where('user_id', auth()->id())->where('inventory_item_id', $d['inventory_item_id'])->delete();

        return back()->with('success', $q > 0 ? 'Saved to your list.' : 'Removed from your list.');
    }

    public function list()
    {
        $p = $this->partner();
        $lines = CatalogueSave::with('item.unit')->where('user_id', auth()->id())->get()->filter(fn ($l) => $l->item);
        $disc = $p->type === 'dealer' ? (float) $p->discount_pct : 0;
        $rows = $lines->map(function ($l) use ($disc) {
            $rate = round((float) $l->item->selling_price * (1 - $disc / 100), 2);
            $taxable = round($rate * (float) $l->quantity, 2);

            return ['l' => $l, 'rate' => $rate, 'taxable' => $taxable, 'gst' => round($taxable * (float) ($l->item->gst_rate ?: 18) / 100, 2)];
        });

        return view('partner.list', ['p' => $p, 'rows' => $rows, 'available' => $p->type === 'dealer' ? $p->creditAvailable() : null]);
    }

    public function updateList(Request $r)
    {
        $this->partner();
        $d = $r->validate(['qty' => 'required|array', 'qty.*' => 'nullable|numeric|min:0']);
        foreach ($d['qty'] as $itemId => $q) {
            (float) $q > 0 ? CatalogueSave::where('user_id', auth()->id())->where('inventory_item_id', $itemId)->update(['quantity' => (float) $q])
                : CatalogueSave::where('user_id', auth()->id())->where('inventory_item_id', $itemId)->delete();
        }

        return back()->with('success', 'List updated.');
    }

    /** Dealer: turn the cart into an order. It waits for the office to confirm it against the credit limit. */
    public function placeOrder(Request $r, RetailService $svc)
    {
        $p = $this->partner();
        abort_unless($p->type === 'dealer', 403);
        $d = $r->validate(['delivery_address' => 'nullable|string|max:500', 'notes' => 'nullable|string|max:1000']);
        $lines = CatalogueSave::where('user_id', auth()->id())->get();
        abort_if($lines->isEmpty(), 422, 'Your cart is empty.');
        $o = $svc->save(['channel' => 'dealer', 'partner_id' => $p->id, 'customer_name' => $p->firm ?: $p->name, 'customer_phone' => $p->phone, 'customer_gstin' => $p->gstin,
            'customer_state' => $p->state ?: 'WB', 'delivery_address' => $d['delivery_address'] ?: $p->address, 'warehouse_id' => $this->bestStore($lines),
            'order_date' => today(), 'on_credit' => true, 'notes' => trim('Placed on the dealer portal. ' . ($d['notes'] ?? '')), 'company_id' => $p->company_id],
            $lines->map(fn ($l) => ['inventory_item_id' => $l->inventory_item_id, 'quantity' => $l->quantity])->all());
        CatalogueSave::where('user_id', auth()->id())->delete();
        $this->tellOffice('New dealer order ' . $o->order_no, $p->label() . ' · ' . inr($o->grand_total), route('admin.retail.orders.show', $o));

        return redirect()->route('partner.orders')->with('success', 'Order ' . $o->order_no . ' for ' . inr($o->grand_total) . ' sent. We will confirm it shortly'
            . ($o->grand_total > $p->creditAvailable() ? ' - note it is above your available credit of ' . inr($p->creditAvailable()) . ', so a payment may be needed first.' : '.'));
    }

    public function orders()
    {
        $p = $this->partner();

        return view('partner.orders', ['p' => $p, 'orders' => RetailOrder::withoutGlobalScope('company')->with('items.item')->where('partner_id', $p->id)->latest('id')->get()]);
    }

    public function invoice(int $order)
    {
        $o = RetailOrder::withoutGlobalScope('company')->with(['items.item', 'partner'])->findOrFail($order);
        abort_unless($o->partner_id === $this->partner()->id && $o->invoice_no, 404);

        return view('admin.retail.invoice', ['o' => $o]);
    }

    /* ------------- requests: quotation / samples / design help ------------- */

    public function requests()
    {
        $p = $this->partner();

        return view('partner.requests', ['p' => $p, 'requests' => $p->requests()->with('order')->get(),
            'listCount' => CatalogueSave::where('user_id', auth()->id())->count(), 'walkIns' => $p->walkIns()->with('order')->latest('visit_date')->get()]);
    }

    public function storeRequest(Request $r)
    {
        $p = $this->partner();
        $d = $r->validate(['type' => 'required|in:quotation,sample,design_help', 'project_name' => 'nullable|string|max:255', 'client_name' => 'nullable|string|max:255',
            'details' => 'required_unless:type,quotation|nullable|string|max:2000', 'from_list' => 'nullable|boolean'], ['details.required_unless' => 'Tell us what you need.']);
        $items = null;
        if ($r->boolean('from_list') || $d['type'] === 'quotation') {
            $items = CatalogueSave::with('item')->where('user_id', auth()->id())->get()->filter(fn ($l) => $l->item)
                ->map(fn ($l) => ['item_id' => $l->inventory_item_id, 'sku' => $l->item->sku, 'name' => $l->item->name, 'qty' => (float) $l->quantity])->values()->all();
            abort_if($d['type'] === 'quotation' && !$items, 422, 'Add products to your BOQ first - the quotation is priced from it.');
        }
        $req = PartnerRequest::create($d + ['partner_id' => $p->id, 'items' => $items, 'status' => 'open']);
        $this->tellOffice('Partner request ' . $req->request_no, $p->label() . ' · ' . PartnerRequest::TYPES[$req->type], route('admin.partners.index') . '#requests');

        return back()->with('success', $req->request_no . ' sent - we will get back to you.');
    }

    /** The store (central warehouse or experience centre) that can fill most of the cart; the office can still change it before dispatch. */
    private function bestStore($lines): int
    {
        $default = StockService::defaultWarehouseId();
        $stores = \App\Models\Warehouse::where('status', 'active')->whereIn('type', ['warehouse', 'experience_centre'])->pluck('id');
        $stock = \App\Models\WarehouseStock::whereIn('warehouse_id', $stores)->whereIn('inventory_item_id', $lines->pluck('inventory_item_id'))->get()->groupBy('warehouse_id');

        return (int) $stores->sortByDesc(fn ($w) => [$lines->filter(fn ($l) => (float) optional(($stock[$w] ?? collect())->firstWhere('inventory_item_id', $l->inventory_item_id))->quantity >= (float) $l->quantity)->count(), $w === $default ? 1 : 0])->first();
    }

    private function tellOffice(string $title, string $body, string $url): void
    {
        User::where('role', 'admin')->where('status', 'active')->get()->filter(fn ($u) => $u->hasPermission('partners.edit') || $u->hasPermission('retail.edit'))
            ->each(fn ($u) => $u->notify(new AppNotification('task', $title, $body, $url)));
    }
}
