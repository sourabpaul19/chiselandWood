<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WbsTemplateItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['wbs_template_id', 'code', 'name', 'cost_code_id', 'sort'];

    public function template() { return $this->belongsTo(WbsTemplate::class, 'wbs_template_id'); }
    public function costCode() { return $this->belongsTo(CostCode::class); }
}
