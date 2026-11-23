<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaskAttachment extends Model
{
    protected $fillable = ['task_id', 'task_comment_id', 'user_id', 'path', 'original_name', 'mime', 'size', 'is_internal'];

    protected $casts = ['is_internal' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function humanSize(): string
    {
        $b = (int) $this->size;

        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB';
    }

    public function icon(): string
    {
        $ext = strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION));

        return match (true) {
            $this->isImage()                          => 'fa-file-image',
            $ext === 'pdf'                            => 'fa-file-pdf',
            in_array($ext, ['doc', 'docx'])           => 'fa-file-word',
            in_array($ext, ['xls', 'xlsx', 'csv'])    => 'fa-file-excel',
            in_array($ext, ['dwg', 'dxf', 'skp'])     => 'fa-compass-drafting',
            default                                   => 'fa-file',
        };
    }
}
