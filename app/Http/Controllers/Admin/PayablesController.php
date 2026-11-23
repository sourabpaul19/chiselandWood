<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\InventoryVendor;
use App\Models\PurchaseOrder;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\ApprovalService;
use App\Services\ThreeWayMatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Accounts payable for suppliers: supplier bills with three-way match and approval,
 * payments allocated to approved bills, supplier statement, aging and scorecard.
 */
class PayablesController extends Controller
{
    public function __construct(private ThreeWayMatch $match, private ApprovalService $approvals) {}

    /* ============================== Bills ============================== */

    public function bills(Request $request)
    {
        $q = VendorBill::with(['vendor.user', 'purchaseOrder', 'project'])
            ->when($request->filled('status'), fn ($w) => match ($request->status) {
                'unpaid' => $w->whereIn('status', ['approved', 'partially_paid']),
                'overdue' => $w->whereIn('status', ['approved', 'partially_paid'])->where('due_date', '<', today()),
                'mismatch' => $w->where('match_status', 'mismatch')->whereNotIn('status', ['paid', 'cancelled']),
                default => $w->where('status', $request->status),
            })
            ->when($request->filled('vendor'), fn ($w) => $w->where('inventory_vendor_id', $request->vendor))
            ->latest('vendor_invoice_date')->latest('id');

        $open = VendorBill::whereIn('status', ['approved', 'partially_paid']);
        $aging = ['current' => 0, '1-30' => 0, '31-60' => 0, '61-90' => 0, '90+' => 0];
        foreach ((clone $open)->get() as $b) {
            $d = $b->due_date ? (int) $b->due_date->diffInDays(today(), false) : 0;
            $k = $d <= 0 ? 'current' : ($d <= 30 ? '1-30' : ($d <= 60 ? '31-60' : ($d <= 90 ? '61-90' : '90+')));
            $aging[$k] += $b->balance();
        }

        return view('admin.payables.bills', [
            'bills' => $q->paginate(20)->withQueryString(),
            'aging' => $aging,
            'vendors' => InventoryVendor::with('user:id,name')->get(),
            'stats' => [
                'outstanding' => array_sum($aging),
                'overdue' => $aging['1-30'] + $aging['31-60'] + $aging['61-90'] + $aging['90+'],
                'due_week' => (clone $open)->whereBetween('due_date', [today(), today()->addDays(7)])->get()->sum(fn ($b) => $b->balance()),
                'pending' => VendorBill::where('status', 'pending')->count(),
                'mismatch' => VendorBill::where('match_status', 'mismatch')->whereNotIn('status', ['paid', 'cancelled'])->count(),
                'paid_30' => (float) VendorPayment::where('payment_date', '>=', today()->subDays(30))->sum('amount'),
            ],
        ]);
    }

    public function createBill(Request $request)
    {
        $po = PurchaseOrder::with(['items.item', 'vendor.user', 'project'])->find($request->po);
        $lines = [];
        if ($po) {
            foreach ($po->items as $it) {
                $received = (float) DB::table('goods_receipt_items')->where('purchase_order_item_id', $it->id)->sum('received_quantity');
                $billed = (float) DB::table('vendor_bill_items as i')->join('vendor_bills as b', 'b.id', '=', 'i.vendor_bill_id')->where('i.purchase_order_item_id', $it->id)
                    ->whereNull('b.deleted_at')->whereNotIn('b.status', ['cancelled', 'rejected'])->sum('i.quantity');
                $lines[] = ['purchase_order_item_id' => $it->id, 'inventory_item_id' => $it->inventory_item_id, 'description' => $it->item?->name ?? 'Item',
                    'quantity' => max(0, $received - $billed), 'rate' => (float) $it->unit_price, 'gst_rate' => (float) ($it->gst_rate ?: 18),
                    'ordered' => (float) $it->quantity, 'received' => $received, 'billed' => $billed];
            }
        }

        return view('admin.payables.bill-form', [
            'bill' => new VendorBill(['purchase_order_id' => $po?->id, 'inventory_vendor_id' => $po?->vendor_id ?? $request->vendor, 'project_id' => $po?->project_id,
                'vendor_invoice_date' => today(), 'freight' => (float) ($po?->freight ?? 0)]),
            'po' => $po, 'lines' => $lines,
            'vendors' => InventoryVendor::with('user:id,name')->where('status', 'active')->get(),
            'pos' => PurchaseOrder::with('vendor.user')->whereIn('status', ['approved', 'partially_received', 'received'])->latest('id')->get(['id', 'po_number', 'vendor_id', 'total_amount']),
        ]);
    }

