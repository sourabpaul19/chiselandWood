<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\Variation;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Variation management (blueprint §44). A variation changes the contract value only once approved;
 * work on it may start before approval only when the contract's rules allow it.
 */
class VariationController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request)
    {
        $q = Variation::with(['contract.client.user', 'project'])
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->when($request->filled('contract'), fn ($w) => $w->where('contract_id', $request->contract))
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%' . $request->q . '%')->orWhere('variation_no', 'like', '%' . $request->q . '%')))
            ->orderByRaw("FIELD(status, 'pending', 'draft', 'approved', 'rejected', 'withdrawn')")->latest('id');
        $all = Variation::query();

        return view('admin.variations.index', [
            'variations' => $q->paginate(20)->withQueryString(),
            'counts' => Variation::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'stats' => [
                'approved' => (float) (clone $all)->where('status', 'approved')->sum('amount'),
                'pending' => (float) (clone $all)->where('status', 'pending')->sum('amount'),
                'pending_n' => (clone $all)->where('status', 'pending')->count(),
                'unapproved_work' => (clone $all)->where('status', 'pending')->where('execution_allowed', true)->count(),
                'days' => (int) (clone $all)->where('status', 'approved')->sum('time_impact_days'),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $contract = Contract::with('project.wbs')->findOrFail($request->contract);
        abort_unless($contract->status === 'active', 422, 'Variations can only be raised on an active contract.');

        return view('admin.variations.form', ['variation' => new Variation(['contract_id' => $contract->id, 'requested_on' => today(), 'reason' => 'client_request']), 'contract' => $contract]);
    }

    public function store(Request $request)
    {
        $contract = Contract::findOrFail($request->contract_id);
        $v = Variation::create($this->validated($request, $contract) + ['contract_id' => $contract->id, 'project_id' => $contract->project_id,
            'company_id' => $contract->company_id, 'status' => 'draft']);

        return $this->afterSave($request, $v, 'created');
    }

    public function show(Variation $variation)
    {
        $variation->load(['contract.client.user', 'project', 'wbs', 'creator']);
        $approval = $this->approvals->latestFor('variation', $variation->id);

        return view('admin.variations.show', [
            'v' => $variation,
            'approval' => $approval,
            'canDecide' => $approval && ($this->approvals->canAct($approval, auth()->user()) || auth()->user()->isSuperAdmin()),
        ]);
    }

    public function edit(Variation $variation)
    {
        abort_unless(in_array($variation->status, ['draft', 'rejected'], true), 422, 'Only draft or rejected variations can be edited.');

        return view('admin.variations.form', ['variation' => $variation, 'contract' => $variation->contract->load('project.wbs')]);
    }

    public function update(Request $request, Variation $variation)
    {
        abort_unless(in_array($variation->status, ['draft', 'rejected'], true), 422, 'Only draft or rejected variations can be edited.');
        $variation->update($this->validated($request, $variation->contract) + ['status' => 'draft']);

        return $this->afterSave($request, $variation, 'updated');
    }

    public function submit(Variation $variation)
    {
        if (!in_array($variation->status, ['draft', 'rejected'], true)) {
            return back()->with('error', 'This variation is already ' . $variation->status . '.');
        }
        $req = $this->approvals->submit('variation', $variation->fresh('contract'));

        return redirect()->route('admin.variations.show', $variation)->with('success', $req
            ? $variation->variation_no . ' sent for approval - waiting for ' . ($req->currentStep()['label'] ?? 'the approver') . '.'
            : $variation->variation_no . ' approved (no approval rule applies). Contract value is now ' . inr($variation->contract->revisedValue()) . '.');
    }

    public function withdraw(Variation $variation)
    {
        $open = ApprovalRequest::where('document_type', 'variation')->where('document_id', $variation->id)->where('status', 'pending')->first();
        if ($open) {
            $this->approvals->cancel($open, auth()->user());
        }
        abort_if($variation->status === 'approved', 422, 'An approved variation cannot be withdrawn - raise an omission variation instead.');
        $variation->update(['status' => 'withdrawn', 'execution_allowed' => false]);

        return redirect()->route('admin.variations.show', $variation)->with('success', 'Variation withdrawn.');
    }

    public function destroy(Variation $variation)
    {
        abort_unless($variation->status === 'draft', 422, 'Only drafts can be deleted.');
        $contract = $variation->contract_id;
        $variation->delete();

        return redirect()->route('admin.contracts.show', $contract)->with('success', 'Draft variation deleted.');
    }

    private function afterSave(Request $request, Variation $v, string $verb)
    {
        if ($request->boolean('submit')) {
            return $this->submit($v);
        }

        return redirect()->route('admin.variations.show', $v)->with('success', $v->variation_no . ' ' . $verb . ' as draft.');
    }

    private function validated(Request $request, Contract $contract): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'reason' => ['required', Rule::in(array_keys(Variation::REASONS))],
            'requested_by_name' => 'nullable|string|max:255',
            'requested_on' => 'nullable|date',
            'amount' => 'required|numeric|min:-99999999999|max:99999999999|not_in:0',
            'cost_estimate' => 'nullable|numeric|min:0',
            'time_impact_days' => 'nullable|integer|min:-365|max:365',
            'wbs_id' => ['nullable', Rule::exists('project_wbs', 'id')->where('project_id', $contract->project_id)],
            'client_approval_ref' => 'nullable|string|max:120',
        ], ['amount.not_in' => 'Enter the value of the change (negative for an omission).']);

        if ($data['reason'] === 'omission' && $data['amount'] > 0) {
            $data['amount'] = -$data['amount'];
        }
        $data['time_impact_days'] = (int) ($data['time_impact_days'] ?? 0);
        $data['client_approved'] = $request->boolean('client_approved');
        $data['execution_allowed'] = $request->boolean('execution_allowed');
        if ($data['execution_allowed'] && !$contract->allow_variation_before_approval) {
            throw ValidationException::withMessages(['execution_allowed' => 'This contract does not allow work on a variation before it is approved (see the contract\'s variation rules).']);
        }

        return $data;
    }
}
