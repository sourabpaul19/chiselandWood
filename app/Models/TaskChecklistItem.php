<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskChecklistItem extends Model
{
    protected $fillable = ['task_id', 'title', 'is_done', 'done_by', 'done_at', 'position'];

    protected $casts = ['is_done' => 'boolean', 'done_at' => 'datetime'];

    public function doneBy()
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