    public function storeBill(Request $request)
    {
        $bill = DB::transaction(function () use ($request) {
            $bill = VendorBill::create($this->billData($request) + ['status' => 'draft']);
            $this->saveBillLines($bill, $request);

            return $this->match->run($bill);
        });

        return $this->afterBillSave($request, $bill);
    }

    public function bill(VendorBill $bill)
    {
        $bill->load(['vendor.user', 'purchaseOrder.receipts', 'project', 'items', 'allocations.payment', 'creator']);
        $approval = $this->approvals->latestFor('vendor_bill', $bill->id);

        return view('admin.payables.bill', [
            'bill' => $bill, 'approval' => $approval,
            'canDecide' => $approval && ($this->approvals->canAct($approval, auth()->user()) || auth()->user()->isSuperAdmin()),
        ]);
    }

    public function editBill(VendorBill $bill)
    {
        abort_unless(in_array($bill->status, ['draft', 'rejected'], true), 422, 'Only draft or rejected bills can be changed.');
        $bill->load('items');
        $lines = $bill->items->map(fn ($i) => $i->only(['purchase_order_item_id', 'inventory_item_id', 'description', 'quantity', 'rate', 'gst_rate']))->all();

        return view('admin.payables.bill-form', [
            'bill' => $bill, 'po' => $bill->purchaseOrder, 'lines' => $lines,
            'vendors' => InventoryVendor::with('user:id,name')->where('status', 'active')->get(),
            'pos' => PurchaseOrder::with('vendor.user')->latest('id')->get(['id', 'po_number', 'vendor_id', 'total_amount']),
        ]);
    }

    public function updateBill(Request $request, VendorBill $bill)
    {
        abort_unless(in_array($bill->status, ['draft', 'rejected'], true), 422, 'Only draft or rejected bills can be changed.');
        DB::transaction(function () use ($request, $bill) {
            $bill->update($this->billData($request, $bill) + ['status' => 'draft']);
            $bill->items()->delete();
            $this->saveBillLines($bill, $request);
            $this->match->run($bill);
        });

        return $this->afterBillSave($request, $bill->fresh());
    }

    public function submitBill(Request $request, VendorBill $bill)
    {
        if (!in_array($bill->status, ['draft', 'rejected'], true)) {
            return back()->with('error', 'This bill is already ' . $bill->status . '.');
        }
        $bill = $this->match->run($bill);
        if ($bill->match_status === 'mismatch' && trim((string) $bill->mismatch_reason) === '') {
            return redirect()->route('admin.vendor-bills.edit', $bill)->with('error', 'The three-way match found differences. Record why the bill should still be approved (or correct it) before sending it.');
        }
        $req = $this->approvals->submit('vendor_bill', $bill->fresh('vendor'));

        return redirect()->route('admin.vendor-bills.show', $bill)->with('success', $req
            ? $bill->bill_no . ' sent for approval - waiting for ' . ($req->currentStep()['label'] ?? 'the approver') . '.'
            : $bill->bill_no . ' approved for payment.');
    }

    public function cancelBill(VendorBill $bill)
    {
        abort_if((float) $bill->paid_amount > 0, 422, 'Payments are allocated to this bill.');
        $open = ApprovalRequest::where('document_type', 'vendor_bill')->where('document_id', $bill->id)->where('status', 'pending')->first();
        if ($open) {
            $this->approvals->cancel($open, auth()->user());
        }
        $bill->update(['status' => 'cancelled']);

        return back()->with('success', $bill->bill_no . ' cancelled.');
    }

