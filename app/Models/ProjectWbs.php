<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class ProjectWbs extends Model
{
    use Auditable;

    protected $table = 'project_wbs';

    protected $fillable = ['project_id', 'code', 'name', 'cost_code_id', 'budget_amount', 'owner_user_id', 'sort', 'status'];

    protected $casts = ['budget_amount' => 'decimal:2'];

    public function project() { return $this->belongsTo(Project::class); }
    public function costCode() { return $this->belongsTo(CostCode::class); }
    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function tasks() { return $this->hasMany(Task::class, 'wbs_id'); }
    public function expenses() { return $this->hasMany(Expense::class, 'wbs_id'); }
    public function purchaseOrders() { return $this->hasMany(PurchaseOrder::class, 'wbs_id'); }

    public function label(): string { return $this->code . ' · ' . $this->name; }

    /** Copy a WBS template onto a project, skipping codes it already has. Returns the number of lines added. */
    public static function applyTemplate(Project $project, WbsTemplate $template): int
    {
        $have = static::where('project_id', $project->id)->pluck('code')->all();
        $added = 0;
        foreach ($template->items as $item) {
            if (in_array($item->code, $have, true)) {
                continue;
            }
            static::create(['project_id' => $project->id, 'code' => $item->code, 'name' => $item->name,
                'cost_code_id' => $item->cost_code_id, 'sort' => $item->sort, 'status' => 'active']);
            $added++;
        }

        return $added;
    }
}
