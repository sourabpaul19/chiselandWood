<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Models\JobOpening;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Job openings on the career page and the applications they bring in. */
class CareerController extends Controller
{
    public function index()
    {
        return view('webadmin.careers.index', [
            'jobs' => JobOpening::withCount(['applications', 'applications as new_count' => fn ($q) => $q->where('status', 'new')])->orderByDesc('is_open')->orderBy('sort')->orderBy('title')->get(),
            'newApps' => JobApplication::where('status', 'new')->count(),
        ]);
    }

    public function create()
    {
        return view('webadmin.careers.form', ['job' => new JobOpening(['is_open' => true, 'employment_type' => 'Full time'])]);
    }

    public function store(Request $r)
    {
        $job = $this->save($r, new JobOpening());

        return redirect()->route('webadmin.careers.index')->with('success', '"' . $job->title . '" ' . ($job->is_open ? 'is live on the career page.' : 'is saved (not shown on the website).'));
    }

    public function edit(JobOpening $job)
    {
        return view('webadmin.careers.form', ['job' => $job]);
    }

    public function update(Request $r, JobOpening $job)
    {
        $this->save($r, $job);

        return redirect()->route('webadmin.careers.index')->with('success', '"' . $job->title . '" saved.');
    }

    public function destroy(JobOpening $job)
    {
        $job->delete();

        return redirect()->route('webadmin.careers.index')->with('success', '"' . $job->title . '" removed. Its applications are kept.');
    }

    public function applications(Request $r)
    {
        $q = JobApplication::with('opening')->latest();
        if ($r->filled('status') && isset(JobApplication::STATUSES[$r->status])) {
            $q->where('status', $r->status);
        }
        if ($r->filled('job')) {
            $q->where('job_opening_id', $r->integer('job'));
        }

        return view('webadmin.careers.applications', ['apps' => $q->paginate(25)->withQueryString(), 'jobs' => JobOpening::withTrashed()->orderBy('title')->get(['id', 'title'])]);
    }

    public function updateApplication(Request $r, JobApplication $application)
    {
        $d = $r->validate(['status' => ['required', Rule::in(array_keys(JobApplication::STATUSES))], 'notes' => 'nullable|string|max:2000']);
        $d['notes'] = trim(($d['notes'] ?? '') . '') ?: null;
        $application->update($d);

        return back()->with('success', $application->name . ': ' . JobApplication::STATUSES[$d['status']] . ' (by ' . Auth::guard('webadmin')->user()->name . ').');
    }

    public function resume(JobApplication $application)
    {
        abort_unless($application->resume && Storage::disk('secure')->exists($application->resume), 404);
        $name = \Illuminate\Support\Str::slug($application->name) . '-cv.' . pathinfo($application->resume, PATHINFO_EXTENSION);

        return Storage::disk('secure')->download($application->resume, $name);
    }

    private function save(Request $r, JobOpening $job): JobOpening
    {
        $d = $r->validate([
            'title' => 'required|string|max:150', 'slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9-]*$/'],
            'department' => 'nullable|string|max:80', 'location' => 'nullable|string|max:80',
            'employment_type' => ['required', Rule::in(JobOpening::TYPES)], 'experience' => 'nullable|string|max:60',
            'summary' => 'nullable|string|max:400', 'description' => 'nullable|string|max:30000', 'sort' => 'nullable|integer|min:0|max:9999',
        ]);
        $job->fill($d)->fill(['is_open' => $r->boolean('is_open'), 'sort' => $d['sort'] ?? 0])->save();

        return $job;
    }
}
