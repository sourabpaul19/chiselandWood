<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteAttendance extends Model
{
    protected $table = 'site_attendance';
    protected $fillable = ['project_id', 'user_id', 'work_date', 'check_in_at', 'check_out_at', 'lat', 'lng', 'accuracy_m', 'method', 'note', 'marked_by'];
    protected $casts = ['work_date' => 'date', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime'];
    public function project() { return $this->belongsTo(Project::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function marker() { return $this->belongsTo(User::class, 'marked_by'); }
    public function hours(): ?float { return $this->check_in_at && $this->check_out_at ? round($this->check_in_at->diffInMinutes($this->check_out_at) / 60, 1) : null; }
}
