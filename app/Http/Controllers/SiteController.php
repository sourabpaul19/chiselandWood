<?php

namespace App\Http\Controllers;

use App\Models\DailyReport;
use App\Models\Project;
use App\Models\QaChecklist;
use App\Models\QaInspection;
use App\Models\SafetyRecord;
use App\Models\ScheduleActivity;
use App\Models\SiteAttendance;
use App\Models\SitePhoto;
use App\Models\Snag;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ScheduleService;
use App\Support\SiteAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Site execution screens shared by the back office and the staff portal (site engineers on a phone):
 * hub, daily progress report, attendance, schedule / Gantt, snags, safety, QA inspections.
 */
class SiteController extends Controller
{
    public function __construct(private ScheduleService $schedule) {}

    /* ============================== Hub ============================== */

    public function index()
    {
        $u = auth()->user();
        abort_unless($u->role === 'staff' || ($u->role === 'admin' && $u->canModule('site', 'quality')), 403, 'You do not have access to site execution.');
        $ids = SiteAccess::projectIds($u);
        $projects = Project::with(['projectStatus', 'projectManager'])->whereIn('id', $ids)->where('status', 'active')
            ->whereHas('projectStatus', fn ($q) => $q->where('name', '!=', 'Completed'))->orderBy('name')->get();
        $today = today()->toDateString();

        return view('site.index', [
            'projects' => $projects,
            'dprToday' => DailyReport::whereIn('project_id', $projects->pluck('id'))->whereDate('report_date', $today)->get()->keyBy('project_id'),
            'checkedIn' => SiteAttendance::where('user_id', $u->id)->whereDate('work_date', $today)->get()->keyBy('project_id'),
            'openSnags' => Snag::whereIn('project_id', $projects->pluck('id'))->where('status', '!=', 'closed')->selectRaw('project_id, COUNT(*) n')->groupBy('project_id')->pluck('n', 'project_id'),
            'late' => ScheduleActivity::whereIn('project_id', $projects->pluck('id'))->whereNull('actual_finish')->where('end_date', '<', $today)
                ->selectRaw('project_id, COUNT(*) n')->groupBy('project_id')->pluck('n', 'project_id'),
        ]);
    }

    public function hub(Project $project)
    {
        SiteAccess::authorize($project, 'site.view');
        $u = auth()->user();
        $an = $this->schedule->analyse($project);

        return view('site.hub', [
            'project' => $project->load('projectManager', 'client.user'),
            'analysis' => $an,
            'today' => DailyReport::where('project_id', $project->id)->whereDate('report_date', today())->first(),
            'recent' => DailyReport::with('creator', 'manpower')->where('project_id', $project->id)->latest('report_date')->limit(7)->get(),
            'attendance' => SiteAttendance::with('user')->where('project_id', $project->id)->whereDate('work_date', today())->get(),
            'mine' => SiteAttendance::where('project_id', $project->id)->where('user_id', $u->id)->whereDate('work_date', today())->first(),
            'snags' => Snag::where('project_id', $project->id)->where('status', '!=', 'closed')->latest()->limit(6)->get(),
            'snagCounts' => Snag::where('project_id', $project->id)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'safety30' => SafetyRecord::where('project_id', $project->id)->where('record_date', '>=', today()->subDays(30))->get(),
            'manDays30' => (float) DB::table('dpr_manpower as m')->join('daily_reports as r', 'r.id', '=', 'm.daily_report_id')->where('r.project_id', $project->id)
                ->where('r.report_date', '>=', today()->subDays(30))->selectRaw('COALESCE(SUM(m.headcount * m.hours / 8), 0) d')->value('d'),
        ]);
    }

    /* ============================== DPR ============================== */

