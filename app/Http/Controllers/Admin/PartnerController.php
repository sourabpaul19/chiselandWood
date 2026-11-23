<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Partner;
use App\Models\PartnerRequest;
use App\Models\RetailOrder;
use App\Models\Scheme;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\RetailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Dealers, architects and contractors (blueprint §62-63): partners, portal logins, schemes, requests and commission payouts. Also API tokens. */
class PartnerController extends Controller
{
    public function index(Request $r)
    {
        $partners = Partner::with('user')->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))->orderBy('type')->orderBy('name')->get();

        return view('admin.partners.index', ['partners' => $partners, 'schemes' => Scheme::orderByDesc('starts_on')->get(),
            'requests' => PartnerRequest::with(['partner', 'order'])->whereIn('status', ['open', 'in_progress'])->latest('id')->get(), 'banks' => Account::money()]);
    }

    public function store(Request $r)
    {
        $d = $this->data($r);
        $p = DB::transaction(function () use ($d, $r) {
            $p = Partner::create($d);
            if ($r->boolean('portal') && $p->email) {
                $this->portalLogin($p);
            }

            return $p;
        });

        return back()->with('success', $p->label() . ' added' . ($p->user ? ' - portal login sent to ' . $p->email . ' (starting password "password", changed at first sign-in).' : '.'));
    }

    public function update(Request $r, Partner $partner)
    {
        $partner->update($this->data($r, $partner));
        if ($r->boolean('portal') && $partner->email && !$partner->user_id) {
            $this->portalLogin($partner);
        }

        return back()->with('success', $partner->label() . ' updated.');
    }

    private function data(Request $r, ?Partner $p = null): array
    {
        return $r->validate(['type' => ['required', Rule::in(array_keys(Partner::TYPES))], 'name' => 'required|string|max:255', 'firm' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:20', 'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($p?->user_id)], 'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'state' => 'nullable|string|max:40', 'city' => 'nullable|string|max:60', 'address' => 'nullable|string|max:500', 'discount_pct' => 'nullable|numeric|min:0|max:50',
            'commission_pct' => 'nullable|numeric|min:0|max:20', 'credit_limit' => 'nullable|numeric|min:0', 'credit_days' => 'nullable|integer|min:0|max:120',
            'status' => 'nullable|in:active,inactive', 'notes' => 'nullable|string|max:1000'], ['gstin.regex' => 'That GSTIN does not look right.', 'email.unique' => 'That email already has a login.']);
    }

    /** Portal login with the role matching the partner type (dealer / architect / contractor); must change the password at first sign-in. */
    private function portalLogin(Partner $p): void
    {
        $u = User::create(['name' => $p->name, 'email' => $p->email, 'password' => Hash::make('password'), 'role' => $p->type, 'status' => 'active', 'must_change_password' => true]);
        $p->update(['user_id' => $u->id]);
    }

    public function storeScheme(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:255', 'partner_type' => ['required', Rule::in(array_keys(Partner::TYPES))], 'starts_on' => 'required|date', 'ends_on' => 'required|date|after:starts_on',
            'target_value' => 'required|numeric|min:1', 'bonus_pct' => 'required|numeric|min:0|max:20', 'description' => 'nullable|string|max:1000']);
        Scheme::create($d + ['is_active' => true]);

        return back()->with('success', 'Scheme "' . $d['name'] . '" published to ' . Partner::TYPES[$d['partner_type']] . 's.');
    }

    /** Respond to a portal request; a quotation request becomes a quotation order the partner can see. */
    public function handleRequest(Request $r, PartnerRequest $req, RetailService $svc)
    {
        $d = $r->validate(['status' => 'required|in:in_progress,done,declined', 'response' => 'nullable|required_if:status,declined|string|max:1000', 'make_quote' => 'nullable|boolean']);
        if ($r->boolean('make_quote') && $req->type === 'quotation' && !$req->retail_order_id) {
            $o = $svc->save(['channel' => 'architect', 'partner_id' => $req->partner_id, 'customer_name' => $req->client_name ?: ($req->project_name ?: $req->partner->name),
                'customer_state' => $req->partner->state ?: 'WB', 'warehouse_id' => \App\Services\StockService::defaultWarehouseId(), 'order_date' => today(), 'salesperson_id' => auth()->id(),
                'notes' => 'From ' . $req->request_no . ($req->project_name ? ' · ' . $req->project_name : '')], collect($req->items ?? [])->map(fn ($i) => ['inventory_item_id' => $i['item_id'], 'quantity' => $i['qty']])->all());
            $req->retail_order_id = $o->id;
            $d['response'] = trim(($d['response'] ?? '') . ' Quotation ' . $o->order_no . ' for ' . inr($o->grand_total) . ' (incl. GST).');
        }
        $req->update(['status' => $d['status'], 'response' => $d['response'] ?? $req->response, 'handled_by' => auth()->id(), 'retail_order_id' => $req->retail_order_id]);
        $req->partner->user?->notify(new AppNotification($d['status'] === 'declined' ? 'rejected' : 'approved', $req->request_no . ' ' . PartnerRequest::STATUSES[$d['status']], $d['response'] ?? '', route('partner.requests')));

        return back()->with('success', $req->request_no . ' updated.');
    }

    public function payout(Request $r, Partner $partner, RetailService $svc)
    {
        $d = $r->validate(['payout_date' => 'required|date|before_or_equal:today', 'amount' => 'required|numeric|min:1', 'mode' => 'required|in:NEFT,IMPS,UPI,Cheque',
            'reference' => 'required|string|max:80', 'bank_account_id' => 'required|exists:accounts,id', 'note' => 'nullable|string|max:255']);
        $svc->payout($partner, $d);

        return back()->with('success', 'Commission of ' . inr($d['amount']) . ' paid to ' . $partner->label() . '.');
    }

    /* ---------------- API tokens ---------------- */

    public function tokens()
    {
        return view('admin.partners.api-tokens', ['tokens' => ApiToken::with('user')->latest('id')->get(), 'users' => User::where('role', 'admin')->where('status', 'active')->orderBy('name')->get()]);
    }

    public function issueToken(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'user_id' => 'required|exists:users,id', 'abilities' => 'required|array|min:1',
            'abilities.*' => [Rule::in(array_keys(ApiToken::ABILITIES))], 'expires_at' => 'nullable|date|after:today']);
        [$t, $plain] = ApiToken::issue($d['name'], User::find($d['user_id']), $d['abilities'], isset($d['expires_at']) ? \Carbon\Carbon::parse($d['expires_at']) : null);

        return back()->with('token', ['name' => $t->name, 'plain' => $plain]);
    }

    public function revokeToken(ApiToken $token)
    {
        $token->update(['revoked_at' => now()]);

        return back()->with('success', 'Token "' . $token->name . '" revoked - anything using it stops working now.');
    }
}
