<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QaChecklist extends Model
{
    protected $fillable = ['name', 'discipline', 'points', 'is_active'];
    protected $casts = ['points' => 'array', 'is_active' => 'boolean'];
}
