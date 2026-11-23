<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskActivity extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['task_id', 'user_id', 'type', 'summary', 'is_internal', 'meta'];

    protected $casts = ['is_internal' => 'boolean', 'meta' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Record something that happened on a task, attributed to the signed-in user. */
    public static function log(int $taskId, string $type, string $summary, array $meta = [], bool $internal = false): self
    {
        return static::create([
            'task_id' => $taskId, 'user_id' => auth()->id(), 'type' => $type,
            'summary' => $summary, 'meta' => $meta ?: null, 'is_internal' => $internal,
        ]);
    }
}
