<?php

namespace App\Support;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who can do what on a task.
 *
 *  admin  - everything.
 *  staff  - view + comment on tasks they're assigned to, or that belong to a project they're on;
 *           update status / progress / checklist only on tasks assigned to them.
 *  client - view + comment on tasks marked "visible to client" on their own projects.
 *  vendor - view + comment on tasks marked "visible to vendors" on projects they're assigned to.
 *
 * Internal notes and internal files are only ever shown to admin and staff.
 */
class TaskAccess
{
    public static function canView(User $u, Task $t): bool
    {
        return match ($u->role) {
            'admin'  => true,
            'staff'  => self::isAssignee($u, $t) || ($t->project_id && in_array($t->project_id, self::staffProjectIds($u), false)),
            'client' => $t->client_visible && $t->project_id
                        && DB::table('projects as p')->join('clients as c', 'c.id', '=', 'p.client_id')
                            ->where('p.id', $t->project_id)->where('c.user_id', $u->id)->exists(),
            'vendor' => $t->vendor_visible && $t->project_id
                        && DB::table('project_vendor as pv')->join('vendors as v', 'v.id', '=', 'pv.vendor_id')
                            ->where('pv.project_id', $t->project_id)->where('v.user_id', $u->id)->exists(),
            default  => false,
        };
    }

    /** Change status, progress and checklist. */
    public static function canWork(User $u, Task $t): bool
    {
        return $u->role === 'admin' || ($u->role === 'staff' && self::isAssignee($u, $t));
    }

    /** Edit title, dates, assignees and visibility. */
    public static function canManage(User $u): bool
    {
        return $u->role === 'admin';
    }

    public static function seesInternal(User $u): bool
    {
        return in_array($u->role, ['admin', 'staff'], true);
    }

    public static function isAssignee(User $u, Task $t): bool
    {
        return (int) $t->assigned_to === (int) $u->id
            || DB::table('task_user')->where('task_id', $t->id)->where('user_id', $u->id)->exists();
    }

    public static function staffProjectIds(User $u): array
    {
        return DB::table('project_staff as ps')->join('staff as s', 's.id', '=', 'ps.staff_id')
            ->where('s.user_id', $u->id)->pluck('ps.project_id')->all();
    }

    /** Tasks the user may see, as a query on `tasks as t` (for lists). */
    public static function visibleQuery(User $u)
    {
        $q = DB::table('tasks as t')->whereNull('t.deleted_at')->where('t.status', 'active');

        return match ($u->role) {
            'admin'  => $q,
            'staff'  => $q->where(function ($w) use ($u) {
                            $w->where('t.assigned_to', $u->id)
                              ->orWhereExists(fn ($e) => $e->from('task_user')->whereColumn('task_user.task_id', 't.id')->where('task_user.user_id', $u->id))
                              ->orWhereIn('t.project_id', self::staffProjectIds($u) ?: [0]);
                        }),
            'client' => $q->where('t.client_visible', true)
                          ->whereIn('t.project_id', DB::table('projects as p')->join('clients as c', 'c.id', '=', 'p.client_id')
                              ->where('c.user_id', $u->id)->whereNull('p.deleted_at')->pluck('p.id')->all() ?: [0]),
            'vendor' => $q->where('t.vendor_visible', true)
                          ->whereIn('t.project_id', DB::table('project_vendor as pv')->join('vendors as v', 'v.id', '=', 'pv.vendor_id')
                              ->where('v.user_id', $u->id)->pluck('pv.project_id')->all() ?: [0]),
            default  => $q->whereRaw('1 = 0'),
        };
    }

    /** New comments (from other people) since the user last opened each task: [task_id => count]. */
    public static function unreadCounts(User $u, array $taskIds): array
    {
        if (!$taskIds) {
            return [];
        }

        return DB::table('task_comments as c')
            ->leftJoin('task_reads as r', fn ($j) => $j->on('r.task_id', '=', 'c.task_id')->where('r.user_id', $u->id))
            ->whereIn('c.task_id', $taskIds)
            ->where('c.user_id', '!=', $u->id)
            ->when(!self::seesInternal($u), fn ($q) => $q->where('c.is_internal', false))
            ->where(fn ($q) => $q->whereNull('r.last_read_at')->orWhereColumn('c.created_at', '>', 'r.last_read_at'))
            ->groupBy('c.task_id')
            ->selectRaw('c.task_id as tid, COUNT(*) as n')
            ->pluck('n', 'tid')
            ->map(fn ($n) => (int) $n)->all();
    }
}
