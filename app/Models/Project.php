<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Project extends Model
{
    use \App\Models\Concerns\BelongsToCompany, \App\Models\Concerns\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'project_id',
        'name',
        'client_id',
        'project_type_id',
        'project_status_id',
        'start_date',
        'estimated_end_date',
        'actual_end_date',
        'estimated_budget',
        'actual_cost',
        'location',
        'progress',
        'design_file',
        'notes',
        'status',
        // C&W OS project master (blueprint §21)
        'contract_id', 'estimate_id', 'sector', 'project_manager_id', 'project_director_id', 'contract_value', 'revised_end_date',
        'retention_pct', 'advance_pct', 'payment_terms', 'expected_margin_pct', 'risk_level', 'rag_status', 'rag_reason', 'rag_updated_at', 'rag_updated_by',
    ];

    protected $casts = ['start_date' => 'date', 'estimated_end_date' => 'date', 'actual_end_date' => 'date', 'revised_end_date' => 'date',
        'rag_updated_at' => 'datetime', 'contract_value' => 'decimal:2'];

    public function contract() { return $this->belongsTo(Contract::class); }
    public function contracts() { return $this->hasMany(Contract::class); }
    public function estimate() { return $this->belongsTo(Estimate::class); }
    public function projectManager() { return $this->belongsTo(User::class, 'project_manager_id'); }
    public function projectDirector() { return $this->belongsTo(User::class, 'project_director_id'); }
    public function ragUpdater() { return $this->belongsTo(User::class, 'rag_updated_by'); }
    public function milestones() { return $this->hasMany(BillingMilestone::class)->orderBy('sequence'); }
    public function variations() { return $this->hasMany(Variation::class)->latest('id'); }
    public function procurementPlan() { return $this->hasMany(ProcurementPlanItem::class); }
    public function scheduleActivities() { return $this->hasMany(ScheduleActivity::class)->orderBy('sort')->orderBy('start_date'); }
    public function dailyReports() { return $this->hasMany(DailyReport::class)->latest('report_date'); }
    public function workOrders() { return $this->hasMany(WorkOrder::class); }
    public function drawings() { return $this->hasMany(Drawing::class); }
    public function snags() { return $this->hasMany(Snag::class); }

    /** End date that counts: revised if set, else the original. */
    public function dueDate() { return $this->revised_end_date ?? $this->estimated_end_date; }

    /** Share of the schedule elapsed today (0-100) - the planned % for schedule variance. */
    public function plannedProgress(): ?int
    {
        $start = $this->start_date; $end = $this->dueDate();
        if (!$start || !$end || $end->lte($start)) { return null; }
        return (int) max(0, min(100, round($start->diffInDays(now(), false) / $start->diffInDays($end) * 100)));
    }

    /** RAG the numbers suggest (blueprint §22). [status, reasons[]] */
    public function suggestedRag(array $m = []): array
    {
        $reasons = []; $level = 'green';
        $bump = function ($to, $why) use (&$level, &$reasons) { $reasons[] = $why; if ($to === 'red' || $level === 'green') { $level = $to; } };
        $done = (int) $this->progress >= 100 || optional($this->projectStatus)->name === 'Completed';
        $due = $this->dueDate();
        if (!$done && $due && $due->isPast()) { $bump('red', 'Past its completion date'); }
        $planned = $this->plannedProgress();
        if (!$done && $planned !== null && $planned - (int) $this->progress >= 25) { $bump('red', 'Progress ' . ($planned - (int) $this->progress) . ' points behind schedule'); }
        elseif (!$done && $planned !== null && $planned - (int) $this->progress >= 10) { $bump('amber', 'Progress ' . ($planned - (int) $this->progress) . ' points behind schedule'); }
        $budget = (float) ($m['budget'] ?? $this->estimated_budget);
        $spent = (float) ($m['committed'] ?? 0) + (float) ($m['actual'] ?? $this->actual_cost);
        if ($budget > 0) {
            $used = $spent / $budget * 100;
            if ($used > 100) { $bump('red', 'Cost ' . round($used) . '% of budget'); }
            elseif (!$done && $used > (int) $this->progress + 15) { $bump('amber', 'Spending (' . round($used) . '%) ahead of progress (' . (int) $this->progress . '%)'); }
        }
        if ($this->risk_level === 'high') { $bump('amber', 'Marked high risk'); }
        return [$level, $reasons];
    }

    /** Manual RAG if set, otherwise the suggestion. */
    public function rag(array $m = []): string { return $this->rag_status ?: $this->suggestedRag($m)[0]; }


    protected static function boot()
    {
        parent::boot();

        static::creating(function ($project) {

            if (!$project->project_id) {
                $lastProject = self::withTrashed()->withoutGlobalScope('company')
                    ->orderBy('id', 'desc')
                    ->first();

                $number = 1;

                if ($lastProject && $lastProject->project_id) {
                    $number = (int) substr($lastProject->project_id, 3) + 1;
                }

                $project->project_id = 'PRJ' . str_pad($number, 5, '0', STR_PAD_LEFT);
            }
        });
    }

    // public function client()
    // {
    //     return $this->belongsTo(Client::class);
    // }

    public function type()
    {
        return $this->belongsTo(ProjectType::class, 'project_type_id');
    }

    public function projectStatus()
    {
        return $this->belongsTo(ProjectStatus::class);
    }

    public function staffs(): BelongsToMany
    {
        return $this->belongsToMany(
            Staff::class,
            'project_staff',
            'project_id',
            'staff_id'
        )->withTimestamps();
    }

    public function vendors()
    {
        return $this->belongsToMany(Vendor::class, 'project_vendor');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function wbs()
    {
        return $this->hasMany(ProjectWbs::class)->orderBy('sort')->orderBy('code');
    }

    public function warehouses()
    {
        return $this->hasMany(Warehouse::class);
    }

    public function comments()
    {
        return $this->hasMany(ProjectComment::class)->whereNull('parent_id');
    }


}