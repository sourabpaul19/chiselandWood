<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\InventoryItem;
use App\Models\Partner;
use App\Models\RetailOrder;
use App\Models\User;
use App\Models\WalkIn;
use App\Models\Warehouse;
use App\Services\RetailService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Experience centre & retail (blueprint §60-61): walk-in funnel, POS, orders, delivery, installation, returns. */
class RetailController extends Controller
{
    public function __construct(private RetailService $svc) {}

    public function dashboard(Request $r)
    {
        $from = $r->filled('from') ? Carbon::parse($r->from) : today()->startOfMonth()->subMonths(2);
        $to = $r->filled('to') ? Carbon::parse($r->to) : today();

        return view('admin.retail.dashboard', ['m' => $this->svc->metrics($from, $to), 'from' => $from, 'to' => $to,
            'followUps' => WalkIn::with('salesperson')->whereNotIn('stage', ['lost', 'feedback', 'installation', 'delivery', 'payment'])->whereNotNull('next_follow_up')
                ->whereDate('next_follow_up', '<=', today()->addDays(2))->orderBy('next_follow_up')->get(),
            'toDispatch' => RetailOrder::where('status', 'confirmed')->orderBy('order_date')->get()]);
    }

    /* ---------------- walk-ins ---------------- */

    public function walkIns(Request $r)
    {
        $q = WalkIn::with(['salesperson', 'partner', 'order'])->when($r->filled('stage'), fn ($w) => $w->where('stage', $r->stage), fn ($w) => $w->whereNotIn('stage', ['lost', 'feedback']))
            ->latest('visit_date')->latest('id');

        return view('admin.retail.walk-ins', ['walkIns' => $q->get(), 'counts' => WalkIn::selectRaw('stage, COUNT(*) n')->groupBy('stage')->pluck('n', 'stage'),
            'sales' => User::where('status', 'active')->where('role', 'admin')->get()->filter(fn ($u) => $u->hasPermission('retail.create'))->values(),
            'partners' => Partner::where('status', 'active')->where('type', '!=', 'dealer')->orderBy('name')->get(),
            'categories' => \App\Models\InventoryCategory::orderBy('name')->pluck('name')]);
    }

    public function storeWalkIn(Request $r)
    {
        $d = $this->walkInData($r);
        $w = WalkIn::create($d + ['stage' => !empty($d['requirement']) ? 'requirement' : 'visited']);

        return redirect()->route('admin.retail.walk-ins')->with('success', $w->visit_no . ' · ' . $w->name . ' added.');
    }

    public function updateWalkIn(Request $r, WalkIn $walkIn)
    {
        $d = $r->validate(['stage' => ['nullable', Rule::in(array_keys(WalkIn::STAGES))], 'lost_reason' => 'nullable|required_if:stage,lost|string|max:255', 'next_follow_up' => 'nullable|date',
            'requirement' => 'nullable|string|max:2000', 'feedback_rating' => 'nullable|integer|min:1|max:5', 'feedback_comment' => 'nullable|string|max:1000'],
            ['lost_reason.required_if' => 'Say why it was lost.']);
        $walkIn->update(array_filter($d, fn ($v) => $v !== null) + (!empty($d['feedback_rating']) ? ['stage' => 'feedback'] : []));

        return back()->with('success', $walkIn->visit_no . ' updated.');
    }

    private function walkInData(Request $r): array
    {
        return $r->validate(['visit_date' => 'required|date|before_or_equal:today', 'name' => 'required|string|max:255', 'phone' => 'nullable|string|max:20', 'email' => 'nullable|email',
            'city' => 'nullable|string|max:60', 'source' => ['required', Rule::in(array_keys(WalkIn::SOURCES))], 'referral_name' => 'nullable|string|max:255',
            'partner_id' => 'nullable|exists:partners,id', 'salesperson_id' => 'nullable|exists:users,id', 'categories' => 'nullable|array', 'budget' => 'nullable|numeric|min:0',
            'requirement' => 'nullable|string|max:2000', 'next_follow_up' => 'nullable|date']);
    }

    /* ---------------- POS / orders ---------------- */