    public function dprIndex(Project $project)
    {
        SiteAccess::authorize($project, 'site.view');
        $reports = DailyReport::with(['creator', 'manpower', 'progress', 'photos'])->where('project_id', $project->id)->latest('report_date')->paginate(20);
        $from = today()->subDays(29);
        $daily = DB::table('dpr_manpower as m')->join('daily_reports as r', 'r.id', '=', 'm.daily_report_id')->where('r.project_id', $project->id)
            ->where('r.report_date', '>=', $from)->selectRaw('r.report_date d, SUM(m.headcount * m.hours / 8) md, SUM(m.headcount * m.hours / 8 * m.rate) cost')->groupBy('r.report_date')->get()->keyBy('d');
        $byTrade = DB::table('dpr_manpower as m')->join('daily_reports as r', 'r.id', '=', 'm.daily_report_id')->where('r.project_id', $project->id)
            ->selectRaw('m.trade, SUM(m.headcount * m.hours / 8) md, SUM(m.headcount * m.hours / 8 * m.rate) cost')->groupBy('m.trade')->orderByDesc('md')->get();

        return view('site.dpr-index', ['project' => $project, 'reports' => $reports, 'daily' => $daily, 'from' => $from, 'byTrade' => $byTrade,
            'missing' => collect(range(1, 7))->map(fn ($i) => today()->subDays($i))->filter(fn ($d) => !$d->isSunday())
                ->reject(fn ($d) => DailyReport::where('project_id', $project->id)->whereDate('report_date', $d)->exists())->values()]);
    }

    public function dprEdit(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'site.create');
        $date = $request->filled('date') ? \Carbon\Carbon::parse($request->date)->startOfDay() : today();
        abort_if($date->isFuture(), 422, 'Reports cannot be written for a future date.');
        $r = DailyReport::with(['manpower', 'progress', 'photos'])->firstOrNew(['project_id' => $project->id, 'report_date' => $date->toDateString()]);
        if (!$r->exists) {
            // Pre-fill materials received from today's GRNs into this project's stores
            $grn = DB::table('goods_receipts as g')->join('warehouses as w', 'w.id', '=', 'g.warehouse_id')->join('goods_receipt_items as i', 'i.goods_receipt_id', '=', 'g.id')
                ->join('inventory_items as it', 'it.id', '=', 'i.inventory_item_id')->where('w.project_id', $project->id)->whereDate('g.receipt_date', $date)
                ->get(['it.name', 'i.received_quantity']);
            $r->materials_received = $grn->map(fn ($g) => rtrim(rtrim(number_format($g->received_quantity, 2), '0'), '.') . ' × ' . $g->name)->implode("\n") ?: null;
        }

