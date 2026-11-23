<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Drawing;
use App\Models\DrawingRevision;
use App\Models\InventoryItem;
use App\Models\MaterialApproval;
use App\Models\Project;
use App\Models\Rfi;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Design control (blueprint §24-26): drawing register with revisions (only the latest approved revision is current),
 * RFIs, and material approvals (designer, then client on the client portal).
 */
class DesignController extends Controller
{
    /* ============================== Drawings ============================== */

    public function drawings(Request $request)
    {
        $project = Project::find($request->project);
        $q = Drawing::with(['project', 'current', 'revisions.designer'])->when($project, fn ($w) => $w->where('project_id', $project->id))
            ->when($request->filled('discipline'), fn ($w) => $w->where('discipline', $request->discipline))->orderBy('project_id')->orderBy('drawing_no');

        return view('admin.design.drawings', [
            'drawings' => $q->get(), 'project' => $project,
            'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'designers' => User::where('role', 'admin')->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'pending' => DrawingRevision::with('drawing.project')->where('status', 'submitted')->latest()->get(),
        ]);
    }

    public function storeDrawing(Request $request)
    {
        $data = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'drawing_no' => ['required', 'string', 'max:40', Rule::unique('drawings')->where('project_id', $request->project_id)],
            'title' => 'required|string|max:255',
            'discipline' => ['nullable', Rule::in(Drawing::DISCIPLINES)],
        ], ['drawing_no.unique' => 'That drawing number already exists on this project - upload a new revision instead.']);
        $d = Drawing::create($data);
        $this->addRevision($request, $d);

        return redirect()->route('admin.drawings.index', ['project' => $d->project_id])->with('success', $d->drawing_no . ' registered with revision ' . $request->revision . ' - waiting for approval.');
    }

    public function storeRevision(Request $request, Drawing $drawing)
    {
        $this->addRevision($request, $drawing);

        return back()->with('success', 'Revision ' . $request->revision . ' of ' . $drawing->drawing_no . ' submitted for approval. The current revision stays in use until this one is approved.');
    }

    private function addRevision(Request $request, Drawing $d): DrawingRevision
    {
        $data = $request->validate([
            'revision' => ['required', 'string', 'max:10', Rule::unique('drawing_revisions')->where('drawing_id', $d->id)],
            'revision_date' => 'required|date|before_or_equal:today',
            'designer_id' => 'nullable|exists:users,id',
            'change_note' => 'nullable|string|max:500',
            'file' => 'required|file|max:30720|mimes:pdf,dwg,dxf,jpg,jpeg,png',
        ], ['revision.unique' => 'That revision already exists.', 'file.required' => 'Attach the drawing file.']);
        $f = $request->file('file');

        return $d->revisions()->create(['revision' => strtoupper($data['revision']), 'revision_date' => $data['revision_date'], 'designer_id' => $data['designer_id'] ?? auth()->id(),
            'change_note' => $data['change_note'] ?? null, 'path' => $f->store('drawings/' . $d->project_id, 'local'), 'original_name' => $f->getClientOriginalName(), 'status' => 'submitted']);
    }

    /** Approve -> becomes current, earlier approved revisions are superseded (never treated as current). */
    public function reviewRevision(Request $request, DrawingRevision $revision)
    {
        abort_unless($revision->status === 'submitted', 422, 'Already ' . $revision->status . '.');
        $data = $request->validate(['decision' => 'required|in:approved,rejected', 'review_comment' => 'nullable|required_if:decision,rejected|string|max:500'],
            ['review_comment.required_if' => 'Say why it is rejected.']);
        DB::transaction(function () use ($revision, $data) {
            $revision->update(['status' => $data['decision'], 'review_comment' => $data['review_comment'] ?? null, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
            if ($data['decision'] === 'approved') {
                DrawingRevision::where('drawing_id', $revision->drawing_id)->where('id', '!=', $revision->id)->where('status', 'approved')->update(['status' => 'superseded']);
                $revision->drawing->update(['current_revision_id' => $revision->id]);
            }
        });

        return back()->with('success', $revision->drawing->drawing_no . ' rev ' . $revision->revision . ' ' . $data['decision'] . '.'
            . ($data['decision'] === 'approved' ? ' It is now the current revision; older ones are marked superseded.' : ''));
    }

    public function downloadRevision(DrawingRevision $revision)
    {
        abort_unless($revision->path && Storage::disk('local')->exists($revision->path), 404);
        $name = $revision->drawing->drawing_no . '-' . $revision->revision . ($revision->status === 'superseded' ? '-SUPERSEDED' : ($revision->status !== 'approved' ? '-' . strtoupper($revision->status) : ''))
            . '.' . pathinfo($revision->original_name ?? $revision->path, PATHINFO_EXTENSION);

        return Storage::disk('local')->download($revision->path, $name);
    }

    /* ============================== RFIs ============================== */

    public function rfis(Request $request)
    {
        $q = Rfi::with(['project', 'drawing', 'raiser', 'responsible'])
            ->when($request->filled('project'), fn ($w) => $w->where('project_id', $request->project))
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status), fn ($w) => $w->whereIn('status', ['open', 'under_review', 'answered']))
            ->orderByRaw("FIELD(status, 'open', 'under_review', 'answered', 'closed')")->orderBy('due_date');

        return view('admin.design.rfis', [
            'rfis' => $q->get(),
            'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'drawings' => Drawing::orderBy('drawing_no')->get(['id', 'project_id', 'drawing_no', 'title']),
            'users' => User::where('status', 'active')->whereIn('role', ['admin', 'staff'])->orderBy('name')->get(['id', 'name']),
            'counts' => Rfi::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function storeRfi(Request $request)
    {
        $data = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'drawing_id' => ['nullable', Rule::exists('drawings', 'id')->where('project_id', $request->project_id)],
            'subject' => 'required|string|max:255',
            'question' => 'required|string|max:5000',
            'responsible_user_id' => 'required|exists:users,id',
            'due_date' => 'required|date|after_or_equal:today',
        ]);
        $rfi = Rfi::create($data + ['raised_on' => today(), 'status' => 'open']);
        User::find($data['responsible_user_id'])?->notify(new AppNotification('task', $rfi->rfi_no . ' needs your answer', $rfi->subject . ' · due ' . $rfi->due_date->format('d M'), route('admin.rfis.index')));

        return back()->with('success', $rfi->rfi_no . ' raised.');
    }

    public function updateRfi(Request $request, Rfi $rfi)
    {
        $data = $request->validate(['status' => 'required|in:under_review,answered,closed', 'response' => 'nullable|required_if:status,answered|string|max:5000'],
            ['response.required_if' => 'Write the answer.']);
        $rfi->update($data + ($data['status'] === 'answered' ? ['responded_by' => auth()->id(), 'responded_at' => now()] : []));
        if ($data['status'] === 'answered') {
            $rfi->raiser?->notify(new AppNotification('approved', $rfi->rfi_no . ' answered', \Illuminate\Support\Str::limit($data['response'], 120), route('admin.rfis.index')));
        }

        return back()->with('success', $rfi->rfi_no . ' → ' . Rfi::STATUSES[$data['status']] . '.');
    }

    /* ============================== Material approvals ============================== */

    public function materials(Request $request)
    {
        $q = MaterialApproval::with(['project.client.user', 'item', 'proposer', 'designer', 'clientUser'])
            ->when($request->filled('project'), fn ($w) => $w->where('project_id', $request->project))
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->orderByRaw("FIELD(status, 'proposed', 'sample_submitted', 'designer_approved', 'client_approved', 'rejected')")->latest('id');

        return view('admin.design.materials', [
            'items' => $q->get(),
            'projects' => Project::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'inventory' => InventoryItem::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'counts' => MaterialApproval::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function storeMaterial(Request $request)
    {
        $data = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'inventory_item_id' => 'nullable|exists:inventory_items,id',
            'material' => 'required|string|max:255',
            'brand' => 'nullable|string|max:120',
            'specification' => 'nullable|string|max:500',
            'location_use' => 'nullable|string|max:255',
            'photo' => 'nullable|image|max:8192',
        ]);
        $ma = MaterialApproval::create(collect($data)->except('photo')->all() + ['status' => 'proposed']);
        if ($request->hasFile('photo')) {
            $ma->photos()->create(['path' => $request->file('photo')->store('materials/' . $ma->project_id, 'local'), 'caption' => 'Sample', 'uploaded_by' => auth()->id()]);
        }

        return back()->with('success', $ma->ma_no . ' proposed.');
    }

    /** proposed -> sample submitted -> designer approved (goes to the client portal) | rejected */
    public function advanceMaterial(Request $request, MaterialApproval $material)
    {
        $data = $request->validate(['action' => 'required|in:sample,designer_approve,reject', 'comment' => 'nullable|required_if:action,reject|string|max:500']);
        abort_if($data['action'] !== 'sample' && !$request->user()->hasPermission('design.approve'), 403, 'Only a designer can approve or reject a material.');
        $map = ['sample' => ['proposed', 'sample_submitted'], 'designer_approve' => ['sample_submitted', 'designer_approved']];
        if ($data['action'] === 'reject') {
            abort_unless(in_array($material->status, ['proposed', 'sample_submitted'], true), 422);
            $material->update(['status' => 'rejected', 'designer_comment' => $data['comment'], 'designer_id' => auth()->id(), 'designer_at' => now()]);
        } else {
            [$from, $to] = $map[$data['action']];
            abort_unless($material->status === $from, 422, 'Not at that stage.');
            $material->update(['status' => $to] + ($to === 'sample_submitted' ? ['sample_submitted_on' => today()] : ['designer_comment' => $data['comment'] ?? null, 'designer_id' => auth()->id(), 'designer_at' => now()]));
            if ($to === 'designer_approved') {
                $material->project?->client?->user?->notify(new AppNotification('approval', 'Please approve: ' . $material->material, ($material->brand ? $material->brand . ' · ' : '') . $material->project->name, route('client.approvals')));
            }
        }

        return back()->with('success', $material->ma_no . ' → ' . MaterialApproval::STATUSES[$material->fresh()->status] . '.');
    }
}
