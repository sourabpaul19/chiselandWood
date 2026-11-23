<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Project;
use App\Support\Portal;
use Illuminate\Support\Facades\DB;

/** Contractor portal: only projects this contractor is assigned to. */
class VendorDashboardController extends Controller
{
    public function dashboard()
    {
        $vendor = Portal::vendor();
        $projects = $this->projectsQuery($vendor->id)->get();

        $documents = Document::with('project')->where('user_id', auth()->id())->latest()->get();
        $updates = DB::table('project_comments as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->join('projects as p', 'p.id', '=', 'c.project_id')
            ->whereIn('c.project_id', $projects->pluck('id'))
            ->where('c.user_id', '!=', auth()->id())
            ->latest('c.created_at')->limit(6)
            ->get(['c.comment', 'c.created_at', 'c.user_type', 'u.name as author', 'p.id as project_id', 'p.name as project']);

        $active = $projects->filter(fn ($p) => ($p->projectStatus->name ?? '') !== 'Completed');

        return view('vendor.dashboard', [
            'vendor'    => $vendor->load('category'),
            'projects'  => $projects,
            'active'    => $active,
            'documents' => $documents,
            'toSign'    => $documents->where('is_signed', false),
            'updates'   => $updates,
        ]);
    }

    public function projects()
    {
        $projects = $this->projectsQuery(Portal::vendor()->id)->get();

        return view('vendor.projects', compact('projects'));
    }

    private function projectsQuery(int $vendorId)
    {
        return Project::with(['projectStatus', 'type', 'client.user', 'staffs.user'])
            ->withCount('comments')
            ->whereHas('vendors', fn ($q) => $q->where('vendors.id', $vendorId))
            ->orderByDesc('start_date');
    }
}
