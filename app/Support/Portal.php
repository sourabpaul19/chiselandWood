<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Staff;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;

/**
 * Who is logged in to a portal, and what they are allowed to see.
 * Every client / vendor / staff portal page should resolve its data through here,
 * so one person can never open another person's invoices, projects or comments.
 */
class Portal
{
    public static function client(): Client
    {
        $client = Client::where('user_id', auth()->id())->first();
        abort_unless($client, 403, 'Your login is not linked to a client record. Please contact us.');

        return $client;
    }

    public static function vendor(): Vendor
    {
        $vendor = Vendor::where('user_id', auth()->id())->first();
        abort_unless($vendor, 403, 'Your login is not linked to a vendor record. Please contact us.');

        return $vendor;
    }

    public static function staff(): Staff
    {
        $staff = Staff::where('user_id', auth()->id())->first();
        abort_unless($staff, 403, 'Your login is not linked to a staff record. Please contact HR.');

        return $staff;
    }

    /** Project ids the logged-in user may see (and comment on). */
    public static function projectIds(): array
    {
        $user = auth()->user();

        return match ($user->role) {
            'client' => DB::table('projects')->whereNull('deleted_at')->where('client_id', self::client()->id)->pluck('id')->all(),
            'vendor' => DB::table('project_vendor')->where('vendor_id', self::vendor()->id)->pluck('project_id')->all(),
            'staff'  => DB::table('project_staff')->where('staff_id', self::staff()->id)->pluck('project_id')
                            ->merge(DB::table('tasks')->whereNull('deleted_at')->where('assigned_to', $user->id)->whereNotNull('project_id')->pluck('project_id'))
                            ->unique()->values()->all(),
            default  => [],
        };
    }

    public static function authorizeProject(int $projectId): void
    {
        abort_unless(in_array($projectId, self::projectIds(), false), 404);
    }

    /** Tasks assigned to a user (directly or as one of several assignees) that are not finished. */
    public static function openTasksQuery(int $userId)
    {
        $doneId = DB::table('task_statuses')->where('name', 'Done')->value('id');

        return self::tasksQuery($userId)
            ->whereNull('t.actual_due_date')
            ->when($doneId, fn ($q) => $q->where(fn ($w) => $w->whereNull('t.status_id')->orWhere('t.status_id', '!=', $doneId)));
    }

    public static function tasksQuery(int $userId)
    {
        return DB::table('tasks as t')
            ->whereNull('t.deleted_at')
            ->where('t.status', 'active')
            ->where(function ($q) use ($userId) {
                $q->where('t.assigned_to', $userId)
                  ->orWhereExists(fn ($e) => $e->from('task_user')->whereColumn('task_user.task_id', 't.id')->where('task_user.user_id', $userId));
            });
    }
}