    public function orders(Request $r)
    {
        $q = RetailOrder::with(['partner', 'salesperson'])->when($r->filled('status'), fn ($w) => $w->where('status', $r->status))
            ->when($r->filled('channel'), fn ($w) => $w->where('channel', $r->channel))->latest('id');

        return view('admin.retail.orders', ['orders' => $q->paginate(25)->withQueryString(), 'counts' => RetailOrder::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status')]);
    }

    public function pos(Request $r, ?RetailOrder $order = null)
    {
        $walk = $r->filled('walk_in') ? WalkIn::find($r->walk_in) : null;

        return view('admin.retail.pos', ['order' => $order?->load('items'), 'walk' => $walk,
            'items' => InventoryItem::with('category')->where('status', 'active')->where('is_catalogue', true)->orderBy('name')->get(),
            'partners' => Partner::where('status', 'active')->orderBy('type')->orderBy('name')->get(),
            'warehouses' => Warehouse::where('status', 'active')->whereIn('type', ['experience_centre', 'warehouse'])->orderByDesc('type')->get(),
            'sales' => User::where('status', 'active')->where('role', 'admin')->get()->filter(fn ($u) => $u->hasPermission('retail.create'))->values()]);
    }

    public function saveOrder(Request $r, ?RetailOrder $order = null)
    {
        $d = $r->validate(['channel' => 'required|in:counter,dealer,architect', 'partner_id' => 'nullable|required_if:channel,dealer|exists:partners,id', 'walk_in_id' => 'nullable|exists:walk_ins,id',
            'customer_name' => 'required|string|max:255', 'customer_phone' => 'nullable|string|max:20', 'customer_gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'customer_state' => 'required|string|max:40', 'delivery_address' => 'nullable|string|max:500', 'salesperson_id' => 'nullable|exists:users,id', 'warehouse_id' => 'required|exists:warehouses,id',
            'order_date' => 'required|date|before_or_equal:today', 'on_credit' => 'nullable|boolean', 'installation_required' => 'nullable|boolean', 'notes' => 'nullable|string|max:1000',
            'lines' => 'required|array', 'lines.*.inventory_item_id' => 'nullable|exists:inventory_items,id', 'lines.*.quantity' => 'nullable|numeric|min:0', 'lines.*.discount_pct' => 'nullable|numeric|min:0|max:60'],
            ['partner_id.required_if' => 'Pick the dealer.', 'customer_gstin.regex' => 'That GSTIN does not look right.']);
        $head = collect($d)->except(['lines'])->all() + ['on_credit' => $r->boolean('on_credit'), 'installation_required' => $r->boolean('installation_required')];
        // save + confirm together: if confirming fails (e.g. dealer credit limit) nothing is kept and the form comes back as it was
        $o = \Illuminate\Support\Facades\DB::transaction(function () use ($head, $d, $order, $r) {
            $o = $this->svc->save($head, $d['lines'], $order);
            if ($o->walk_in_id) {
                WalkIn::whereKey($o->walk_in_id)->update(['retail_order_id' => $o->id]);
            }
            if ($r->boolean('confirm')) {
                $this->svc->confirm($o);
            }

            return $o;
        });

        return redirect()->route('admin.retail.orders.show', $o)->with('success', $o->order_no . ($r->boolean('confirm') ? ' confirmed' : ' saved as quotation') . ' · ' . inr($o->grand_total) . '.');
    }

    public function show(RetailOrder $order)
    {
        return view('admin.retail.order', ['o' => $order->load(['items.item', 'payments', 'returns', 'partner', 'walkIn', 'salesperson', 'warehouse']), 'banks' => Account::money()]);
    }

    public function confirm(RetailOrder $order)
    {
        $this->svc->confirm($order);

        return back()->with('success', $order->order_no . ' confirmed.');
    }

    public function dispatch(Request $r, RetailOrder $order)
    {
        $d = $r->validate(['dispatched_on' => 'required|date|before_or_equal:today', 'vehicle_no' => 'nullable|string|max:20', 'lr_no' => 'nullable|string|max:30']);
        $this->svc->dispatch($order->load('items'), $d);

        return back()->with('success', 'Dispatched with tax invoice ' . $order->fresh()->invoice_no . '.');
    }

    public function progress(Request $r, RetailOrder $order)
    {
        $d = $r->validate(['step' => 'required|in:deliver,install,cancel', 'date' => 'nullable|date|before_or_equal:today']);
        $date = Carbon::parse($d['date'] ?? today());
        match ($d['step']) {
            'deliver' => $this->svc->deliver($order, $date),
            'install' => $this->svc->install($order, $date),
            'cancel' => abort_unless(in_array($order->status, ['quotation', 'confirmed'], true), 422, 'Dispatched orders are reversed with a return.') ?? $order->update(['status' => 'cancelled']),
        };

        return back()->with('success', $order->order_no . ' ' . ['deliver' => 'delivered', 'install' => 'installed', 'cancel' => 'cancelled'][$d['step']] . '.');
    }

    public function pay(Request $r, RetailOrder $order)
    {
        $d = $r->validate(['payment_date' => 'required|date|before_or_equal:today', 'amount' => 'required|numeric|min:1', 'mode' => 'required|in:Cash,UPI,Card,NEFT,RTGS,Cheque',
            'reference' => 'nullable|required_unless:mode,Cash|string|max:80', 'bank_account_id' => 'nullable|exists:accounts,id'], ['reference.required_unless' => 'Enter the UPI / card / UTR reference.']);
        $this->svc->pay($order, $d);

        return back()->with('success', inr($d['amount']) . ' received on ' . $order->order_no . '.');
    }

    public function return(Request $r, RetailOrder $order)
    {
        $d = $r->validate(['qty' => 'required|array', 'qty.*' => 'nullable|numeric|min:0', 'settlement' => 'required|in:refund,credit', 'refund_mode' => 'nullable|required_if:settlement,refund|in:Cash,UPI,NEFT',
            'bank_account_id' => 'nullable|exists:accounts,id', 'reason' => 'required|string|max:500']);
        $ret = $this->svc->return($order->load('items.item'), $d['qty'], $d['settlement'], $d['refund_mode'] ?? null, $d['bank_account_id'] ?? null, $d['reason']);

        return back()->with('success', 'Return ' . $ret->return_no . ' of ' . inr($ret->total) . ($ret->settlement === 'refund' ? ' refunded.' : ' credited to the account.'));
    }

    public function invoice(RetailOrder $order)
    {
        abort_unless($order->invoice_no, 404);

        return view('admin.retail.invoice', ['o' => $order->load(['items.item', 'partner'])]);
    }
}