        return view('site.dpr-form', [
            'project' => $project, 'r' => $r,
            'activities' => ScheduleActivity::where('project_id', $project->id)->whereNull('actual_finish')->orderBy('sort')->get(),
            'vendors' => Vendor::with('user:id,name')->whereIn('id', DB::table('project_vendor')->where('project_id', $project->id)->pluck('vendor_id'))->get(),
            'lastManpower' => DailyReport::with('manpower')->where('project_id', $project->id)->where('report_date', '<', $date)->latest('report_date')->first()?->manpower,
        ]);
    }

    public function dprSave(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'site.create');
        $data = $request->validate([
            'report_date' => 'required|date|before_or_equal:today',
            'weather' => ['nullable', Rule::in(DailyReport::WEATHER)],
            'work_completed' => 'nullable|string|max:5000',
            'materials_received' => 'nullable|string|max:3000',
            'issues' => 'nullable|string|max:3000',
            'safety_notes' => 'nullable|string|max:3000',
            'client_instructions' => 'nullable|string|max:3000',
            'tomorrow_plan' => 'nullable|string|max:3000',
            'manpower' => 'array|max:30',
            'manpower.*.trade' => 'nullable|string|max:40',
            'manpower.*.vendor_id' => 'nullable|exists:vendors,id',
            'manpower.*.headcount' => 'nullable|integer|min:0|max:500',
            'manpower.*.hours' => 'nullable|numeric|min:0|max:24',
            'manpower.*.rate' => 'nullable|numeric|min:0|max:100000',
            'progress' => 'array',
            'progress.*' => 'nullable|numeric|min:0',
            'progress_note' => 'array',
            'photos' => 'array|max:12',
            'photos.*' => 'image|max:8192',
        ], ['photos.*.image' => 'Photos must be images.', 'photos.*.max' => 'Each photo can be up to 8 MB.']);

        $r = DailyReport::firstOrNew(['project_id' => $project->id, 'report_date' => $data['report_date']]);
        abort_if($r->exists && !$r->isEditable(), 422, 'This report is already submitted.');
        DB::transaction(function () use ($r, $data, $request, $project) {
            $r->fill(collect($data)->only(['weather', 'work_completed', 'materials_received', 'issues', 'safety_notes', 'client_instructions', 'tomorrow_plan'])->all());
            $r->created_by ??= auth()->id();
            $r->status = 'draft';
            $r->save();
            $r->manpower()->delete();
            foreach ($data['manpower'] ?? [] as $m) {
                if (!empty($m['trade']) && (int) ($m['headcount'] ?? 0) > 0) {
                    $r->manpower()->create(['trade' => $m['trade'], 'vendor_id' => $m['vendor_id'] ?? null, 'headcount' => (int) $m['headcount'],
                        'hours' => (float) ($m['hours'] ?? 8) ?: 8, 'rate' => (float) ($m['rate'] ?? 0)]);
                }
            }
            $r->progress()->delete();
            $acts = ScheduleActivity::where('project_id', $project->id)->pluck('id')->all();
            foreach ($data['progress'] ?? [] as $actId => $qty) {
                if ((float) $qty > 0 && in_array((int) $actId, $acts, true)) {
                    $r->progress()->create(['schedule_activity_id' => $actId, 'quantity' => $qty, 'note' => $request->input("progress_note.$actId")]);
                }
            }
            foreach ($request->file('photos', []) as $i => $f) {
                $r->photos()->create(['path' => $f->store('site/' . $project->id . '/dpr', 'local'), 'caption' => $request->input("captions.$i"), 'uploaded_by' => auth()->id()]);
            }
        });

        if ($request->boolean('submit')) {
            if (!$r->work_completed || $r->manpower()->count() === 0) {
                throw ValidationException::withMessages(['work_completed' => 'Before submitting, fill in the work done and today\'s manpower.']);
            }
            $r->update(['status' => 'submitted', 'submitted_at' => now()]);
            $this->schedule->applyReport($r->fresh('project'));
            $pm = $project->project_manager_id ? User::find($project->project_manager_id) : null;
            if ($pm && $pm->id !== auth()->id()) {
                $pm->notify(new \App\Notifications\AppNotification('task', 'DPR ' . $r->report_date->format('d M') . ' · ' . $project->name,
                    auth()->user()->name . ' · ' . number_format($r->fresh('manpower')->manDays(), 1) . ' man-days', route('site.dpr.show', [$project, $r])));
            }

            return redirect()->route('site.dpr.show', [$project, $r])->with('success', 'Daily report submitted. Progress has been added to the schedule.');
        }

        return redirect()->route('site.dpr.edit', [$project, 'date' => $r->report_date->toDateString()])->with('success', 'Draft saved.');
    }

    public function dprShow(Project $project, DailyReport $report)
    {
        SiteAccess::authorize($project, 'site.view');
        abort_unless($report->project_id === $project->id, 404);

        return view('site.dpr-show', ['project' => $project, 'r' => $report->load(['manpower.vendor.user', 'progress.activity', 'photos', 'creator', 'reviewer'])]);
    }

    public function dprReview(Request $request, Project $project, DailyReport $report)
    {
        SiteAccess::authorize($project, 'site.approve');
        abort_unless($report->project_id === $project->id && $report->status === 'submitted', 422);
        $report->update(['status' => 'reviewed', 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_note' => $request->validate(['review_note' => 'nullable|string|max:500'])['review_note'] ?? null]);

        return back()->with('success', 'Report marked as reviewed.');
    }

    /** Stream a site photo to anyone who can see the project. */
    public function photo(SitePhoto $photo)
    {
        $owner = $photo->photoable;
        $project = $owner?->project ?? ($owner?->workOrder?->project ?? null);
        abort_unless($project, 404);
        abort_unless(SiteAccess::can(auth()->user(), $project, 'site.view') || SiteAccess::can(auth()->user(), $project, 'quality.view')
            || (auth()->user()->role === 'admin' && auth()->user()->canModule('subcontract', 'design')), 403);
        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return response()->file(Storage::disk('local')->path($photo->path));
    }

    /* ============================== Attendance ============================== */

    public function checkIn(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'site.view');
        $data = $request->validate(['lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180', 'accuracy' => 'nullable|numeric|min:0',
            'action' => 'required|in:in,out']);
        $row = SiteAttendance::firstOrNew(['project_id' => $project->id, 'user_id' => auth()->id(), 'work_date' => today()->toDateString()]);
        if ($data['action'] === 'in') {
            abort_if($row->check_in_at, 422, 'Already checked in today.');
            $row->fill(['check_in_at' => now(), 'lat' => $data['lat'] ?? null, 'lng' => $data['lng'] ?? null, 'accuracy_m' => isset($data['accuracy']) ? (int) $data['accuracy'] : null,
                'method' => 'app', 'note' => empty($data['lat']) ? 'Location not shared' : null])->save();
            $msg = 'Checked in at ' . now()->timezone('Asia/Kolkata')->format('h:i A') . (empty($data['lat']) ? ' (without location).' : ' with your location.');
        } else {
            abort_unless($row->exists && $row->check_in_at, 422, 'Check in first.');
            $row->update(['check_out_at' => now()]);
            $msg = 'Checked out - ' . $row->fresh()->hours() . ' hours on site.';
        }

        return back()->with('success', $msg);
    }

    public function attendance(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'site.view');
        $month = $request->filled('month') ? \Carbon\Carbon::parse($request->month . '-01') : today()->startOfMonth();
        $rows = SiteAttendance::with(['user', 'marker'])->where('project_id', $project->id)->whereBetween('work_date', [$month, $month->copy()->endOfMonth()])->orderBy('work_date')->get();
        $team = User::whereIn('id', DB::table('staff')->whereIn('id', DB::table('project_staff')->where('project_id', $project->id)->pluck('staff_id'))->pluck('user_id'))
            ->orWhere('id', $project->project_manager_id)->orWhereIn('id', $rows->pluck('user_id'))->orderBy('name')->get(['id', 'name', 'role']);

        return view('site.attendance', ['project' => $project, 'month' => $month, 'rows' => $rows, 'team' => $team,
            'grid' => $rows->groupBy('user_id')->map(fn ($g) => $g->keyBy(fn ($r) => $r->work_date->format('j')))]);
    }

    public function markAttendance(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'site.approve');
        $data = $request->validate(['user_id' => 'required|exists:users,id', 'work_date' => 'required|date|before_or_equal:today', 'note' => 'required|string|max:255']);
        SiteAttendance::updateOrCreate(['project_id' => $project->id, 'user_id' => $data['user_id'], 'work_date' => $data['work_date']],
            ['check_in_at' => \Carbon\Carbon::parse($data['work_date'])->setTime(9, 30), 'method' => 'manual', 'note' => $data['note'], 'marked_by' => auth()->id()]);

        return back()->with('success', 'Attendance marked manually (recorded with your name and reason).');
    }

    /* ============================== Schedule ============================== */

    public function schedule(Project $project)
    {
        SiteAccess::authorize($project, 'site.view');

        return view('site.schedule', [
            'project' => $project->load('wbs'),
            'an' => $this->schedule->analyse($project),
            'canEdit' => SiteAccess::can(auth()->user(), $project, 'site.approve'),
            'users' => User::where('status', 'active')->whereIn('role', ['admin', 'staff'])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function saveActivity(Request $request, Project $project, ?ScheduleActivity $activity = null)
    {
        SiteAccess::authorize($project, 'site.approve');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('schedule_activities')->where('project_id', $project->id)->ignore($activity?->id)],
            'name' => 'required|string|max:255',
            'wbs_id' => ['nullable', Rule::exists('project_wbs', 'id')->where('project_id', $project->id)],
            'uom' => 'nullable|string|max:20',
            'planned_qty' => 'nullable|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'predecessors' => 'array',
            'predecessors.*' => ['integer', Rule::exists('schedule_activities', 'id')->where('project_id', $project->id)],
            'responsible_user_id' => 'nullable|exists:users,id',
        ], ['end_date.after_or_equal' => 'Finish cannot be before start.']);
        $data['predecessors'] = array_values(array_diff(array_map('intval', $data['predecessors'] ?? []), [$activity?->id]));
        $data['planned_qty'] = (float) ($data['planned_qty'] ?? 0);
        if ($activity) {
            $activity->update($data);
        } else {
            $project->scheduleActivities()->create($data + ['sort' => (int) ScheduleActivity::where('project_id', $project->id)->max('sort') + 1]);
        }
        $this->schedule->rollUp($project);

        return back()->with('success', 'Activity ' . $data['code'] . ' saved.');
    }

    public function deleteActivity(Project $project, ScheduleActivity $activity)
    {
        SiteAccess::authorize($project, 'site.approve');
        abort_if($activity->progressEntries()->exists(), 422, 'Progress has been reported against this activity.');
        $activity->delete();

        return back()->with('success', 'Activity removed.');
    }

    /** One activity per WBS line, chained finish-to-start across the project dates. */
    public function generateSchedule(Project $project)
    {
        SiteAccess::authorize($project, 'site.approve');
        abort_if($project->scheduleActivities()->exists(), 422, 'This project already has a schedule.');
        $lines = $project->wbs()->get();
        abort_if($lines->isEmpty(), 422, 'Set up the WBS first.');
        $start = $project->start_date ?? today();
        $end = $project->dueDate() ?? $start->copy()->addDays(90);
        $span = max($lines->count(), (int) $start->diffInDays($end) + 1);
        $each = max(1, intdiv($span, $lines->count()));
        $prev = null;
        foreach ($lines as $i => $w) {
            $s = $start->copy()->addDays($i * $each);
            $a = $project->scheduleActivities()->create(['code' => 'A' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 'name' => $w->name, 'wbs_id' => $w->id,
                'uom' => '%', 'planned_qty' => 100, 'start_date' => $s, 'end_date' => $i === $lines->count() - 1 ? $end : $s->copy()->addDays($each - 1),
                'predecessors' => $prev ? [$prev->id] : [], 'responsible_user_id' => $project->project_manager_id, 'sort' => $i + 1]);
            $prev = $a;
        }

        return back()->with('success', $lines->count() . ' activities created from the WBS. Adjust dates and dependencies to match the real plan.');
    }

    /* ============================== Snags ============================== */

    public function snags(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'quality.view');
        $q = Snag::with(['vendor.user', 'assignee', 'raiser', 'photos'])->where('project_id', $project->id)
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status), fn ($w) => $w->where('status', '!=', 'closed'))
            ->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")->orderBy('due_date');

        return view('site.snags', ['project' => $project, 'snags' => $q->get(),
            'counts' => Snag::where('project_id', $project->id)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'vendors' => Vendor::with('user:id,name')->whereIn('id', DB::table('project_vendor')->where('project_id', $project->id)->pluck('vendor_id'))->get(),
            'users' => User::where('status', 'active')->whereIn('role', ['admin', 'staff'])->orderBy('name')->get(['id', 'name']),
            'canVerify' => SiteAccess::can(auth()->user(), $project, 'quality.approve')]);
    }

    public function storeSnag(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'quality.create');
        $data = $request->validate(['location' => 'required|string|max:255', 'issue' => 'required|string|max:500', 'trade' => 'nullable|string|max:40',
            'vendor_id' => 'nullable|exists:vendors,id', 'assigned_user_id' => 'nullable|exists:users,id', 'due_date' => 'nullable|date', 'priority' => 'required|in:low,medium,high',
            'photo' => 'nullable|image|max:8192']);
        $s = $project->snags()->create(collect($data)->except('photo')->all() + ['status' => 'open']);
        if ($request->hasFile('photo')) {
            $s->photos()->create(['path' => $request->file('photo')->store('site/' . $project->id . '/snags', 'local'), 'caption' => 'Before', 'uploaded_by' => auth()->id()]);
        }

        return back()->with('success', $s->snag_no . ' raised.');
    }

    /** open -> rectified (site) -> verified -> closed (needs quality approval). */
    public function advanceSnag(Request $request, Project $project, Snag $snag)
    {
        abort_unless($snag->project_id === $project->id, 404);
        $next = Snag::NEXT[$snag->status] ?? null;
        abort_unless($next, 422, 'This snag is closed.');
        SiteAccess::authorize($project, $next === 'rectified' ? 'quality.edit' : 'quality.approve');
        $request->validate(['photo' => 'nullable|image|max:8192', 'notes' => 'nullable|string|max:500', 'reopen' => 'nullable|boolean']);
        if ($request->boolean('reopen') && $snag->status === 'rectified') {
            $snag->update(['status' => 'open', 'rectified_at' => null, 'rectified_by' => null, 'notes' => $request->notes]);

            return back()->with('success', $snag->snag_no . ' reopened - rectification not accepted.');
        }
        $snag->update(['status' => $next, $next . '_at' => now()] + ($next === 'closed' ? [] : [$next . '_by' => auth()->id()]) + ($request->notes ? ['notes' => $request->notes] : []));
        if ($request->hasFile('photo')) {
            $snag->photos()->create(['path' => $request->file('photo')->store('site/' . $project->id . '/snags', 'local'), 'caption' => 'After', 'uploaded_by' => auth()->id()]);
        }

        return back()->with('success', $snag->snag_no . ' marked ' . $next . '.');
    }

    /* ============================== Safety ============================== */

    public function safety(Project $project)
    {
        SiteAccess::authorize($project, 'quality.view');
        $records = SafetyRecord::with(['recorder', 'photos'])->where('project_id', $project->id)->latest('record_date')->latest('id')->get();
        $lastIncident = $records->where('type', 'incident')->first();

        return view('site.safety', ['project' => $project, 'records' => $records,
            'daysSafe' => $lastIncident ? (int) $lastIncident->record_date->diffInDays(today()) : ($project->start_date ? (int) $project->start_date->diffInDays(today()) : null),
            'canClose' => SiteAccess::can(auth()->user(), $project, 'quality.approve')]);
    }

    public function storeSafety(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'quality.create');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(SafetyRecord::TYPES))],
            'record_date' => 'required|date|before_or_equal:today',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:3000',
            'severity' => ['nullable', Rule::requiredIf(in_array($request->type, ['incident', 'near_miss'], true)), 'in:low,medium,high,critical'],
            'people_count' => 'nullable|integer|min:0|max:1000',
            'compliant' => 'nullable|in:0,1',
            'injury' => 'nullable|boolean',
            'lost_hours' => 'nullable|numeric|min:0',
            'corrective_action' => ['nullable', Rule::requiredIf(in_array($request->type, ['incident', 'near_miss'], true) || $request->compliant === '0'), 'string', 'max:2000'],
            'photo' => 'nullable|image|max:8192',
        ], ['severity.required' => 'Rate the severity of the incident / near miss.', 'corrective_action.required' => 'Record the corrective action.']);
        $open = in_array($data['type'], ['incident', 'near_miss'], true) || ($data['compliant'] ?? null) === '0';
        $rec = SafetyRecord::create(collect($data)->except('photo')->all() + ['project_id' => $project->id, 'recorded_by' => auth()->id(),
            'injury' => $request->boolean('injury'), 'lost_hours' => (float) ($data['lost_hours'] ?? 0), 'status' => $open ? 'open' : 'closed']);
        if ($request->hasFile('photo')) {
            $rec->photos()->create(['path' => $request->file('photo')->store('site/' . $project->id . '/safety', 'local'), 'uploaded_by' => auth()->id()]);
        }
        if ($data['type'] === 'incident' && $project->project_director_id) {
            User::find($project->project_director_id)?->notify(new \App\Notifications\AppNotification('info', 'Safety incident - ' . $project->name,
                $data['title'] . ' (' . $data['severity'] . ')', route('site.safety', $project), true));
        }

        return back()->with('success', SafetyRecord::TYPES[$data['type']] . ' recorded.');
    }

    public function closeSafety(Project $project, SafetyRecord $record)
    {
        SiteAccess::authorize($project, 'quality.approve');
        $record->update(['status' => 'closed']);

        return back()->with('success', 'Closed.');
    }

    /* ============================== QA inspections ============================== */

    public function inspections(Project $project)
    {
        SiteAccess::authorize($project, 'quality.view');

        return view('site.inspections', ['project' => $project->load('wbs'),
            'inspections' => QaInspection::with(['checklist', 'inspector', 'snags', 'wbs'])->where('project_id', $project->id)->latest('inspection_date')->latest('id')->get(),
            'checklists' => QaChecklist::where('is_active', true)->orderBy('discipline')->get(),
            'canClose' => SiteAccess::can(auth()->user(), $project, 'quality.approve')]);
    }

    public function storeInspection(Request $request, Project $project)
    {
        SiteAccess::authorize($project, 'quality.create');
        $data = $request->validate([
            'qa_checklist_id' => 'required|exists:qa_checklists,id',
            'wbs_id' => ['nullable', Rule::exists('project_wbs', 'id')->where('project_id', $project->id)],
            'location' => 'nullable|string|max:255',
            'inspection_date' => 'required|date|before_or_equal:today',
            'point' => 'required|array',
            'point.*' => 'required|in:ok,fail,na',
            'remark' => 'array',
            'remark.*' => 'nullable|string|max:255',
            'rectification' => 'nullable|string|max:2000',
            'raise_snags' => 'nullable|boolean',
        ]);
        $cl = QaChecklist::find($data['qa_checklist_id']);
        $results = collect($cl->points)->map(fn ($p, $i) => ['point' => $p, 'result' => $data['point'][$i] ?? 'na', 'remark' => $data['remark'][$i] ?? null])->all();
        $fails = collect($results)->where('result', 'fail')->count();
        if ($fails && trim((string) ($data['rectification'] ?? '')) === '') {
            throw ValidationException::withMessages(['rectification' => 'Some points failed - say what has to be rectified.']);
        }
        $insp = QaInspection::create(['project_id' => $project->id, 'wbs_id' => $data['wbs_id'] ?? null, 'qa_checklist_id' => $cl->id, 'location' => $data['location'] ?? null,
            'inspection_date' => $data['inspection_date'], 'inspector_id' => auth()->id(), 'results' => $results,
            'result' => $fails === 0 ? 'pass' : ($fails <= 1 ? 'conditional' : 'fail'), 'rectification' => $data['rectification'] ?? null, 'status' => $fails ? 'open' : 'closed',
            'closed_at' => $fails ? null : now(), 'closed_by' => $fails ? null : auth()->id()]);
        if ($fails && $request->boolean('raise_snags')) {
            foreach ($insp->failedPoints() as $f) {
                $project->snags()->create(['qa_inspection_id' => $insp->id, 'location' => $data['location'] ?: ($cl->discipline . ' work'), 'issue' => $f['point'] . ($f['remark'] ? ' - ' . $f['remark'] : ''),
                    'trade' => $cl->discipline, 'due_date' => today()->addDays(3), 'priority' => 'medium', 'status' => 'open']);
            }
        }

        return back()->with('success', $insp->inspection_no . ' recorded - ' . strtoupper($insp->result) . ($fails && $request->boolean('raise_snags') ? ', ' . $fails . ' snag(s) raised.' : '.'));
    }

    public function closeInspection(Request $request, Project $project, QaInspection $inspection)
    {
        SiteAccess::authorize($project, 'quality.approve');
        abort_if($inspection->snags()->where('status', '!=', 'closed')->exists(), 422, 'Close the snags raised from this inspection first.');
        $inspection->update(['status' => 'closed', 'closed_by' => auth()->id(), 'closed_at' => now(),
            'closure_note' => $request->validate(['closure_note' => 'nullable|string|max:500'])['closure_note'] ?? null]);

        return back()->with('success', $inspection->inspection_no . ' closed.');
    }
}
