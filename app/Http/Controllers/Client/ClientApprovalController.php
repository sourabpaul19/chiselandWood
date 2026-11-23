<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Drawing;
use App\Models\MaterialApproval;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Client portal: approve material samples; see and download the current (approved) drawings. */
class ClientApprovalController extends Controller
{
    public function index()
    {
        $ids = Portal::projectIds();

        return view('client.approvals', [
            'pending' => MaterialApproval::with(['project', 'photos'])->whereIn('project_id', $ids)->where('status', 'designer_approved')->latest('designer_at')->get(),
            'decided' => MaterialApproval::with('project')->whereIn('project_id', $ids)->whereIn('status', ['client_approved', 'rejected'])->whereNotNull('client_at')->latest('client_at')->limit(30)->get(),
            'drawings' => Drawing::with(['project', 'current'])->whereIn('project_id', $ids)->whereNotNull('current_revision_id')->orderBy('project_id')->orderBy('drawing_no')->get(),
        ]);
    }

    public function decide(Request $request, MaterialApproval $material)
    {
        abort_unless(in_array($material->project_id, Portal::projectIds(), false) && $material->status === 'designer_approved', 404);
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'comment' => 'nullable|required_if:decision,reject|string|max:500'],
            ['comment.required_if' => 'Tell us what you would like instead.']);
        $material->update(['status' => $data['decision'] === 'approve' ? 'client_approved' : 'rejected', 'client_comment' => $data['comment'] ?? null,
            'client_user_id' => auth()->id(), 'client_at' => now()]);
        foreach (array_unique(array_filter([$material->designer_id, $material->proposed_by, $material->project?->project_manager_id])) as $uid) {
            User::find($uid)?->notify(new AppNotification($data['decision'] === 'approve' ? 'approved' : 'rejected',
                $material->ma_no . ' ' . ($data['decision'] === 'approve' ? 'approved' : 'rejected') . ' by client', $material->material . ($data['comment'] ?? '' ? ' - “' . $data['comment'] . '”' : ''),
                route('admin.material-approvals.index', ['project' => $material->project_id])));
        }

        return back()->with('success', $data['decision'] === 'approve' ? 'Thank you - ' . $material->material . ' is approved and can be ordered.' : 'Noted - our designer will propose an alternative.');
    }

    public function drawing(Drawing $drawing)
    {
        abort_unless(in_array($drawing->project_id, Portal::projectIds(), false) && $drawing->current, 404);
        $rev = $drawing->current;
        abort_unless($rev->path && Storage::disk('local')->exists($rev->path), 404);

        return Storage::disk('local')->download($rev->path, file_safe($drawing->drawing_no . '-' . $rev->revision) . '.' . pathinfo($rev->original_name ?? $rev->path, PATHINFO_EXTENSION));
    }

    public function sample(\App\Models\SitePhoto $photo)
    {
        $m = $photo->photoable;
        abort_unless($m instanceof MaterialApproval && in_array($m->project_id, Portal::projectIds(), false), 404);

        return response()->file(Storage::disk('local')->path($photo->path));
    }
}