    private function afterBillSave(Request $request, VendorBill $bill)
    {
        if ($request->boolean('submit')) {
            return $this->submitBill($request, $bill);
        }
        $msg = $bill->bill_no . ' saved. ' . ['matched' => 'PO, GRN and invoice match.', 'mismatch' => 'The three-way match found differences - see below.',
            'not_applicable' => 'No PO linked, so no three-way match.'][$bill->match_status];

        return redirect()->route('admin.vendor-bills.show', $bill)->with($bill->match_status === 'mismatch' ? 'error' : 'success', $msg);
    }

    private function billData(Request $request, ?VendorBill $bill = null): array
    {
        $data = $request->validate([
            'inventory_vendor_id' => 'required|exists:inventory_vendors,id',
            'vendor_invoice_no' => ['required', 'string', 'max:60', Rule::unique('vendor_bills')->where('inventory_vendor_id', $request->inventory_vendor_id)->whereNull('deleted_at')->ignore($bill?->id)],
            'vendor_invoice_date' => 'required|date|before_or_equal:today',
            'purchase_order_id' => ['nullable', Rule::exists('purchase_orders', 'id')->where('vendor_id', $request->inventory_vendor_id)],
            'project_id' => 'nullable|exists:projects,id',
            'due_date' => 'nullable|date',
            'freight' => 'nullable|numeric|min:0',
            'tds_rate' => 'nullable|numeric|min:0|max:20',
            'mismatch_reason' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:500',
            'document' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], ['vendor_invoice_no.unique' => 'This supplier invoice number is already entered - possible duplicate bill.',
            'purchase_order_id.exists' => 'That PO is for a different supplier.']);
        $vendor = InventoryVendor::find($data['inventory_vendor_id']);
        $data['due_date'] = $data['due_date'] ?? \Carbon\Carbon::parse($data['vendor_invoice_date'])->addDays($vendor->credit_days ?? 30)->toDateString();
        $data['freight'] = (float) ($data['freight'] ?? 0);
        $data['tds_rate'] = (float) ($data['tds_rate'] ?? ($vendor->tds_applicable ? $vendor->tds_rate : 0));
        if ($request->hasFile('document')) {
            $data['document_path'] = $request->file('document')->store('vendor-bills', 'local');
        }
        unset($data['document']);
        if (!empty($data['purchase_order_id']) && empty($data['project_id'])) {
            $data['project_id'] = PurchaseOrder::find($data['purchase_order_id'])->project_id;
        }

        return $data;
    }

