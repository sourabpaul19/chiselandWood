<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskAttachment;
use App\Models\TaskChecklistItem;
use App\Models\TaskComment;
use App\Models\TaskStatus;
use App\Support\TaskAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The task page shared by admin, staff, clients and vendors:
 * details, checklist, discussion (with internal notes), files and a full activity log.
 * Permissions come from App\Support\TaskAccess.
 */
class TaskWorkspaceController extends Controller
{
    private const FILE_RULE = 'file|max:10240|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,dwg,dxf,skp,zip';

    public function show(Task $task)
    {
        $user = auth()->user();
        abort_unless(TaskAccess::canView($user, $task), 404);

        $internal = TaskAccess::seesInternal($user);
        $task->load(['project.client.user', 'assignedStaff', 'assignees', 'priority', 'statusInfo', 'checklist.doneBy']);

        $comments = TaskComment::with(['user', 'attachments'])->where('task_id', $task->id)
            ->when(!$internal, fn ($q) => $q->where('is_internal', false))->get();
        $activities = TaskActivity::with('user')->where('task_id', $task->id)
            ->when(!$internal, fn ($q) => $q->where('is_internal', false))->get();

        // One timeline: messages and changes in the order they happened.
        $timeline = $comments->map(fn ($c) => ['kind' => 'comment', 'at' => $c->created_at, 'item' => $c])
            ->concat($activities->map(fn ($a) => ['kind' => 'activity', 'at' => $a->created_at, 'item' => $a]))
            ->sortBy(fn ($e) => $e['at']->timestamp . ($e['kind'] === 'activity' ? '0' : '1'))
            ->values();

        $files = TaskAttachment::with('user')->where('task_id', $task->id)
            ->when(!$internal, fn ($q) => $q->where('is_internal', false))->latest()->get();

        $lastRead = DB::table('task_reads')->where('task_id', $task->id)->where('user_id', $user->id)->value('last_read_at');
        DB::table('task_reads')->updateOrInsert(['task_id' => $task->id, 'user_id' => $user->id], ['last_read_at' => now()]);

        return view('tasks.workspace', [
            'task'      => $task,
            'timeline'  => $timeline,
            'files'     => $files,
            'statuses'  => TaskStatus::where('status', 'active')->whereNull('deleted_at')->orderBy('id')->get(),
            'canWork'   => TaskAccess::canWork($user, $task),
            'canManage' => TaskAccess::canManage($user),
            'internal'  => $internal,
            'lastRead'  => $lastRead ? \Carbon\Carbon::parse($lastRead) : null,
            'backUrl'   => $this->backUrl($user->role, $task),
            'stats'     => [
                'comments' => $comments->count(),
                'files'    => $files->count() + ($internal ? count($task->documents ?? []) : 0),
            ],
        ]);
    }

    /* ------------------------------------------------------------------ discussion */

    public function comment(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canView($user, $task), 404);

        $request->validate([
            'body'    => 'nullable|string|max:5000|required_without:files',
            'files'   => 'nullable|array|max:10',
            'files.*' => self::FILE_RULE,
        ], ['body.required_without' => 'Write a message or attach a file.']);

        $internal = TaskAccess::seesInternal($user) && $request->boolean('is_internal');

        $comment = TaskComment::create([
            'task_id' => $task->id, 'user_id' => $user->id, 'user_type' => $user->role,
            'body' => trim((string) $request->body), 'is_internal' => $internal,
        ]);
        $this->storeFiles($request, $task, $comment->id, $internal);

