<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Project;
use App\Models\RaBill;
use App\Models\SubcontractPayment;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Notifications\AppNotification;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Subcontract work orders (blueprint §37) and RA bills (§38):
 * claimed -> site verification -> engineer certification -> PM approval -> accounts verification (deductions) -> payment.
 */
class SubcontractController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    /* ============================== Work orders ============================== */

    public function index(Request $request)
    {
        $q = WorkOrder::with(['project', 'vendor.user', 'raBills'])
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->when($request->filled('project'), fn ($w) => $w->where('project_id', $request->project))
            ->latest('id');
        $live = WorkOrder::whereIn('status', ['approved', 'completed'])->get();
        $bills = RaBill::query();

        return view('admin.subcontract.index', [
            'orders' => $q->paginate(20)->withQueryString(),
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'pendingBills' => RaBill::with(['workOrder.vendor.user', 'workOrder.project'])->whereIn('status', ['submitted', 'site_verified', 'certified', 'pm_approved'])->orderBy('created_at')->get(),
            'stats' => [
                'value' => (float) $live->sum('value'),
                'certified' => (float) (clone $bills)->whereNotIn('status', ['draft', 'submitted', 'site_verified', 'rejected'])->sum('gross_amount'),
                'payable' => (float) (clone $bills)->whereIn('status', ['accounts_verified', 'partially_paid'])->get()->sum(fn ($b) => $b->balance()),
                'retention' => (float) (clone $bills)->whereNotIn('status', ['draft', 'rejected'])->sum('retention_amount'),
                'in_flow' => (clone $bills)->whereIn('status', ['submitted', 'site_verified', 'certified', 'pm_approved'])->count(),
            ],
        ]);
    }

    public function create(Request $request)
    {
        return view('admin.subcontract.wo-form', $this->woFormData(new WorkOrder(['project_id' => $request->project, 'gst_rate' => 18, 'tds_rate' => 1, 'retention_pct' => 5,
            'advance_pct' => 10, 'start_date' => today(), 'end_date' => today()->addDays(30)])));
    }

    public function store(Request $request)
    {
        $wo = DB::transaction(function () use ($request) {
            $wo = WorkOrder::create($this->woData($request) + ['status' => 'draft']);
            $this->saveWoItems($wo, $request);

            return $wo;
        });

        return $this->afterWoSave($request, $wo);
    }

    public function show(WorkOrder $workOrder)
    {
        $workOrder->load(['items', 'project', 'wbs', 'vendor.user', 'raBills.payments', 'creator']);
        $approval = $this->approvals->latestFor('work_order', $workOrder->id);
        $certified = $workOrder->items->mapWithKeys(fn ($i) => [$i->id => $i->certifiedToDate()]);

        return view('admin.subcontract.wo-show', [
            'wo' => $workOrder, 'approval' => $approval, 'certified' => $certified,
            'canDecide' => $approval && ($this->approvals->canAct($approval, auth()->user()) || auth()->user()->isSuperAdmin()),
        ]);
    }

    public function edit(WorkOrder $workOrder)
    {
        abort_unless($workOrder->isEditable(), 422, 'Only draft or rejected work orders can be changed.');

        return view('admin.subcontract.wo-form', $this->woFormData($workOrder->load('items')));
    }

    public function update(Request $request, WorkOrder $workOrder)
    {
        abort_unless($workOrder->isEditable(), 422, 'Only draft or rejected work orders can be changed.');
        DB::transaction(function () use ($request, $workOrder) {
            $workOrder->update($this->woData($request) + ['status' => 'draft']);
            $workOrder->items()->delete();
            $this->saveWoItems($workOrder, $request);
        });

        return $this->afterWoSave($request, $workOrder->fresh());
    }

    public function submit(WorkOrder $workOrder)
    {
        abort_unless($workOrder->isEditable(), 422, 'Already ' . $workOrder->status . '.');
        $req = $this->approvals->submit('work_order', $workOrder->fresh(['vendor.user', 'project']));
        if (!$req) {
            $this->issued($workOrder->fresh());
        }

        return redirect()->route('admin.work-orders.show', $workOrder)->with('success', $req
            ? $workOrder->wo_no . ' sent for approval - waiting for ' . ($req->currentStep()['label'] ?? 'the approver') . '.' : $workOrder->wo_no . ' issued.');
    }

    public function status(Request $request, WorkOrder $workOrder)
    {
        $data = $request->validate(['status' => 'required|in:completed,cancelled']);
        if ($data['status'] === 'cancelled') {
            abort_if($workOrder->raBills()->where('status', '!=', 'rejected')->exists(), 422, 'RA bills exist against this work order - complete it instead.');
            $open = ApprovalRequest::where('document_type', 'work_order')->where('document_id', $workOrder->id)->where('status', 'pending')->first();
            if ($open) {
                $this->approvals->cancel($open, $request->user());
            }
        }
        $workOrder->update($data);

        return back()->with('success', $workOrder->wo_no . ' marked ' . $data['status'] . '.');
    }

    /** Tell the contractor (contractor portal) their work order is issued. */
    private function issued(WorkOrder $wo): void
    {
        $wo->vendor?->user?->notify(new AppNotification('task', 'Work order ' . $wo->wo_no . ' issued - ' . $wo->project?->name, inr($wo->value) . ' + GST', route('vendor.work-orders.show', $wo)));
    }

    private function afterWoSave(Request $request, WorkOrder $wo)
    {
        return $request->boolean('submit') ? $this->submit($wo) : redirect()->route('admin.work-orders.show', $wo)->with('success', $wo->wo_no . ' saved as draft.');
    }

    private function woData(Request $request): array
    {
        return $request->validate([
            'project_id' => 'required|exists:projects,id',
            'wbs_id' => ['nullable', Rule::exists('project_wbs', 'id')->where('project_id', $request->project_id)],
            'vendor_id' => 'required|exists:vendors,id',
            'title' => 'required|string|max:255',
            'scope' => 'nullable|string|max:5000',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'advance_pct' => 'required|numeric|min:0|max:50',
            'retention_pct' => 'required|numeric|min:0|max:20',
            'gst_rate' => 'required|numeric|in:0,5,12,18,28',
            'tds_rate' => 'required|numeric|min:0|max:10',
            'payment_terms' => 'nullable|string|max:500',
        ]);
    }

    private function saveWoItems(WorkOrder $wo, Request $request): void
    {
        $rows = collect($request->input('items', []))->filter(fn ($r) => trim((string) ($r['description'] ?? '')) !== '')->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Add at least one BOQ line to the work order.']);
        }
        $request->merge(['items' => $rows->all()]);
        $request->validate(['items.*.description' => 'required|string|max:255', 'items.*.quantity' => 'required|numeric|min:0.001', 'items.*.rate' => 'required|numeric|min:0',
            'items.*.uom' => 'nullable|string|max:20']);
        $total = 0;
        foreach ($rows as $i => $r) {
            $amt = round((float) $r['quantity'] * (float) $r['rate'], 2);
            $wo->items()->create(['sort' => $i + 1, 'description' => $r['description'], 'uom' => $r['uom'] ?? null, 'quantity' => $r['quantity'], 'rate' => $r['rate'], 'amount' => $amt]);
            $total += $amt;
        }
        $wo->update(['value' => round($total, 2)]);
    }

    private function woFormData(WorkOrder $wo): array
    {
        return [
            'wo' => $wo,
            'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name', 'project_id']),
            'vendors' => Vendor::with(['user:id,name', 'category'])->where('status', 'active')->get(),
            'wbs' => $wo->project_id ? \App\Models\ProjectWbs::where('project_id', $wo->project_id)->orderBy('sort')->get(['id', 'code', 'name']) : collect(),
            // Subcontract lines from the project's estimate as a starting point
            'boq' => $wo->project_id ? \App\Models\ProcurementPlanItem::where('project_id', $wo->project_id)->where('type', 'subcontract')->get(['name', 'quantity', 'uom', 'budget_rate']) : collect(),
        ];
    }

    /* ============================== RA bills ============================== */

    public function createRa(WorkOrder $workOrder)
    {
        abort_unless($workOrder->status === 'approved', 422, 'RA bills can only be raised on an issued work order.');

        return view('admin.subcontract.ra-form', ['wo' => $workOrder->load('items', 'vendor.user', 'project'),
            'certified' => $workOrder->items->mapWithKeys(fn ($i) => [$i->id => $i->certifiedToDate()])]);
    }

    /** Raise an RA bill (also used by the contractor portal) - quantities as claimed. */
    public static function raiseRa(WorkOrder $wo, array $data, string $status = 'submitted'): RaBill
    {
        return DB::transaction(function () use ($wo, $data, $status) {
            $seq = (int) $wo->raBills()->max('sequence') + 1;
            $bill = RaBill::create(['company_id' => $wo->company_id, 'ra_no' => $wo->wo_no . '/RA-' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT), 'work_order_id' => $wo->id,
                'sequence' => $seq, 'period_from' => $data['period_from'] ?? null, 'period_to' => $data['period_to'], 'status' => $status, 'created_by' => auth()->id()]);
            $any = false;
            foreach ($wo->items as $it) {
                $qty = (float) ($data['qty'][$it->id] ?? 0);
                $prev = $it->certifiedToDate($bill->id);
                if ($qty < 0) {
                    continue;
                }
                if ($prev + $qty > (float) $it->quantity * 1.0001) {
                    throw ValidationException::withMessages(['qty' => $it->description . ': ' . ($prev + $qty) . ' exceeds the work order quantity ' . (float) $it->quantity . ' - raise a variation for extra work.']);
                }
                $bill->items()->create(['work_order_item_id' => $it->id, 'previous_qty' => $prev, 'claimed_qty' => $qty, 'certified_qty' => $qty, 'rate' => $it->rate]);
                $any = $any || $qty > 0;
            }
            if (!$any) {
                throw ValidationException::withMessages(['qty' => 'Enter the quantity executed for at least one line.']);
            }
            $bill->setRelation('workOrder', $wo);
            $bill->recalc();

            return $bill;
        });
    }

    public function storeRa(Request $request, WorkOrder $workOrder)
    {
        abort_unless($workOrder->status === 'approved', 422);
        $data = $request->validate(['period_from' => 'nullable|date', 'period_to' => 'required|date|before_or_equal:today', 'qty' => 'required|array', 'qty.*' => 'nullable|numeric|min:0']);
        $bill = self::raiseRa($workOrder->load('items'), $data);

        return redirect()->route('admin.ra-bills.show', $bill)->with('success', $bill->ra_no . ' raised for ' . inr($bill->gross_amount) . '. Next: verify at site.');
    }

    public function showRa(RaBill $raBill)
    {
        $raBill->load(['workOrder.vendor.user', 'workOrder.project', 'items.woItem', 'payments.creator', 'photos', 'creator', 'verifier', 'certifier', 'approver', 'accountant']);

        return view('admin.subcontract.ra-show', ['b' => $raBill, 'next' => RaBill::FLOW[$raBill->status] ?? null]);
    }

    /** Move one stage forward. Certification may reduce quantities; accounts verification may add deductions. */
    public function advanceRa(Request $request, RaBill $raBill)
    {
        $flow = RaBill::FLOW[$raBill->status] ?? null;
        abort_unless($flow, 422, 'Nothing to do at this stage.');
        [$next, $label, $perm] = $flow;
        abort_unless($request->user()->hasPermission($perm), 403, 'You cannot do “' . $label . '”.');
        // Separation of duties: the person who certified cannot also give PM approval
        if ($next === 'pm_approved' && $raBill->certified_by === $request->user()->id && !$request->user()->isSuperAdmin()) {
            throw ValidationException::withMessages(['stage' => 'You certified these quantities - another manager must approve.']);
        }

        DB::transaction(function () use ($request, $raBill, $next) {
            if ($next === 'certified') {
                $data = $request->validate(['cert' => 'array', 'cert.*' => 'nullable|numeric|min:0']);
                foreach ($raBill->items as $it) {
                    if (array_key_exists($it->id, $data['cert'] ?? [])) {
                        $c = (float) $data['cert'][$it->id];
                        if ($c > (float) $it->claimed_qty) {
                            throw ValidationException::withMessages(['cert' => 'Certified quantity cannot be more than claimed (' . (float) $it->claimed_qty . ').']);
                        }
                        $it->update(['certified_qty' => $c]);
                    }
                }
            }
            if ($next === 'accounts_verified') {
                $d = $request->validate(['other_deductions' => 'nullable|numeric|min:0', 'deduction_note' => 'nullable|required_with:other_deductions|string|max:500']);
                $raBill->update(['other_deductions' => (float) ($d['other_deductions'] ?? 0), 'deduction_note' => $d['deduction_note'] ?? null]);
            }
            $stamp = ['site_verified' => ['verified_by', 'verified_at'], 'certified' => ['certified_by', 'certified_at'], 'pm_approved' => ['approved_by', 'approved_at'],
                'accounts_verified' => ['accounts_by', 'accounts_at']][$next];
            $raBill->update(['status' => $next, $stamp[0] => auth()->id(), $stamp[1] => now()]);
            $raBill->refresh()->load('workOrder');
            $raBill->recalc();
        });

        return back()->with('success', $raBill->ra_no . ': ' . RaBill::STATUSES[$next] . '. Net payable ' . inr($raBill->fresh()->net_payable) . '.');
    }

    public function rejectRa(Request $request, RaBill $raBill)
    {
        abort_unless(isset(RaBill::FLOW[$raBill->status]), 422);
        abort_unless($request->user()->hasPermission(RaBill::FLOW[$raBill->status][2]), 403);
        $raBill->update(['status' => 'rejected', 'rejection_reason' => $request->validate(['rejection_reason' => 'required|string|max:500'])['rejection_reason']]);
        $raBill->workOrder->vendor?->user?->notify(new AppNotification('rejected', $raBill->ra_no . ' was rejected', $raBill->rejection_reason, route('vendor.work-orders.show', $raBill->work_order_id)));

        return back()->with('success', $raBill->ra_no . ' rejected - the contractor has been told why.');
    }

    /** Mobilisation advance to the contractor; recovered pro-rata from RA bills. */
    public function payAdvance(Request $request, WorkOrder $workOrder)
    {
        abort_unless($request->user()->hasPermission('payables.create'), 403);
        abort_unless($workOrder->status === 'approved', 422, 'Advances are paid on issued work orders only.');
        $left = round($workOrder->advanceAmount() - $workOrder->advancePaid(), 2);
        abort_unless($left > 0, 422, 'The full advance has already been paid.');
        $data = $request->validate(['payment_date' => 'required|date|before_or_equal:today', 'amount' => 'required|numeric|min:1|max:' . $left,
            'mode' => 'required|in:NEFT,RTGS,IMPS,UPI,Cheque,Cash', 'reference' => 'nullable|required_unless:mode,Cash|string|max:80', 'bank_account_id' => 'nullable|exists:accounts,id'],
            ['amount.max' => 'More than the advance still due (' . inr($left) . ').', 'reference.required_unless' => 'Enter the UTR / cheque number.']);
        SubcontractPayment::create($data + ['work_order_id' => $workOrder->id, 'ra_bill_id' => null, 'created_by' => auth()->id()]);
        $workOrder->vendor?->user?->notify(new AppNotification('approved', 'Advance paid on ' . $workOrder->wo_no, inr($data['amount']) . ' · ' . $data['mode'] . ' ' . ($data['reference'] ?? ''), route('vendor.work-orders.show', $workOrder)));

        return back()->with('success', 'Advance of ' . inr($data['amount']) . ' paid on ' . $workOrder->wo_no . '. It is recovered from the RA bills.');
    }

    public function payRa(Request $request, RaBill $raBill)
    {
        abort_unless($request->user()->hasPermission('payables.create'), 403);
        abort_unless($raBill->isPayable(), 422, 'This bill is not ready for payment.');
        $data = $request->validate(['payment_date' => 'required|date|before_or_equal:today', 'amount' => 'required|numeric|min:1|max:' . $raBill->balance(),
            'mode' => 'required|in:NEFT,RTGS,IMPS,UPI,Cheque,Cash', 'reference' => 'nullable|required_unless:mode,Cash|string|max:80', 'bank_account_id' => 'nullable|exists:accounts,id'],
            ['amount.max' => 'More than the balance (' . inr($raBill->balance()) . ').', 'reference.required_unless' => 'Enter the UTR / cheque number.']);
        $raBill->payments()->create($data + ['created_by' => auth()->id()]);
        $raBill->refreshPaid();
        $raBill->workOrder->vendor?->user?->notify(new AppNotification('approved', 'Payment recorded for ' . $raBill->ra_no, inr($data['amount']) . ' · ' . $data['mode'] . ' ' . ($data['reference'] ?? ''), route('vendor.work-orders.show', $raBill->work_order_id)));

        return back()->with('success', 'Payment of ' . inr($data['amount']) . ' recorded against ' . $raBill->ra_no . '.');
    }
}
