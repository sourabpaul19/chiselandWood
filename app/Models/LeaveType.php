<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $fillable = ['code', 'name', 'annual_quota', 'paid', 'carry_forward', 'status'];

    protected $casts = ['paid' => 'boolean', 'carry_forward' => 'boolean'];
}
