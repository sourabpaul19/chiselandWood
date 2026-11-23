<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\CostCode;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Models\ProjectWbs;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Expenses, tagged to project -> WBS line -> cost code, and routed through the approval rules
 * (by default ₹10,000+ needs Accounts, ₹50,000+ also the Director).
 */
class ExpenseController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request)
    {
        $q = Expense::with(['category', 'project:id,name,project_id', 'wbs:id,code,name', 'costCode:id,code,name'])
            ->when($request->filled('status'), fn ($w) => $w->where('approval_status', $request->status))
            ->when($request->filled('project'), fn ($w) => $request->project === 'none' ? $w->whereNull('project_id') : $w->where('project_id', $request->project))
            ->when($request->filled('cost_code'), fn ($w) => $w->where('cost_code_id', $request->cost_code))
            ->when($request->filled('category'), fn ($w) => $w->where('expense_category_id', $request->category))
            ->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('expense_number', 'like', '%' . $request->q . '%')->orWhere('note', 'like', '%' . $request->q . '%')))
            ->latest('expense_date')->latest('id');

        $month = Expense::whereBetween('expense_date', [now()->startOfMonth(), now()->endOfMonth()])->where('approval_status', '!=', 'rejected');

        return view('admin.expenses.index', [
            'expenses' => $q->paginate(20)->withQueryString(),
            'stats' => [
                'month' => (clone $month)->sum('amount'),
                'month_count' => (clone $month)->count(),
                'pending' => Expense::where('approval_status', 'pending')->sum('amount'),
                'pending_count' => Expense::where('approval_status', 'pending')->count(),
                'project_share' => ($t = (clone $month)->sum('amount')) > 0 ? round((clone $month)->whereNotNull('project_id')->sum('amount') / $t * 100) : null,
                'rejected' => Expense::where('approval_status', 'rejected')->count(),
            ],
            'requests' => ApprovalRequest::where('document_type', 'expense')->latest('id')->get()->keyBy('document_id'),
            'categories' => ExpenseCategory::orderBy('name')->get(['id', 'name']),
            'projects' => Project::orderBy('name')->get(['id', 'name', 'project_id']),
            'costCodes' => CostCode::options(),
        ]);
    }

    public function create()
    {
        return view('admin.expenses.create', $this->formData(new Expense(['expense_date' => now()->toDateString()])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $expense = DB::transaction(fn () => Expense::create($data + [
            'expense_number' => $this->nextNumber(),
            'is_approved' => 0,
            'approval_status' => 'pending',
            'created_by' => auth()->id(),
        ]));

        $req = $this->approvals->submit('expense', $expense->fresh(['category']));

        return redirect()->route('admin.expenses.index')->with('success', $req
            ? $expense->expense_number . ' saved and sent for approval (' . ($req->currentStep()['label'] ?? 'approver') . ').'
            : $expense->expense_number . ' saved - approved automatically (below the approval limit).');
    }

    public function show(Expense $expense)
    {
        return redirect()->route('admin.expenses.edit', $expense);
    }

    public function edit(Expense $expense)
    {
        return view('admin.expenses.create', $this->formData($expense) + [
            'approval' => $this->approvals->latestFor('expense', $expense->id),
            'canDecide' => ($r = $this->approvals->latestFor('expense', $expense->id)) && ($this->approvals->canAct($r, auth()->user()) || auth()->user()->isSuperAdmin()),
        ]);
    }

    public function update(Request $request, Expense $expense)
    {
        if ($expense->approval_status === 'approved' && !auth()->user()->isSuperAdmin()) {
            return back()->with('error', 'Approved expenses are locked. Ask a Super Admin to change it.');
        }
        $data = $this->validated($request);
        $amountChanged = (float) $data['amount'] !== (float) $expense->amount;
        $expense->update($data);

        // A rejected expense, or a pending one whose amount changed, goes back through approval.
        if ($expense->approval_status === 'rejected' || ($expense->approval_status === 'pending' && $amountChanged)) {
            ApprovalRequest::where('document_type', 'expense')->where('document_id', $expense->id)->where('status', 'pending')
                ->get()->each(fn ($r) => $this->approvals->cancel($r, auth()->user()));
            $expense->update(['approval_status' => 'pending', 'is_approved' => 0]);
            $req = $this->approvals->submit('expense', $expense->fresh(['category']));

            return redirect()->route('admin.expenses.edit', $expense)->with('success', $req ? 'Saved and re-submitted for approval.' : 'Saved and approved.');
        }

        return redirect()->route('admin.expenses.edit', $expense)->with('success', $expense->expense_number . ' updated.');
    }

    public function submitApproval(Expense $expense)
    {
        if ($expense->approval_status === 'approved') {
            return back()->with('error', 'This expense is already approved.');
        }
        $expense->update(['approval_status' => 'pending', 'is_approved' => 0]);
        $req = $this->approvals->submit('expense', $expense->fresh(['category']));

        return back()->with('success', $req ? 'Sent for approval.' : 'Approved (below the approval limit).');
    }

    public function destroy(Expense $expense)
    {
        if ($expense->approval_status === 'approved' && !auth()->user()->isSuperAdmin()) {
            return back()->with('error', 'Approved expenses cannot be deleted. Ask a Super Admin.');
        }
        ApprovalRequest::where('document_type', 'expense')->where('document_id', $expense->id)->where('status', 'pending')
            ->get()->each(fn ($r) => $this->approvals->cancel($r, auth()->user()));
        $expense->delete();

        return redirect()->route('admin.expenses.index')->with('success', 'Expense deleted.');
    }

    private function formData(Expense $expense): array
    {
        return [
            'expense' => $expense,
            'categories' => ExpenseCategory::where('status', 1)->orderBy('name')->get(),
            'projects' => Project::orderBy('name')->get(['id', 'name', 'project_id']),
            'costCodes' => CostCode::options(),
            'wbsLines' => $expense->project_id ? ProjectWbs::where('project_id', $expense->project_id)->where('status', 'active')->orderBy('sort')->get() : collect(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'expense_category_id' => 'required|exists:expense_categories,id',
            'expense_date' => 'required|date|before_or_equal:today',
            'amount' => 'required|numeric|min:0.01|max:999999999',
            'payment_method' => 'nullable|string|max:50',
            'note' => 'nullable|string|max:2000',
            'project_id' => 'nullable|exists:projects,id',
            'wbs_id' => ['nullable', Rule::exists('project_wbs', 'id')->where('project_id', $request->project_id)],
            'cost_code_id' => 'nullable|exists:cost_codes,id',
        ], ['wbs_id.exists' => 'That WBS line belongs to a different project.']);

        // A WBS line carries a default cost code.
        if (!empty($data['wbs_id']) && empty($data['cost_code_id'])) {
            $data['cost_code_id'] = ProjectWbs::find($data['wbs_id'])->cost_code_id;
        }
        if (empty($data['project_id'])) {
            $data['wbs_id'] = null;
        }

        return $data;
    }

    private function nextNumber(): string
    {
        $prefix = 'EXP-' . now()->format('ym') . '-';
        $last = Expense::withoutGlobalScope('company')->where('expense_number', 'like', $prefix . '%')->lockForUpdate()->max('expense_number');

        return $prefix . str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }
}
