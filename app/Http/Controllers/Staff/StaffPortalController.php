<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectComment;
use App\Models\ProjectCommentImage;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Staff portal: a staff member's own tasks, projects and leads.
 * Staff can move their tasks between statuses and join project discussions;
 * everything else (creating projects, editing leads, money) stays in the admin area.
 */
class StaffPortalController extends Controller
{
    public function dashboard()
    {
        $staff = Portal::staff()->load(['department', 'employeeType']);
        $userId = auth()->id();
        $today = now()->toDateString();

        $open = $this->taskList(Portal::openTasksQuery($userId))->get();
        $overdue = $open->filter(fn ($t) => $t->due_date && $t->due_date < $today);
        $dueSoon = $open->filter(fn ($t) => $t->due_date && $t->due_date >= $today && $t->due_date <= now()->addDays(7)->toDateString());
        $doneThisMonth = Portal::tasksQuery($userId)->whereNotNull('t.actual_due_date')
            ->where('t.actual_due_date', '>=', now()->startOfMonth()->toDateString())->count();

        $projects = Project::with(['projectStatus', 'client.user'])->whereIn('id', Portal::projectIds())
            ->orderByDesc('start_date')->get();

        $followUps = DB::table('leads as l')
            ->leftJoin('lead_statuses as s', 's.id', '=', 'l.lead_status_id')
            ->whereNull('l.deleted_at')->where('l.staff_id', $staff->id)->whereNotNull('l.follow_up_date')
            ->where('l.follow_up_date', '<=', now()->addDays(7)->endOfDay())
            ->whereNotIn(DB::raw("COALESCE(s.name, '')"), ['Converted', 'Lost'])
            ->orderBy('l.follow_up_date')->limit(6)
            ->get(['l.id', 'l.name', 'l.phone', 'l.follow_up_date', 'l.lead_type', 's.name as status']);

        $updates = DB::table('project_comments as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->join('projects as p', 'p.id', '=', 'c.project_id')
            ->whereIn('c.project_id', $projects->pluck('id'))->where('c.user_id', '!=', $userId)
            ->latest('c.created_at')->limit(5)
            ->get(['c.comment', 'c.created_at', 'c.user_type', 'u.name as author', 'p.id as project_id', 'p.name as project']);

        return view('staff.dashboard', compact('staff', 'open', 'overdue', 'dueSoon', 'doneThisMonth', 'projects', 'followUps', 'updates'));
    }

    public function tasks(Request $request)
    {
        $userId = auth()->id();
        $statuses = DB::table('task_statuses')->whereNull('deleted_at')->where('status', 'active')->orderBy('id')->get(['id', 'name']);

        $show = in_array($request->show, ['open', 'done', 'all'], true) ? $request->show : 'open';
        $base = $show === 'open' ? Portal::openTasksQuery($userId) : Portal::tasksQuery($userId);
        if ($show === 'done') {
            $doneId = $statuses->firstWhere('name', 'Done')->id ?? 0;
            $base->where(fn ($q) => $q->whereNotNull('t.actual_due_date')->orWhere('t.status_id', $doneId));
        }

        $tasks = $this->taskList($base)->get();
        $counts = [
            'open' => Portal::openTasksQuery($userId)->count(),
            'all'  => Portal::tasksQuery($userId)->count(),
        ];
        $counts['done'] = $counts['all'] - $counts['open'];
        $unread = \App\Support\TaskAccess::unreadCounts(auth()->user(), $tasks->pluck('id')->all());

        return view('staff.tasks', compact('tasks', 'statuses', 'show', 'counts', 'unread'));
    }

    public function updateTaskStatus(Request $request, $taskId)
    {
        $request->validate(['status_id' => 'required|exists:task_statuses,id']);

        // The task must be assigned to this person.
        $task = Portal::tasksQuery(auth()->id())->where('t.id', $taskId)->first(['t.id', 't.title']);
        abort_unless($task, 404);

        $statusName = DB::table('task_statuses')->where('id', $request->status_id)->value('name');
        $model = \App\Models\Task::findOrFail($taskId);
        $model->status_id = $request->status_id;
        // Marking Done records the completion date; moving it back reopens the task.
        $model->actual_due_date = $statusName === 'Done' ? ($model->actual_due_date ?: today()) : null;
        if ($statusName === 'Done') {
            $model->progress = 100;
        } elseif ($model->progress >= 100) {
            $model->progress = 90;
        }
        $model->save(); // logged in the task's activity history by the Task model

        return back()->with('success', "“{$task->title}” moved to {$statusName}.");
    }

    public function projects()
    {
        $staffId = Portal::staff()->id;
        $projects = Project::with(['projectStatus', 'type', 'client.user'])
            ->withCount('comments')
            ->whereIn('id', Portal::projectIds())
            ->orderByDesc('start_date')->get();

        $myTasks = Portal::openTasksQuery(auth()->id())->select('t.project_id', DB::raw('COUNT(*) n'))
            ->groupBy('t.project_id')->pluck('n', 'project_id');
        $onTeam = DB::table('project_staff')->where('staff_id', $staffId)->pluck('project_id')->all();

        return view('staff.projects', compact('projects', 'myTasks', 'onTeam'));
    }

    public function leads(Request $request)
    {
        $staff = Portal::staff();
        $leads = DB::table('leads as l')
            ->leftJoin('lead_statuses as s', 's.id', '=', 'l.lead_status_id')
            ->leftJoin('lead_sources as src', 'src.id', '=', 'l.lead_source_id')
            ->whereNull('l.deleted_at')->where('l.staff_id', $staff->id)
            ->orderByRaw('l.follow_up_date IS NULL, l.follow_up_date')
            ->get(['l.*', 's.name as status_name', 's.color as status_color', 'src.name as source']);

        return view('staff.leads', compact('leads'));
    }

    /* ------------------------------------------------------------------ project discussion */

    public function thread($projectId)
    {
        Portal::authorizeProject((int) $projectId);

        $project = Project::with(['projectStatus', 'client.user', 'staffs.user', 'vendors.user'])->findOrFail($projectId);
        $comments = ProjectComment::where('project_id', $projectId)->whereNull('parent_id')
            ->with(['user', 'images', 'replies.user', 'replies.images'])->latest()->get();
        $tasks = $this->taskList(Portal::tasksQuery(auth()->id())->where('t.project_id', $projectId))->get();

        return view('staff.project', compact('project', 'comments', 'tasks'));
    }

    public function storeComment(Request $request)
    {
        $request->validate([
            'project_id' => 'required|integer',
            'comment'    => 'required|string|max:5000',
            'parent_id'  => 'nullable|integer',
            'images.*'   => 'image|mimes:jpg,jpeg,png|max:2048',
        ]);
        Portal::authorizeProject((int) $request->project_id);
        if ($request->filled('parent_id')) {
            abort_unless(ProjectComment::where('id', $request->parent_id)->where('project_id', $request->project_id)->exists(), 422);
        }

        $comment = ProjectComment::create([
            'project_id' => $request->project_id, 'user_id' => Auth::id(), 'user_type' => 'staff',
            'comment' => $request->comment, 'parent_id' => $request->parent_id,
        ]);
        $this->storeImages($request, $comment);

        return back()->with('success', 'Message posted.');
    }

    public function updateComment(Request $request, $id)
    {
        $comment = $this->ownComment($id);
        $request->validate(['comment' => 'required|string|max:5000', 'images.*' => 'image|mimes:jpg,jpeg,png|max:2048']);
        $comment->update(['comment' => $request->comment]);
        $this->storeImages($request, $comment);

        return back()->with('success', 'Message updated.');
    }

    public function deleteComment($id)
    {
        $comment = $this->ownComment($id);
        foreach ($comment->images as $img) {
            Storage::disk('secure')->delete($img->image);
        }
        $comment->delete();

        return back()->with('success', 'Message deleted.');
    }

    public function deleteImage($id)
    {
        $image = ProjectCommentImage::findOrFail($id);
        $this->ownComment($image->project_comment_id);
        Storage::disk('secure')->delete($image->image);
        $image->delete();

        return back()->with('success', 'Photo removed.');
    }

    /* ------------------------------------------------------------------ helpers */

    private function taskList($query)
    {
        return $query
            ->leftJoin('projects as p', 'p.id', '=', 't.project_id')
            ->leftJoin('task_statuses as ts', 'ts.id', '=', 't.status_id')
            ->leftJoin('task_priorities as tp', 'tp.id', '=', 't.priority_id')
            ->orderByRaw('t.due_date IS NULL, t.due_date')
            ->select('t.id', 't.task_id', 't.title', 't.description', 't.start_date', 't.due_date', 't.actual_due_date',
                     't.status_id', 't.project_id', 'p.name as project', 'ts.name as status_name', 'tp.name as priority');
    }

    private function ownComment($id): ProjectComment
    {
        $comment = ProjectComment::with('images')->findOrFail($id);
        abort_unless((int) $comment->user_id === (int) Auth::id(), 403, 'You can only change your own messages.');
        Portal::authorizeProject((int) $comment->project_id);

        return $comment;
    }

    private function storeImages(Request $request, ProjectComment $comment): void
    {
        foreach ((array) $request->file('images', []) as $image) {
            ProjectCommentImage::create(['project_comment_id' => $comment->id, 'image' => $image->store('comment-images', 'secure')]);
        }
    }
}