    private function saveBillLines(VendorBill $bill, Request $request): void
    {
        $rows = collect($request->input('items', []))->filter(fn ($r) => (float) ($r['quantity'] ?? 0) > 0)->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Enter at least one billed line with a quantity.']);
        }
        $request->merge(['items' => $rows->all()]);
        $request->validate([
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.gst_rate' => 'required|numeric|in:0,5,12,18,28',
            'items.*.purchase_order_item_id' => 'nullable|exists:purchase_order_items,id',
            'items.*.inventory_item_id' => 'nullable|exists:inventory_items,id',
        ]);
        $vendor = $bill->vendor;
        $intra = gst_type_for($vendor->inventory_vendor_state) === 'cgst_sgst';
        $taxable = $tax = 0;
        foreach ($rows as $r) {
            $amt = round((float) $r['quantity'] * (float) $r['rate'], 2);
            $bill->items()->create(['purchase_order_item_id' => $r['purchase_order_item_id'] ?? null, 'inventory_item_id' => $r['inventory_item_id'] ?? null,
                'description' => $r['description'], 'quantity' => $r['quantity'], 'rate' => $r['rate'], 'gst_rate' => $r['gst_rate'], 'amount' => $amt]);
            $taxable += $amt;
            $tax += $amt * (float) $r['gst_rate'] / 100;
        }
        $tax = round($tax, 2);
        $total = round($taxable + $tax + (float) $bill->freight, 2);
        $tds = round($taxable * (float) $bill->tds_rate / 100, 2);   // TDS on the taxable value
        $bill->update(['taxable_amount' => round($taxable, 2), 'cgst' => $intra ? round($tax / 2, 2) : 0, 'sgst' => $intra ? round($tax / 2, 2) : 0,
            'igst' => $intra ? 0 : $tax, 'total' => $total, 'tds_amount' => $tds, 'net_payable' => round($total - $tds, 2)]);
    }

    /* ============================== Payments ============================== */

    public function payments(Request $request)
    {
        return view('admin.payables.payments', [
            'payments' => VendorPayment::with(['vendor.user', 'allocations.bill', 'creator'])->latest('payment_date')->latest('id')->paginate(25),
            'total30' => (float) VendorPayment::where('payment_date', '>=', today()->subDays(30))->sum('amount'),
        ]);
    }

    public function createPayment(Request $request)
    {
        $vendor = InventoryVendor::with('user')->find($request->vendor);
        $bills = $vendor ? VendorBill::where('inventory_vendor_id', $vendor->id)->whereIn('status', ['approved', 'partially_paid'])->orderBy('due_date')->get() : collect();

        return view('admin.payables.payment-form', [
            'vendor' => $vendor, 'bills' => $bills, 'preselect' => (int) $request->bill,
            'vendors' => InventoryVendor::with('user:id,name')->whereHas('bills', fn ($b) => $b->whereIn('status', ['approved', 'partially_paid']))->get(),
        ]);
    }

    public function storePayment(Request $request)
    {
        $data = $request->validate([
            'inventory_vendor_id' => 'required|exists:inventory_vendors,id',
            'payment_date' => 'required|date|before_or_equal:today',
            'mode' => ['required', Rule::in(VendorPayment::MODES)],
            'reference' => ['nullable', Rule::requiredIf(!in_array($request->mode, ['Cash'], true)), 'string', 'max:80'],
            'notes' => 'nullable|string|max:500',
            'alloc' => 'required|array',
            'alloc.*' => 'nullable|numeric|min:0',
        ], ['reference.required' => 'Enter the UTR / cheque number.']);
        $alloc = collect($data['alloc'])->map(fn ($v) => round((float) $v, 2))->filter(fn ($v) => $v > 0);
        if ($alloc->isEmpty()) {
            throw ValidationException::withMessages(['alloc' => 'Enter how much is paid against at least one bill.']);
        }

        $payment = DB::transaction(function () use ($data, $alloc) {
            $bills = VendorBill::whereIn('id', $alloc->keys())->where('inventory_vendor_id', $data['inventory_vendor_id'])->lockForUpdate()->get()->keyBy('id');
            foreach ($alloc as $billId => $amt) {
                $b = $bills[$billId] ?? null;
                if (!$b || !$b->isPayable()) {
                    throw ValidationException::withMessages(['alloc' => 'Bill ' . ($b->bill_no ?? $billId) . ' is not approved for payment.']);
                }
                if ($amt > $b->balance() + 0.01) {
                    throw ValidationException::withMessages(['alloc' => 'More than the balance of ' . $b->bill_no . ' (' . inr($b->balance()) . ').']);
                }
            }
            $p = VendorPayment::create(collect($data)->except('alloc')->all() + ['amount' => $alloc->sum()]);
            foreach ($alloc as $billId => $amt) {
                $p->allocations()->create(['vendor_bill_id' => $billId, 'amount' => $amt]);
                $bills[$billId]->refreshPaid();
            }

            return $p;
        });

        return redirect()->route('admin.vendor-payments.show', $payment)->with('success', $payment->payment_no . ' recorded - ' . inr($payment->amount) . ' to ' . $payment->vendor->displayName() . '.');
    }

    public function payment(VendorPayment $payment)
    {
        return view('admin.payables.payment', ['p' => $payment->load(['vendor.user', 'allocations.bill', 'creator'])]);
    }

    /* ============================== Supplier statement & scorecard ============================== */

    public function vendor(InventoryVendor $vendor)
    {
        $vendor->load('user', 'category');
        $bills = VendorBill::with('purchaseOrder')->where('inventory_vendor_id', $vendor->id)->whereNot('status', 'cancelled')->latest('vendor_invoice_date')->get();
        $payments = VendorPayment::with('allocations.bill')->where('inventory_vendor_id', $vendor->id)->latest('payment_date')->get();

        // Scorecard from transactions
        $grn = DB::table('goods_receipts as g')->join('purchase_orders as p', 'p.id', '=', 'g.purchase_order_id')->where('g.vendor_id', $vendor->id)
            ->get(['g.receipt_date', 'p.expected_delivery_date']);
        $onTime = $grn->filter(fn ($r) => $r->expected_delivery_date && $r->receipt_date <= $r->expected_delivery_date)->count();
        $withDue = $grn->filter(fn ($r) => $r->expected_delivery_date)->count();
        $recv = DB::table('goods_receipt_items as i')->join('goods_receipts as g', 'g.id', '=', 'i.goods_receipt_id')->where('g.vendor_id', $vendor->id)
            ->selectRaw('COALESCE(SUM(i.received_quantity),0) ok, COALESCE(SUM(i.rejected_quantity),0) rej')->first();
        $rfqQuoted = DB::table('rfq_vendors')->where('inventory_vendor_id', $vendor->id)->where('status', 'quoted')->count();
        $rfqWon = DB::table('rfqs')->where('awarded_vendor_id', $vendor->id)->count();

        return view('admin.payables.vendor', [
            'vendor' => $vendor, 'bills' => $bills, 'payments' => $payments,
            'score' => [
                'po_value' => (float) DB::table('purchase_orders')->where('vendor_id', $vendor->id)->where('status', '!=', 'cancelled')->sum('total_amount'),
                'po_count' => DB::table('purchase_orders')->where('vendor_id', $vendor->id)->where('status', '!=', 'cancelled')->count(),
                'on_time' => $withDue ? round($onTime / $withDue * 100) : null,
                'rejection' => ((float) $recv->ok + (float) $recv->rej) > 0 ? round((float) $recv->rej / ((float) $recv->ok + (float) $recv->rej) * 100, 1) : null,
                'rfq_win' => $rfqQuoted ? round($rfqWon / $rfqQuoted * 100) : null,
                'rfq_quoted' => $rfqQuoted,
                'projects' => DB::table('purchase_orders as p')->join('projects as pr', 'pr.id', '=', 'p.project_id')->where('p.vendor_id', $vendor->id)
                    ->distinct()->pluck('pr.name'),
            ],
            'outstanding' => $bills->whereIn('status', ['approved', 'partially_paid'])->sum(fn ($b) => $b->balance()),
            'pendingApproval' => (float) $bills->whereIn('status', ['draft', 'pending'])->sum('net_payable'),
        ]);
    }

    public function updateVendorProfile(Request $request, InventoryVendor $vendor)
    {
        $request->merge(['pan' => $request->pan ? strtoupper(trim($request->pan)) : null, 'ifsc' => $request->ifsc ? strtoupper(trim($request->ifsc)) : null]);
        $data = $request->validate([
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'gst_treatment' => 'nullable|in:registered,unregistered,composition,sez,overseas',
            'tds_rate' => 'nullable|numeric|min:0|max:20',
            'bank_name' => 'nullable|string|max:120',
            'bank_account' => ['nullable', 'regex:/^[0-9]{6,18}$/'],
            'ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'credit_days' => 'nullable|integer|min:0|max:365',
            'grade' => 'nullable|in:A,B,C,D',
            'approval_status' => 'required|in:pending,approved,blacklisted',
            'quality_rating' => 'nullable|integer|min:1|max:5',
            'delivery_rating' => 'nullable|integer|min:1|max:5',
            'price_rating' => 'nullable|integer|min:1|max:5',
            'credit_rating' => 'nullable|integer|min:1|max:5',
        ], ['pan.regex' => 'PAN must look like AAAAA9999A.', 'ifsc.regex' => 'IFSC must look like HDFC0001234.', 'bank_account.regex' => 'Account number: 6-18 digits.']);
        if (empty($data['bank_account'])) {
            unset($data['bank_account']); // blank keeps the number on file
        }
        $data['tds_applicable'] = $request->boolean('tds_applicable');
        $vendor->update($data);

        return back()->with('success', 'Supplier profile saved.');
    }
}