        return redirect()->to(route('tasks.show', $task) . '#c' . $comment->id)
            ->with('task_status', $internal ? 'Internal note added.' : 'Message posted.');
    }

    public function updateComment(Request $request, TaskComment $comment)
    {
        abort_unless((int) $comment->user_id === (int) auth()->id(), 403, 'You can only edit your own messages.');
        $request->validate(['body' => 'required|string|max:5000']);

        $comment->update(['body' => trim($request->body), 'edited_at' => now()]);

        return redirect()->to(route('tasks.show', $comment->task_id) . '#c' . $comment->id)->with('task_status', 'Message updated.');
    }

    public function deleteComment(TaskComment $comment)
    {
        $user = auth()->user();
        abort_unless((int) $comment->user_id === (int) $user->id || $user->role === 'admin', 403);

        foreach ($comment->attachments as $a) {
            Storage::disk('local')->delete($a->path);
        }
        $taskId = $comment->task_id;
        $comment->delete();

        return redirect()->route('tasks.show', $taskId)->with('task_status', 'Message deleted.');
    }

    /* ------------------------------------------------------------------ status & progress */

    public function updateWork(Request $request, Task $task)
    {
        abort_unless(TaskAccess::canWork($request->user(), $task), 403);

        $data = $request->validate([
            'status_id' => 'nullable|exists:task_statuses,id',
            'progress'  => 'nullable|integer|min:0|max:100',
        ]);

        if (!empty($data['status_id'])) {
            $name = TaskStatus::find($data['status_id'])->name;
            $task->status_id = $data['status_id'];
            if ($name === 'Done') {
                $task->actual_due_date = $task->actual_due_date ?: today();
                $task->progress = 100;
            } else {
                $task->actual_due_date = null;
                if ($task->progress >= 100) {
                    $task->progress = 90;
                }
            }
        }
        if (array_key_exists('progress', $data) && $data['progress'] !== null && empty($data['status_id'])) {
            $task->progress = (int) $data['progress'];
        }

        $task->save(); // the Task model logs what changed

        return back()->with('task_status', 'Task updated.');
    }

    public function updateVisibility(Request $request, Task $task)
    {
        abort_unless(TaskAccess::canManage($request->user()), 403);
        abort_if(!$task->project_id && ($request->boolean('client_visible') || $request->boolean('vendor_visible')), 422,
            'Link the task to a project before sharing it with a client or vendor.');

        $task->update([
            'client_visible' => $request->boolean('client_visible'),
            'vendor_visible' => $request->boolean('vendor_visible'),
        ]);

        return back()->with('task_status', 'Sharing updated.');
    }

    /* ------------------------------------------------------------------ checklist */

    public function addChecklist(Request $request, Task $task)
    {
        abort_unless(TaskAccess::canWork($request->user(), $task), 403);
        $request->validate(['title' => 'required|string|max:255']);

        $item = $task->checklist()->create([
            'title' => $request->title,
            'position' => (int) $task->checklist()->max('position') + 1,
        ]);
        TaskActivity::log($task->id, 'checklist', 'added checklist item “' . $item->title . '”');
        $this->syncProgressFromChecklist($task);

        return back()->with('task_status', 'Checklist item added.');
    }

    public function toggleChecklist(TaskChecklistItem $item)
    {
        $task = Task::findOrFail($item->task_id);
        abort_unless(TaskAccess::canWork(auth()->user(), $task), 403);

        $done = !$item->is_done;
        $item->update(['is_done' => $done, 'done_by' => $done ? auth()->id() : null, 'done_at' => $done ? now() : null]);
        TaskActivity::log($task->id, 'checklist', ($done ? 'completed' : 'reopened') . ' “' . $item->title . '”');
        $this->syncProgressFromChecklist($task);

        return back();
    }

    public function deleteChecklist(TaskChecklistItem $item)
    {
        $task = Task::findOrFail($item->task_id);
        abort_unless(TaskAccess::canWork(auth()->user(), $task), 403);

        TaskActivity::log($task->id, 'checklist', 'removed checklist item “' . $item->title . '”');
        $item->delete();
        $this->syncProgressFromChecklist($task);

        return back()->with('task_status', 'Checklist item removed.');
    }

    /* ------------------------------------------------------------------ files */

    public function upload(Request $request, Task $task)
    {
        $user = $request->user();
        abort_unless(TaskAccess::canView($user, $task), 404);
        $request->validate(['files' => 'required|array|max:10', 'files.*' => self::FILE_RULE]);

        $internal = TaskAccess::seesInternal($user) && $request->boolean('is_internal');
        $n = $this->storeFiles($request, $task, null, $internal);

        return back()->with('task_status', $n . ' ' . \Illuminate\Support\Str::plural('file', $n) . ' uploaded.');
    }

    public function download(TaskAttachment $attachment)
    {
        $user = auth()->user();
        $task = Task::findOrFail($attachment->task_id);
        abort_unless(TaskAccess::canView($user, $task), 404);
        abort_if($attachment->is_internal && !TaskAccess::seesInternal($user), 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        $inline = request()->boolean('inline') && ($attachment->isImage() || $attachment->mime === 'application/pdf');

        return $inline
            ? response()->file(Storage::disk('local')->path($attachment->path), ['Content-Type' => $attachment->mime])
            : Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function deleteFile(TaskAttachment $attachment)
    {
        $user = auth()->user();
        abort_unless((int) $attachment->user_id === (int) $user->id || $user->role === 'admin', 403);

        Storage::disk('local')->delete($attachment->path);
        TaskActivity::log($attachment->task_id, 'file', 'removed file “' . $attachment->original_name . '”', [], $attachment->is_internal);
        $attachment->delete();

        return back()->with('task_status', 'File removed.');
    }

    /* ------------------------------------------------------------------ helpers */

    private function storeFiles(Request $request, Task $task, ?int $commentId, bool $internal): int
    {
        $n = 0;
        foreach ((array) $request->file('files', []) as $file) {
            $path = $file->store('task-files/' . $task->id, 'local');
            TaskAttachment::create([
                'task_id' => $task->id, 'task_comment_id' => $commentId, 'user_id' => auth()->id(),
                'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
                'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'is_internal' => $internal,
            ]);
            $n++;
        }
        if ($n && !$commentId) {
            TaskActivity::log($task->id, 'file', 'uploaded ' . $n . ' ' . \Illuminate\Support\Str::plural('file', $n), [], $internal);
        }

        return $n;
    }

    /** With a checklist, progress follows it (unless the task is already done). */
    private function syncProgressFromChecklist(Task $task): void
    {
        $task->refresh();
        $total = $task->checklist()->count();
        if (!$total || $task->actual_due_date) {
            return;
        }
        $pct = (int) round($task->checklist()->where('is_done', true)->count() / $total * 100);
        if ($pct !== (int) $task->progress) {
            $task->update(['progress' => $pct]);
        }
    }

    private function backUrl(string $role, Task $task): string
    {
        return match ($role) {
            'admin'  => route('admin.tasks.index'),
            'staff'  => route('staff.tasks'),
            'client' => route('client.tasks'),
            'vendor' => route('vendor.tasks'),
            default  => url('/'),
        };
    }
}
