<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceMark extends Model
{
    public const STATUSES = ['present' => 'Present', 'wfh' => 'Work from home', 'half_day' => 'Half day', 'absent' => 'Absent'];

    protected $fillable = ['staff_id', 'work_date', 'status', 'note', 'marked_by'];

    protected $casts = ['work_date' => 'date'];

    public function staff() { return $this->belongsTo(Staff::class); }
}
