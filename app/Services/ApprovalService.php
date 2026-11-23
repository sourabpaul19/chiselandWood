<?php

namespace App\Services;

use App\Models\AccessRole;
use App\Models\ApprovalAction;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approval workflow engine.
 *
 *   submit($type, $doc)  - finds the active rule for the document, keeps the steps whose amount threshold applies,
 *                          opens a request and notifies the first approvers. No matching rule -> approved at once.
 *   decide($req, $user, 'approved'|'rejected', $comment) - records the step; on the last approval (or any
 *                          rejection) updates the document and tells the requester.
 *
 * Super Admins may decide any step (recorded as an override).
 */
class ApprovalService
{
    /** @return ApprovalRequest|null  null when no approval is needed (document approved immediately) */
    public function submit(string $type, $document, ?User $by = null): ?ApprovalRequest
    {
        $by ??= auth()->user();
        $amount = $this->amountOf($type, $document);
        $companyId = $document->company_id ?? ($document->estimate->company_id ?? null);

        // An open request for the same document is reused.
        $open = ApprovalRequest::where('document_type', $type)->where('document_id', $document->id)->where('status', 'pending')->first();
        if ($open) {
            return $open;
        }

        $rule = ApprovalRule::with('steps')->where('document_type', $type)->where('is_active', true)
            ->where('min_amount', '<=', $amount)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
            ->orderByRaw('company_id IS NULL')       // company-specific rule wins
            ->orderByDesc('min_amount')
            ->first();

        $steps = $rule ? $rule->steps->filter(fn ($s) => $amount >= (float) $s->min_amount)->values() : collect();
        if ($steps->isEmpty()) {
            $this->applyOutcome($type, $document, 'approved');

            return null;
        }

        $resolved = $steps->map(fn ($s, $i) => [
            'sequence' => $i + 1, 'role_id' => $s->access_role_id, 'user_id' => $s->user_id,
            'label' => $s->label ?: ($s->role?->name ?? $s->user?->name ?? 'Approval'),
        ])->all();

        $req = DB::transaction(function () use ($type, $document, $amount, $companyId, $rule, $resolved, $by) {
            $req = ApprovalRequest::create([
                'document_type' => $type, 'document_id' => $document->id, 'title' => $this->titleOf($type, $document),
                'amount' => $amount, 'company_id' => $companyId, 'approval_rule_id' => $rule->id, 'steps' => $resolved,
                'current_step' => 1, 'status' => 'pending', 'requested_by' => $by?->id,
            ]);
            ApprovalAction::create(['approval_request_id' => $req->id, 'step' => 0, 'user_id' => $by?->id, 'action' => 'submitted']);
            $this->applyOutcome($type, $document, 'pending');

            return $req;
        });

        $this->notifyApprovers($req);

        return $req;
    }

    public function decide(ApprovalRequest $req, User $user, string $decision, ?string $comment = null): ApprovalRequest
    {
        if ($req->status !== 'pending') {
            throw ValidationException::withMessages(['approval' => 'This request has already been ' . $req->status . '.']);
        }
        $step = $req->currentStep();
        $mine = $this->canAct($req, $user);
        $override = !$mine && $user->isSuperAdmin();
        if (!$mine && !$override) {
            throw ValidationException::withMessages(['approval' => 'This step is waiting for ' . ($step['label'] ?? 'another approver') . '.']);
        }
        if ($decision === 'rejected' && trim((string) $comment) === '') {
            throw ValidationException::withMessages(['comment' => 'Please give a reason for rejecting.']);
        }
        if ($req->requested_by === $user->id && !$user->isSuperAdmin()) {
            throw ValidationException::withMessages(['approval' => 'You cannot approve your own request.']);
        }

        DB::transaction(function () use ($req, $user, $decision, $comment, $override) {
            ApprovalAction::create(['approval_request_id' => $req->id, 'step' => $req->current_step, 'user_id' => $user->id,
                'action' => $decision, 'comment' => $comment, 'is_override' => $override]);

            $last = $req->current_step >= count($req->steps);
            if ($decision === 'rejected' || $last) {
                $req->update(['status' => $decision, 'decided_at' => now()]);
                if ($doc = $req->document()) {
                    $this->applyOutcome($req->document_type, $doc, $decision);
                }
            } else {
                $req->update(['current_step' => $req->current_step + 1]);
            }
        });

        AuditLog::record('approval', $req->title . ' — step ' . ($step['label'] ?? $req->current_step) . ': ' . $decision . ($override ? ' (override)' : ''),
            $req, ['decision' => $decision, 'comment' => $comment]);

        $req->refresh();
        if ($req->status === 'pending') {
            $this->notifyApprovers($req);
        } elseif ($req->requester && $req->requester->id !== $user->id) {
            $req->requester->notify(new AppNotification($req->status, $req->title . ' was ' . $req->status,
                $user->name . ($comment ? ': “' . $comment . '”' : ''), $req->documentUrl(), true));
        }

        return $req;
    }

