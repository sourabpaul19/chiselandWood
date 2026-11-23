<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Staff extends Model
{
    use \App\Models\Concerns\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'staff_id',
        'phone',
        'department_id',
        'employee_type_id',
        'designation',
        'skills',
        'salary',
        'document',
        'notes',
        'status',
        // employee master (Phase 6)
        'company_id', 'date_of_joining', 'date_of_exit', 'reporting_manager_id', 'work_location', 'date_of_birth', 'gender', 'pan', 'uan', 'esi_no',
        'bank_name', 'bank_account_encrypted', 'bank_account_last4', 'ifsc', 'tax_regime', 'emergency_contact', 'performance_rating', 'performance_note',
    ];

    protected $casts = ['date_of_joining' => 'date', 'date_of_exit' => 'date', 'date_of_birth' => 'date', 'performance_rating' => 'decimal:1'];

    protected $hidden = ['bank_account_encrypted'];

    public function manager() { return $this->belongsTo(Staff::class, 'reporting_manager_id'); }
    public function reports() { return $this->hasMany(Staff::class, 'reporting_manager_id'); }
    public function salaryStructures() { return $this->hasMany(SalaryStructure::class)->orderByDesc('effective_from'); }
    public function leaveRequests() { return $this->hasMany(LeaveRequest::class)->latest('from_date'); }
    public function payslips() { return $this->hasMany(Payslip::class)->latest('id'); }
    public function advances() { return $this->hasMany(SalaryAdvance::class)->latest('id'); }
    public function reimbursements() { return $this->hasMany(Reimbursement::class)->latest('claim_date'); }
    public function incentiveAwards() { return $this->hasMany(IncentiveAward::class)->latest('period_to'); }

    public function name(): string { return $this->user?->name ?? $this->staff_id; }

    /** Salary structure in force on a date. */
    public function structureOn($date): ?SalaryStructure
    {
        return $this->salaryStructures()->where('effective_from', '<=', \Carbon\Carbon::parse($date)->toDateString())->first();
    }

    public function isOnPayroll(\Carbon\Carbon $monthEnd): bool
    {
        return $this->status === 'active' && (!$this->date_of_joining || $this->date_of_joining->lte($monthEnd))
            && (!$this->date_of_exit || $this->date_of_exit->gte($monthEnd->copy()->startOfMonth()));
    }

    /** The employee record of the signed-in user (back office or staff portal). */
    public static function forUser(?User $u): ?self
    {
        return $u ? self::with('user')->where('user_id', $u->id)->first() : null;
    }

    public function setBankAccount(?string $number): void
    {
        $digits = preg_replace('/\D/', '', (string) $number);
        $this->bank_account_encrypted = $digits ? encrypt($digits) : null;
        $this->bank_account_last4 = $digits ? substr($digits, -4) : null;
    }

    /* ======================
       RELATIONSHIPS
    ====================== */

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function employeeType()
    {
        return $this->belongsTo(EmployeeType::class);
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(
            Project::class,
            'project_staff',
            'staff_id',
            'project_id'
        )->withTimestamps();
    }

    /* ======================
       MODEL EVENTS
    ====================== */

    protected static function booted()
    {
        /* ======================
           AUTO STAFF ID: STF00001, STF00002 ... - the one place staff codes are made,
           however the employee is added (Staff page, HR, seeders). Deleted staff keep their number.
        ====================== */
        static::creating(function ($staff) {
            if (!empty($staff->staff_id)) {
                return;
            }
            $lastNumber = (int) DB::table('staff')->selectRaw("MAX(CAST(REGEXP_REPLACE(staff_id, '[^0-9]', '') AS UNSIGNED)) as max_no")->value('max_no');
            $staff->staff_id = 'STF' . str_pad((string) ($lastNumber + 1), 5, '0', STR_PAD_LEFT);
        });

        /* ======================
           SOFT DELETE SYNC
        ====================== */
        static::deleting(function ($staff) {

            // Soft delete USER when STAFF soft deleted
            if (!$staff->isForceDeleting()) {
                $staff->user()->delete();
            }

            // Force delete USER when STAFF force deleted
            if ($staff->isForceDeleting()) {
                $staff->user()->withTrashed()->forceDelete();
            }
        });

        /* ======================
           RESTORE SYNC
        ====================== */
        static::restoring(function ($staff) {
            $staff->user()->withTrashed()->restore();
        });
    }
}
