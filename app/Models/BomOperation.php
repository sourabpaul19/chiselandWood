<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BomOperation extends Model
{
    public $timestamps = false;

    protected $fillable = ['bom_id', 'sequence', 'name', 'workstation', 'hours', 'rate_per_hour'];
}