    public function cancel(ApprovalRequest $req, User $user): void
    {
        if ($req->status === 'pending') {
            $req->update(['status' => 'cancelled', 'decided_at' => now()]);
            ApprovalAction::create(['approval_request_id' => $req->id, 'step' => $req->current_step, 'user_id' => $user->id, 'action' => 'cancelled']);
        }
    }

    /** Is $user an approver for the request's current step? */
    public function canAct(ApprovalRequest $req, User $user): bool
    {
        if ($req->status !== 'pending' || $user->role !== 'admin') {
            return false;
        }
        $step = $req->currentStep();
        if (!$step) {
            return false;
        }
        if (!empty($step['user_id'])) {
            return (int) $step['user_id'] === $user->id;
        }

        return !empty($step['role_id']) && (int) $step['role_id'] === (int) $user->access_role_id;
    }

    /** Pending requests the user can act on (Super Admins see all pending). */
    public function inboxQuery(User $user)
    {
        $q = ApprovalRequest::where('status', 'pending');
        if ($user->isSuperAdmin()) {
            return $q;
        }
        // steps JSON is small; filter in PHP for portability (MariaDB JSON support varies)
        $ids = (clone $q)->get()->filter(fn ($r) => $this->canAct($r, $user))->pluck('id');

        return ApprovalRequest::whereIn('id', $ids);
    }

    public function pendingCount(User $user): int
    {
        return $this->inboxQuery($user)->count();
    }

    /** Latest request for a document (for showing its status on the document page). */
    public function latestFor(string $type, int $id): ?ApprovalRequest
    {
        return ApprovalRequest::with('actions.user')->where('document_type', $type)->where('document_id', $id)->latest('id')->first();
    }

    /** Who should be told about the current step. */
    public function approversFor(ApprovalRequest $req)
    {
        $step = $req->currentStep();
        if (!$step) {
            return collect();
        }
        if (!empty($step['user_id'])) {
            return User::where('id', $step['user_id'])->where('status', 'active')->get();
        }
        $users = User::where('role', 'admin')->where('status', 'active')->where('access_role_id', $step['role_id'])->get();
        if ($users->isEmpty()) {
            // Nobody holds the role yet - send it to the Super Admins so the document is not stuck.
            $users = User::where('role', 'admin')->where('status', 'active')
                ->whereIn('access_role_id', AccessRole::where('is_super', true)->pluck('id'))->get();
        }

        return $users;
    }

    private function notifyApprovers(ApprovalRequest $req): void
    {
        $step = $req->currentStep();
        foreach ($this->approversFor($req) as $u) {
            if ($u->id === $req->requested_by) {
                continue;
            }
            $u->notify(new AppNotification('approval', $req->title . ' needs your approval',
                ($step['label'] ?? 'Approval') . ' · ' . inr($req->amount), route('admin.approvals.show', $req), true));
        }
    }

