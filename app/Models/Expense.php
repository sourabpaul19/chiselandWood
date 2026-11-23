<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use \App\Models\Concerns\BelongsToCompany, \App\Models\Concerns\Auditable;
    protected $fillable = ['bank_account_id', 
        'expense_number',
        'expense_category_id',
        'expense_date',
        'amount',
        'payment_method',
        'note',
        'is_approved',
        'created_by',
        'project_id', 'wbs_id', 'cost_code_id', 'approval_status',
    ];

    public function project() { return $this->belongsTo(Project::class); }
    public function wbs() { return $this->belongsTo(ProjectWbs::class, 'wbs_id'); }
    public function costCode() { return $this->belongsTo(CostCode::class); }


    public function category()
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    protected static function booted()
    {
        // Salaries for a month that has a payroll run are already in the books through payroll - don't book them twice (Phase 8).
        static::saving(function (Expense $e) {
            if ($e->approval_status !== 'approved' || !$e->expense_date) {
                return;
            }
            $cat = ExpenseCategory::find($e->expense_category_id)?->name;
            $month = \Carbon\Carbon::parse($e->expense_date)->format('Y-m');
            if ($cat && preg_match('/salar|wage/i', $cat) && \Illuminate\Support\Facades\DB::table('payroll_runs')->where('month', $month)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['expense_category_id' =>
                    'Salaries for ' . \Carbon\Carbon::parse($e->expense_date)->format('M Y') . ' are booked through the payroll run - record them there, not as an expense.']);
            }
        });
    }
}
