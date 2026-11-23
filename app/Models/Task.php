<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model {
    use SoftDeletes;

    protected $fillable = [
        'title',
        'project_id',
        'assigned_to',
        'priority_id',
        'status_id',
        'progress',
        'client_visible',
        'vendor_visible',
        'start_date',
        'due_date',
        'actual_due_date',
        'description',
        'documents',
        'status'
    ];

    protected static function booted()
    {
        static::creating(function ($task) {
            // Include trashed tasks, otherwise a deleted last task makes the next number collide.
            $last = Task::withTrashed()->orderBy('id', 'desc')->first();
            $nextNumber = $last ? ((int) substr($last->task_id, 4)) + 1 : 1;

            $task->task_id = 'TASK' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
        });

        static::created(function (Task $task) {
            if (auth()->check()) {
                TaskActivity::log($task->id, 'created', 'created this task');
            }
        });

        // Every change to the fields people care about lands in the task's activity log,
        // whichever screen made it (admin edit, kanban drag, staff portal, task page).
        static::updated(function (Task $task) {
            if (!auth()->check()) {
                return;
            }
            $c = $task->getChanges();
            $o = $task->getOriginal();
            $name = fn ($model, $id) => $id ? ($model::find($id)->name ?? '—') : 'none';
            $date = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y') : 'no date';

            if (array_key_exists('status_id', $c)) {
                TaskActivity::log($task->id, 'status', 'changed status from ' . $name(TaskStatus::class, $o['status_id'] ?? null)
                    . ' to ' . $name(TaskStatus::class, $c['status_id']), ['from' => $o['status_id'] ?? null, 'to' => $c['status_id']]);
            }
            if (array_key_exists('priority_id', $c)) {
                TaskActivity::log($task->id, 'priority', 'changed priority to ' . $name(TaskPriority::class, $c['priority_id']));
            }
            if (array_key_exists('due_date', $c)) {
                TaskActivity::log($task->id, 'due_date', 'moved the due date from ' . $date($o['due_date'] ?? null) . ' to ' . $date($c['due_date']));
            }
            if (array_key_exists('progress', $c)) {
                TaskActivity::log($task->id, 'progress', 'updated progress to ' . (int) $c['progress'] . '%', ['from' => (int) ($o['progress'] ?? 0), 'to' => (int) $c['progress']]);
            }
            if (array_key_exists('title', $c)) {
                TaskActivity::log($task->id, 'title', 'renamed the task to “' . $c['title'] . '”');
            }
            if (array_key_exists('client_visible', $c) || array_key_exists('vendor_visible', $c)) {
                $who = array_filter(['client' => $task->client_visible, 'vendors' => $task->vendor_visible]);
                TaskActivity::log($task->id, 'visibility', $who ? 'shared this task with the ' . implode(' and ', array_keys($who)) : 'made this task internal only', [], true);
            }
        });
    }


    protected $casts = [
        'documents' => 'array',
        'start_date' => 'date',
        'due_date' => 'date',
        'actual_due_date' => 'date',
        'client_visible' => 'boolean',
        'vendor_visible' => 'boolean',
        'progress' => 'integer',
    ];

    public function project() {
        return $this->belongsTo(Project::class);
    }

    public function assignedStaff() {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function priority() {
        return $this->belongsTo(TaskPriority::class);
    }

    public function statusInfo() {
        return $this->belongsTo(TaskStatus::class, 'status_id');
    }

    public function staffs()
    {
        return $this->belongsToMany(Staff::class, 'staff_task', 'task_id', 'staff_id');
    }

    public function assignees()
    {
        return $this->belongsToMany(User::class, 'task_user')->withTimestamps();
    }

    public function comments()
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at');
    }

    public function attachments()
    {
        return $this->hasMany(TaskAttachment::class)->latest();
    }

    public function checklist()
    {
        return $this->hasMany(TaskChecklistItem::class)->orderBy('position')->orderBy('id');
    }

    public function activities()
    {
        return $this->hasMany(TaskActivity::class)->orderBy('created_at');
    }

    /** Everyone working on the task: the main assignee plus any co-assignees. */
    public function people()
    {
        return $this->assignees->push($this->assignedStaff)->filter()->unique('id')->values();
    }

    public function isDone(): bool
    {
        return $this->actual_due_date !== null || optional($this->statusInfo)->name === 'Done';
    }

    public function isOverdue(): bool
    {
        return !$this->isDone() && $this->due_date && $this->due_date->isBefore(today());
    }
}
