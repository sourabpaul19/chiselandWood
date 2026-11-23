<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskPriority;
use App\Models\TaskStatus;
use App\Models\User;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TaskController extends Controller
{
    /**
     * TASK LIST
     */
    public function index(Request $request)
    {
        $query = Task::with([
            'assignees',
            'project',
            'assignedStaff',
            'priority',
            'statusInfo',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        /* Filter: Project */
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        /* Filter: Status */
        if ($request->filled('status_id')) {
            $query->where('status_id', $request->status_id);
        }

        /* Filter: Assigned Staff */
        if ($request->filled('assigned_to')) {
            $query->whereHas('assignees', function ($q) use ($request) {
                $q->where('users.id', $request->assigned_to);
            });
        }

        /* Search */
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                ->orWhere('task_id', 'like', "%{$search}%");

                $q->orWhereHas('project', function ($pq) use ($search) {
                    $pq->where('name', 'like', "%{$search}%");
                });

                $q->orWhereHas('assignedStaff', function ($sq) use ($search) {
                    $sq->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
                });
            });
        }

        $tasks = $query
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('admin.tasks.index', [
            'tasks'    => $tasks,
            'unread'   => \App\Support\TaskAccess::unreadCounts(auth()->user(), $tasks->pluck('id')->all()),
            'projects' => Project::all(),
            'staffs'   => User::employees()
                                ->where('status', 'active')->orderBy('name')
                                ->get(),
            'statuses' => TaskStatus::active()->get(),
        ]);
    }

    /**
     * CREATE FORM
     */
    public function create()
    {
        return view('admin.tasks.create', [
            'projects'   => Project::all(),
            'staffs'   => User::employees()
                                ->where('status', 'active')->orderBy('name')
                                ->get(),
            'priorities' => TaskPriority::active()->get(),
            'statuses'   => TaskStatus::active()->get(),
        ]);
    }

    /**
     * STORE TASK
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'title'        => 'required|string|max:255',
            'project_id'   => 'nullable|exists:projects,id',
            'assigned_to'  => 'nullable|array',
            'assigned_to.*'=> 'exists:users,id',
            'priority_id'  => 'nullable|exists:task_priorities,id',
            'status_id'    => 'nullable|exists:task_statuses,id',
            'start_date'   => 'nullable|date',
            'due_date'     => 'nullable|date|after_or_equal:start_date',
            'actual_due_date' => 'nullable|date|after_or_equal:start_date',
            'description'  => 'nullable|string',
            'documents.*'  => 'nullable|file|max:10240|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,dwg,dxf,skp,zip',   // Phase 8: no scripts / html
        ]);

        /* Upload documents */
        if ($request->hasFile('documents')) {
            $files = [];
            foreach ($request->file('documents') as $file) {
                // Phase 8: private disk (was public/uploads, web-served) with a sanitised name and the verified extension
                $name = time() . '_' . (\Illuminate\Support\Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file') . '.' . $file->guessExtension();
                $files[] = $file->storeAs('uploads/tasks', $name, 'secure');
            }
            $data['documents'] = $files;
        }

        // Remove assigned_to before create
        $assignees = $data['assigned_to'] ?? [];
        unset($data['assigned_to']);

        $task = Task::create($data);

        // Attach multiple users
        $task->assignees()->sync($assignees);
        if ($assignees) {
            \App\Models\TaskActivity::log($task->id, 'assignees', 'assigned ' . \App\Models\User::whereIn('id', $assignees)->pluck('name')->join(', '));
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('task_status', 'Task created. Add a checklist, files, or share it with the client below.');
    }

    /**
     * TASK DETAIL
     */
    public function show(Task $task)
    {
        // The full task workspace (discussion, checklist, files, activity) is shared by every role.
        return redirect()->route('tasks.show', $task);
    }

    /**
     * EDIT FORM
     */
    public function edit(Task $task)
    {
        return view('admin.tasks.edit', [
            'task'       => $task,
            'projects'   => Project::all(),
            'staffs'   => User::employees()
                                ->where('status', 'active')->orderBy('name')
                                ->get(),
            'priorities' => TaskPriority::active()->get(),
            'statuses'   => TaskStatus::active()->get(),
        ]);
    }

    /**
     * UPDATE TASK
     */
    public function update(Request $request, Task $task)
    {
        $data = $request->validate([
            'title'        => 'required|string|max:255',
            'project_id'   => 'nullable|exists:projects,id',
            'assigned_to'  => 'nullable|array',
            'assigned_to.*'=> 'exists:users,id',
            'priority_id'  => 'nullable|exists:task_priorities,id',
            'status_id'    => 'nullable|exists:task_statuses,id',
            'start_date'   => 'nullable|date',
            'due_date'     => 'nullable|date|after_or_equal:start_date',
            'actual_due_date' => 'nullable|date|after_or_equal:start_date',
            'description'  => 'nullable|string',
            'documents.*'  => 'nullable|file|max:10240|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,dwg,dxf,skp,zip',   // Phase 8: no scripts / html
        ]);

        /* Upload new documents */
        if ($request->hasFile('documents')) {
            $files = $task->documents ?? [];
            foreach ($request->file('documents') as $file) {
                // Phase 8: private disk (was public/uploads, web-served) with a sanitised name and the verified extension
                $name = time() . '_' . (\Illuminate\Support\Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file') . '.' . $file->guessExtension();
                $files[] = $file->storeAs('uploads/tasks', $name, 'secure');
            }
            $data['documents'] = $files;
        }

        $assignees = $data['assigned_to'] ?? [];
        unset($data['assigned_to']);

        $task->update($data);

        // Sync assignees, and record who was added / removed in the task's activity log
        $changes = $task->assignees()->sync($assignees);
        if ($changes['attached'] || $changes['detached']) {
            $names = fn ($ids) => \App\Models\User::whereIn('id', $ids)->pluck('name')->join(', ');
            $parts = array_filter([
                $changes['attached'] ? 'assigned ' . $names($changes['attached']) : null,
                $changes['detached'] ? 'unassigned ' . $names($changes['detached']) : null,
            ]);
            \App\Models\TaskActivity::log($task->id, 'assignees', implode(' and ', $parts));
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('task_status', 'Task updated successfully');
    }

    /**
     * DELETE (SOFT)
     */
    public function destroy(Task $task)
    {
        $task->delete();

        return back()->with('success', 'Task deleted successfully');
    }

    /**
     * KANBAN BOARD
     * Filters: project_id, assignee (user id | "none"), priority_id, due (overdue|week|none), shared=yes, q.
     * The Done column shows the last 30 days unless ?all_done=1.
     */
    public function kanban(Request $request)
    {
        $statuses = TaskStatus::where('status', 'active')->orderBy('id')->get();
        $firstStatusId = $statuses->first()->id ?? null;
        $doneId = $statuses->firstWhere('name', 'Done')->id ?? null;
        $showAllDone = $request->boolean('all_done');

        $query = Task::with(['assignedStaff', 'assignees', 'priority', 'project:id,name,project_id'])
            ->withCount([
                'comments',
                'attachments',
                'checklist',
                'checklist as checklist_done_count' => fn ($q) => $q->where('is_done', true),
            ])
            ->where('status', 'active');

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('priority_id')) {
            $query->where('priority_id', $request->priority_id);
        }
        if ($request->filled('assignee')) {
            $request->assignee === 'none'
                ? $query->whereNull('assigned_to')->whereDoesntHave('assignees')
                : $query->where(fn ($q) => $q->where('assigned_to', $request->assignee)
                    ->orWhereHas('assignees', fn ($a) => $a->where('users.id', $request->assignee)));
        }
        if ($request->filled('q')) {
            $term = $request->q;
            $query->where(fn ($q) => $q->where('title', 'like', "%{$term}%")->orWhere('task_id', 'like', "%{$term}%"));
        }
        $due = $request->input('due');
        if ($due === 'overdue') {
            $query->whereNull('actual_due_date')->whereDate('due_date', '<', today());
        } elseif ($due === 'week') {
            $query->whereNull('actual_due_date')->whereBetween('due_date', [today()->toDateString(), today()->addDays(7)->toDateString()]);
        } elseif ($due === 'none') {
            $query->whereNull('due_date');
        }
        if ($request->input('shared') === 'yes') {
            $query->where(fn ($q) => $q->where('client_visible', true)->orWhere('vendor_visible', true));
        }

        $all = $query->orderByRaw('due_date IS NULL, due_date')->orderBy('id')->get();

        // Done column: recent completions only (keeps the board focused), unless asked for all.
        $hiddenDone = 0;
        if ($doneId && !$showAllDone) {
            $cutoff = today()->subDays(30);
            $all = $all->reject(function ($t) use ($doneId, $cutoff, &$hiddenDone) {
                $old = (int) $t->status_id === (int) $doneId && $t->actual_due_date && $t->actual_due_date->lt($cutoff);
                $hiddenDone += $old ? 1 : 0;
                return $old;
            })->values();
        }

        // Tasks with no status sit in the first column instead of disappearing from the board.
        $tasks = $all->groupBy(fn ($t) => $t->status_id ?: $firstStatusId);
        $unread = \App\Support\TaskAccess::unreadCounts(auth()->user(), $all->pluck('id')->all());

        $open = $all->filter(fn ($t) => !$t->isDone());
        $stats = [
            'open'       => $open->count(),
            'overdue'    => $open->filter(fn ($t) => $t->isOverdue())->count(),
            'week'       => $open->filter(fn ($t) => $t->due_date && $t->due_date->between(today(), today()->addDays(7)))->count(),
            'unassigned' => $open->filter(fn ($t) => $t->people()->isEmpty())->count(),
            'done30'     => $all->filter(fn ($t) => $t->actual_due_date && $t->actual_due_date->gte(today()->subDays(30)))->count(),
        ];

        return view('admin.tasks.kanban', [
            'statuses'   => $statuses,
            'tasks'      => $tasks,
            'unread'     => $unread,
            'stats'      => $stats,
            'doneId'     => $doneId,
            'hiddenDone' => $hiddenDone,
            'projects'   => Project::orderBy('name')->get(['id', 'name']),
            'staffs'     => User::employees()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'priorities' => TaskPriority::active()->get(),
            'filtered'   => collect($request->only(['project_id', 'priority_id', 'assignee', 'q', 'due', 'shared']))->filter()->isNotEmpty(),
        ]);
    }

    /**
     * AJAX: move a task to another column (kanban drag & drop).
     * Moving to Done records today as the completion date and sets progress to 100%;
     * moving out of Done reopens it. Every change is logged by the Task model.
     */
    public function updateStatus(Request $request, Task $task)
    {
        $request->validate(['status_id' => 'required|exists:task_statuses,id']);

        $newStatus = TaskStatus::findOrFail($request->status_id);
        $isDone = in_array($newStatus->name, ['Done', 'Completed'], true);

        $task->status_id = $newStatus->id;
        if ($isDone) {
            $task->progress = 100;
            $task->actual_due_date = $task->actual_due_date ?: today();
        } else {
            $task->actual_due_date = null;
            if ($task->progress >= 100) {
                $task->progress = 90;
            }
        }
        $task->save();

        return response()->json([
            'success'  => true,
            'message'  => "{$task->task_id} moved to {$newStatus->name}",
            'status'   => $newStatus->name,
            'progress' => (int) $task->progress,
            'done'     => $isDone,
            'overdue'  => $task->isOverdue(),
            'completed_on' => $task->actual_due_date?->format('d M'),
        ]);
    }

    /**
     * ACTIVE / INACTIVE TOGGLE
     */
    public function toggleStatus(Task $task)
    {
        $task->update([
            'status'=>$task->status === 'active' ? 'inactive' : 'active'
        ]);

        return back()->with('success','Status updated');
    }

    public function trash()
    {
        $tasks = Task::onlyTrashed()->latest()->get();
        return view('admin.tasks.trash', compact('tasks'));
    }

    public function restore($id)
    {
        Task::onlyTrashed()->findOrFail($id)->restore();
        return back()->with('success', 'Task restored');
    }

    public function force($id)
    {
        $task = Task::withTrashed()->findOrFail($id);

        if (!$task->trashed()) {
            return back()->with('info', 'Task is not deleted');
        }

        // Delete all associated documents
        if ($task->documents && is_array($task->documents)) {
            foreach ($task->documents as $document) {
                if (Storage::disk('secure')->exists($document)) {
                    Storage::disk('secure')->delete($document);
                }
            }
        }

        // Clear assigned staff (optional)
        $task->assigned_to = null;
        $task->save();

        // Permanently delete the task
        $task->forceDelete();

        return back()->with('success', 'Task and its documents permanently deleted');
    }

    public function calendar()
    {
        $tasks = Task::select(
                'id',
                'title',
                'start_date',
                'due_date',
                'status_id'
            )
            ->whereNotNull('start_date')
            ->get();

        return view('admin.tasks.calendar', compact('tasks'));
    }



}
