<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class CostCode extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'parent_id', 'description', 'sort', 'status'];

    public function parent() { return $this->belongsTo(CostCode::class, 'parent_id'); }

    public function label(): string { return $this->code . ' · ' . $this->name; }

    public static function options()
    {
        return static::where('status', 'active')->orderBy('sort')->orderBy('code')->get();
    }
}
