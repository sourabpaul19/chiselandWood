<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may use the site screens (DPR, attendance, schedule, snags, safety, inspections) of a project.
 *  - back office: their role permission (site.*, quality.*)
 *  - staff portal (site engineers / supervisors): only projects they are assigned to or manage;
 *    they can record (create / edit) but not review, verify or close.
 */
class SiteAccess
{
    /** Staff may do these on their own projects. */
    private const STAFF_CAN = ['site.view', 'site.create', 'site.edit', 'quality.view', 'quality.create', 'quality.edit'];

    public static function projectIds(User $u): array
    {
        if ($u->role === 'admin') {
            return DB::table('projects')->whereNull('deleted_at')->pluck('id')->all();
        }
        if ($u->role !== 'staff') {
            return [];
        }
        $staffId = DB::table('staff')->where('user_id', $u->id)->value('id');

        return DB::table('projects')->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('project_manager_id', $u->id)
                ->orWhereIn('id', DB::table('project_staff')->where('staff_id', $staffId ?? 0)->select('project_id')))
            ->pluck('id')->all();
    }

    public static function can(User $u, Project $project, string $perm): bool
    {
        if ($u->role === 'admin') {
            return $u->hasPermission($perm);
        }

        return $u->role === 'staff' && in_array($perm, self::STAFF_CAN, true) && in_array($project->id, self::projectIds($u), false);
    }

    public static function authorize(Project $project, string $perm): void
    {
        abort_unless(self::can(auth()->user(), $project, $perm), 403, 'You do not have access to this for ' . $project->name . '.');
    }

    /** Layout for the shared pages. */
    public static function layout(): string
    {
        return auth()->user()->role === 'admin' ? 'layouts.admin' : 'layouts.portal';
    }
}
