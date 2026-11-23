<?php

namespace App\Http\Controllers;

use App\Support\TaskAccess;
use Illuminate\Support\Facades\DB;

/** "Tasks" list for clients and vendors: only tasks the office has shared with them. */
class SharedTasksController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $tasks = TaskAccess::visibleQuery($user)
            ->leftJoin('projects as p', 'p.id', '=', 't.project_id')
            ->leftJoin('task_statuses as ts', 'ts.id', '=', 't.status_id')
            ->leftJoin('task_priorities as tp', 'tp.id', '=', 't.priority_id')
            ->orderByRaw('t.actual_due_date IS NOT NULL, t.due_date IS NULL, t.due_date')
            ->get(['t.id', 't.task_id', 't.title', 't.due_date', 't.actual_due_date', 't.progress', 't.updated_at',
                   'p.name as project', 'p.id as project_id', 'ts.name as status', 'tp.name as priority']);

        $ids = $tasks->pluck('id')->all();
        $unread = TaskAccess::unreadCounts($user, $ids);
        $messages = DB::table('task_comments')->whereIn('task_id', $ids ?: [0])->where('is_internal', false)
            ->groupBy('task_id')->selectRaw('task_id, COUNT(*) n')->pluck('n', 'task_id');

        return view('portal.tasks', compact('tasks', 'unread', 'messages'));
    }
}
