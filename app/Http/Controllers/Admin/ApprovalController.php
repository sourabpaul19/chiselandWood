<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessRole;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\Company;
use App\Models\User;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Approvals inbox (what is waiting for me), request detail with the decision trail,
 * and the approval rule setup (who approves what, above which amount).
 */
class ApprovalController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $tab = in_array($request->tab, ['mine', 'pending', 'mine_requested', 'decided'], true) ? $request->tab : 'mine';
        $seeAll = $user->hasPermission('approvals.view');
        if (!$seeAll && in_array($tab, ['pending', 'decided'], true)) {
            $tab = 'mine';
        }

        $q = match ($tab) {
            'mine' => $this->approvals->inboxQuery($user),
            'pending' => ApprovalRequest::where('status', 'pending'),
            'mine_requested' => ApprovalRequest::where('requested_by', $user->id),
            'decided' => ApprovalRequest::whereIn('status', ['approved', 'rejected', 'cancelled']),
        };
        $q->with(['requester', 'company', 'actions.user'])
            ->when($request->filled('type'), fn ($w) => $w->where('document_type', $request->type))
            ->when(\App\Support\CompanyContext::filterId(), fn ($w, $id) => $w->where('company_id', $id))
            ->orderByRaw("status = 'pending' DESC")->latest('id');

        $base = ApprovalRequest::query()->when(\App\Support\CompanyContext::filterId(), fn ($w, $id) => $w->where('company_id', $id));

        return view('admin.approvals.index', [
            'tab' => $tab,
            'requests' => $q->paginate(20)->withQueryString(),
            'counts' => [
                'mine' => $this->approvals->pendingCount($user),
                'pending' => (clone $base)->where('status', 'pending')->count(),
                'mine_requested' => (clone $base)->where('requested_by', $user->id)->count(),
                'decided' => (clone $base)->whereIn('status', ['approved', 'rejected', 'cancelled'])->count(),
            ],
            'stats' => [
                'pending_value' => (clone $base)->where('status', 'pending')->sum('amount'),
                'approved_30' => (clone $base)->where('status', 'approved')->where('decided_at', '>=', now()->subDays(30))->count(),
                'rejected_30' => (clone $base)->where('status', 'rejected')->where('decided_at', '>=', now()->subDays(30))->count(),
                'avg_hours' => (clone $base)->whereNotNull('decided_at')->where('status', 'approved')
                    ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, created_at, decided_at)) m')->value('m'),
                'oldest' => (clone $base)->where('status', 'pending')->min('created_at'),
            ],
            'service' => $this->approvals,
            'seeAll' => $seeAll,
        ]);
    }

    /** Requester, an approver of any step, or someone allowed to see every approval. */
    private function authorizeView(ApprovalRequest $req): void
    {
        $user = auth()->user();
        if ($user->hasPermission('approvals.view') || $req->requested_by === $user->id) {
            return;
        }
        foreach ($req->steps ?? [] as $s) {
            if ((!empty($s['user_id']) && (int) $s['user_id'] === $user->id) || (!empty($s['role_id']) && (int) $s['role_id'] === (int) $user->access_role_id)) {
                return;
            }
        }
        abort(403, 'This approval is not addressed to you.');
    }

    public function show(ApprovalRequest $approval)
    {
        $this->authorizeView($approval);
        $approval->load(['actions.user', 'requester', 'company', 'rule']);

        return view('admin.approvals.show', [
            'req' => $approval,
            'doc' => $approval->document(),
            'canAct' => $this->approvals->canAct($approval, auth()->user()),
            'canOverride' => auth()->user()->isSuperAdmin(),
            'roles' => AccessRole::pluck('name', 'id'),
            'users' => User::pluck('name', 'id'),
            'approvers' => $approval->status === 'pending' ? $this->approvals->approversFor($approval) : collect(),
        ]);
    }

    public function decide(Request $request, ApprovalRequest $approval)
    {
        $data = $request->validate(['decision' => 'required|in:approved,rejected', 'comment' => 'nullable|string|max:1000']);
        $this->approvals->decide($approval, $request->user(), $data['decision'], $data['comment'] ?? null);
        $approval->refresh();

        $msg = match ($approval->status) {
            'approved' => $approval->title . ' is fully approved.',
            'rejected' => $approval->title . ' was rejected.',
            default => 'Step approved - now waiting for ' . ($approval->currentStep()['label'] ?? 'the next approver') . '.',
        };
        $back = $request->input('back') === 'document' ? ($approval->documentUrl() ?? route('admin.approvals.show', $approval)) : route('admin.approvals.show', $approval);

        return redirect($back)->with('success', $msg);
    }

    public function cancel(Request $request, ApprovalRequest $approval)
    {
        abort_unless($approval->requested_by === $request->user()->id || $request->user()->isSuperAdmin(), 403);
        $this->approvals->cancel($approval, $request->user());

        return redirect()->route('admin.approvals.show', $approval)->with('success', 'Approval request withdrawn.');
    }

    /* ------------------------------ Rules ------------------------------ */

    public function rules()
    {
        return view('admin.approvals.rules', [
            'rules' => ApprovalRule::with(['steps.role', 'steps.user', 'company'])->orderBy('document_type')->orderBy('min_amount')->get(),
            'roles' => AccessRole::orderByDesc('is_super')->orderBy('name')->get(['id', 'name']),
            'users' => User::where('role', 'admin')->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'companies' => Company::orderBy('code')->get(['id', 'code', 'legal_name']),
            'types' => ApprovalRule::DOCUMENT_TYPES,
        ]);
    }

    public function storeRule(Request $request)
    {
        $data = $this->validateRule($request);
        DB::transaction(function () use ($data) {
            $rule = ApprovalRule::create($data['rule']);
            $this->saveSteps($rule, $data['steps']);
        });

        return redirect()->route('admin.approval-rules.index')->with('success', 'Approval rule "' . $data['rule']['name'] . '" added.');
    }

    public function updateRule(Request $request, ApprovalRule $approvalRule)
    {
        $data = $this->validateRule($request);
        DB::transaction(function () use ($approvalRule, $data) {
            $approvalRule->update($data['rule']);
            $approvalRule->steps()->delete();
            $this->saveSteps($approvalRule, $data['steps']);
        });

        return redirect()->route('admin.approval-rules.index')->with('success', 'Approval rule "' . $approvalRule->name . '" saved. Requests already open keep their original steps.');
    }

    public function destroyRule(ApprovalRule $approvalRule)
    {
        $approvalRule->delete();

        return redirect()->route('admin.approval-rules.index')->with('success', 'Approval rule removed. Matching documents are now approved without review.');
    }

    private function validateRule(Request $request): array
    {
        $steps = collect($request->input('steps', []))->filter(fn ($s) => !empty($s['access_role_id']) || !empty($s['user_id']))->values();
        $request->merge(['steps' => $steps->all()]);
        $data = $request->validate([
            'document_type' => ['required', Rule::in(array_keys(ApprovalRule::DOCUMENT_TYPES))],
            'name' => 'required|string|max:255',
            'company_id' => 'nullable|exists:companies,id',
            'min_amount' => 'nullable|numeric|min:0',
            'steps' => 'required|array|min:1|max:6',
            'steps.*.access_role_id' => 'nullable|exists:access_roles,id',
            'steps.*.user_id' => 'nullable|exists:users,id',
            'steps.*.min_amount' => 'nullable|numeric|min:0',
            'steps.*.label' => 'nullable|string|max:80',
        ], ['steps.required' => 'Add at least one approval step (a role or a person).']);

        return [
            'rule' => ['document_type' => $data['document_type'], 'name' => $data['name'], 'company_id' => $data['company_id'] ?? null,
                'min_amount' => (float) ($data['min_amount'] ?? 0), 'is_active' => $request->boolean('is_active')],
            'steps' => $data['steps'],
        ];
    }

    private function saveSteps(ApprovalRule $rule, array $steps): void
    {
        foreach (array_values($steps) as $i => $s) {
            $rule->steps()->create([
                'sequence' => $i + 1,
                'access_role_id' => !empty($s['user_id']) ? null : ($s['access_role_id'] ?? null),
                'user_id' => $s['user_id'] ?? null,
                'min_amount' => (float) ($s['min_amount'] ?? 0),
                'label' => $s['label'] ?? null,
            ]);
        }
    }
}
