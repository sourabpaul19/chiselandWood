<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobApplication extends Model
{
    public const STATUSES = ['new' => 'New', 'shortlisted' => 'Shortlisted', 'interview' => 'Interview', 'hired' => 'Hired', 'rejected' => 'Not selected'];
    public const TONES = ['new' => 'warn', 'shortlisted' => 'info', 'interview' => 'info', 'hired' => 'pos', 'rejected' => 'muted'];

    protected $fillable = ['job_opening_id', 'name', 'email', 'phone', 'message', 'resume', 'status', 'notes', 'handled_by'];

    public function opening() { return $this->belongsTo(JobOpening::class, 'job_opening_id')->withTrashed(); }
    public function handler() { return $this->belongsTo(User::class, 'handled_by'); }
}
