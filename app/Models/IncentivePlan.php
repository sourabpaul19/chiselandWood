<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Configurable incentive rules (blueprint §55): weights, targets, rates and gates live in config, not code. */
class IncentivePlan extends Model
{
    public const KINDS = ['sales' => 'Sales', 'project_manager' => 'Project manager'];

    protected $fillable = ['name', 'kind', 'config', 'is_active'];

    protected $casts = ['config' => 'array', 'is_active' => 'boolean'];

    public function awards() { return $this->hasMany(IncentiveAward::class); }
}