    private function amountOf(string $type, $doc): float
    {
        return (float) match ($type) {
            'purchase_order' => $doc->total_amount,
            'expense' => $doc->amount,
            'estimate' => $doc->selling_value,
            'variation' => abs((float) $doc->amount),
            'indent' => $doc->estimated_value,
            'work_order' => $doc->value,
            'vendor_bill' => $doc->total,
            default => $doc->amount ?? 0,
        };
    }

    private function titleOf(string $type, $doc): string
    {
        return match ($type) {
            'purchase_order' => 'Purchase order ' . $doc->po_number . (($v = $doc->vendor?->user?->name ?? $doc->vendor?->contact_person) ? ' · ' . $v : ''),
            'expense' => 'Expense ' . $doc->expense_number . ($doc->category ? ' · ' . $doc->category->name : ''),
            'work_order' => 'Work order ' . $doc->wo_no . ' · ' . ($doc->vendor?->displayName() ?? '') . ' · ' . ($doc->project?->name ?? ''),
            'indent' => 'Indent ' . $doc->indent_no . ($doc->project ? ' · ' . $doc->project->name : '') . ($doc->has_over_budget ? ' · OVER BUDGET' : ''),
            'vendor_bill' => 'Supplier bill ' . $doc->bill_no . ' · ' . ($doc->vendor?->displayName() ?? '') . ' inv ' . $doc->vendor_invoice_no . ($doc->match_status === 'mismatch' ? ' · MISMATCH' : ''),
            'variation' => 'Variation ' . $doc->variation_no . ' · ' . $doc->title . ' (' . ($doc->contract?->contract_no ?? '') . ')',
            'estimate' => 'Estimate ' . $doc->estimate->estimate_no . ' V' . $doc->version_no . ' · ' . $doc->estimate->title,
            default => ucfirst($type) . ' #' . $doc->id,
        };
    }

    /** Write the outcome back to the document. */
    private function applyOutcome(string $type, $doc, string $outcome): void
    {
        if ($doc instanceof PurchaseOrder) {
            // A PO stays "draft" while it waits; approval moves it on, rejection keeps it as an editable draft.
            if ($outcome === 'approved' && $doc->status === 'draft') {
                $doc->update(['status' => 'approved']);
            }
        } elseif ($doc instanceof Expense) {
            $doc->update(['approval_status' => $outcome, 'is_approved' => $outcome === 'approved']);
        } elseif ($doc instanceof \App\Models\MaterialIndent || $doc instanceof \App\Models\VendorBill || $doc instanceof \App\Models\WorkOrder) {
            $doc->update(['status' => $outcome]);
            if ($doc instanceof \App\Models\WorkOrder && $outcome === 'approved') {
                $doc->vendor?->user?->notify(new AppNotification('task', 'Work order ' . $doc->wo_no . ' issued - ' . ($doc->project?->name ?? ''), inr($doc->value) . ' + GST', route('vendor.work-orders.show', $doc)));
            }
        } elseif ($doc instanceof \App\Models\Variation) {
            $doc->update(['status' => $outcome, 'approved_at' => $outcome === 'approved' ? now() : null]);
            if ($outcome === 'approved' && (int) $doc->time_impact_days !== 0 && $doc->project) {
                $due = $doc->contract?->revisedCompletion();
                if ($due) {
                    $doc->project->update(['revised_end_date' => $due]);
                }
            }
        } elseif ($doc instanceof \App\Models\EstimateVersion) {
            $est = $doc->estimate;
            if ($outcome === 'pending') {
                $doc->update(['status' => 'in_approval', 'locked_at' => now()]);
                $est->update(['status' => 'in_approval']);
            } elseif ($outcome === 'approved') {
                $est->versions()->where('id', '!=', $doc->id)->update(['is_final' => false]);
                $doc->update(['status' => 'approved', 'is_final' => true, 'locked_at' => $doc->locked_at ?? now()]);
                $est->update(['status' => 'approved', 'approved_version_id' => $doc->id]);
            } else {
                $doc->update(['status' => 'rejected', 'locked_at' => null]);
                $est->update(['status' => 'draft']);
            }
        }
    }
}
