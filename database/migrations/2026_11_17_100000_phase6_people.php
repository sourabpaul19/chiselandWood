<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 - people (blueprint §53-55): employee master, leave & attendance register, salary structures,
 * payroll (PF / ESI / PT / TDS, advances, reimbursements, incentives) posted to the ledger, and the incentive engine.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Employee master: the staff table now covers everyone on the payroll (site staff and back office)
        Schema::table('staff', function (Blueprint $t) {
            $t->foreignId('company_id')->nullable()->after('id')->constrained('companies')->nullOnDelete();
            $t->date('date_of_joining')->nullable()->after('designation');
            $t->date('date_of_exit')->nullable()->after('date_of_joining');
            $t->foreignId('reporting_manager_id')->nullable()->after('date_of_exit')->constrained('staff')->nullOnDelete();
            $t->string('work_location', 120)->nullable()->after('reporting_manager_id');
            $t->date('date_of_birth')->nullable();
            $t->string('gender', 10)->nullable();
            $t->string('pan', 10)->nullable();
            $t->string('uan', 12)->nullable();
            $t->string('esi_no', 17)->nullable();
            $t->string('bank_name', 80)->nullable();
            $t->text('bank_account_encrypted')->nullable();
            $t->string('bank_account_last4', 4)->nullable();
            $t->string('ifsc', 11)->nullable();
            $t->string('tax_regime', 3)->default('new');
            $t->string('emergency_contact', 120)->nullable();
            $t->decimal('performance_rating', 3, 1)->nullable();   // last review, 1-5
            $t->string('performance_note', 500)->nullable();
        });

        Schema::create('salary_structures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->date('effective_from');
            $t->decimal('basic', 12, 2);
            $t->decimal('hra', 12, 2)->default(0);
            $t->decimal('conveyance', 12, 2)->default(0);
            $t->decimal('special_allowance', 12, 2)->default(0);
            $t->decimal('other_allowance', 12, 2)->default(0);
            $t->boolean('pf_applicable')->default(true);
            $t->boolean('pt_applicable')->default(true);
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['staff_id', 'effective_from']);
        });

        Schema::create('leave_types', function (Blueprint $t) {
            $t->id();
            $t->string('code', 5)->unique();
            $t->string('name', 60);
            $t->decimal('annual_quota', 5, 1)->default(0);
            $t->boolean('paid')->default(true);
            $t->boolean('carry_forward')->default(false);
            $t->string('status', 10)->default('active');
            $t->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained('leave_types');
            $t->date('from_date');
            $t->date('to_date');
            $t->boolean('half_day')->default(false);
            $t->decimal('days', 5, 1);
            $t->string('reason', 500);
            $t->string('status', 12)->default('pending');   // pending, approved, rejected, cancelled
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
            $t->index(['staff_id', 'from_date']);
        });

        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->date('holiday_date');
            $t->string('name', 80);
            $t->boolean('optional')->default(false);
            $t->timestamps();
            $t->unique(['company_id', 'holiday_date']);
        });

        // Exceptions to "present": absent / half day marked by HR or the manager (site check-ins also count as present)
        Schema::create('attendance_marks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->date('work_date');
            $t->string('status', 10);    // absent, half_day, present, wfh
            $t->string('note')->nullable();
            $t->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['staff_id', 'work_date']);
        });

        Schema::create('salary_advances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->decimal('monthly_recovery', 12, 2);
            $t->string('reason', 500);
            $t->string('status', 12)->default('requested');   // requested, approved, paid, recovered, rejected
            $t->date('paid_on')->nullable();
            $t->string('mode', 10)->nullable();
            $t->string('reference', 80)->nullable();
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('reimbursements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->date('claim_date');
            $t->string('category', 30);
            $t->decimal('amount', 12, 2);
            $t->string('description', 500);
            $t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->string('receipt_path')->nullable();
            $t->string('status', 12)->default('submitted');   // submitted, approved, rejected, paid
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->unsignedBigInteger('payslip_id')->nullable();
            $t->timestamps();
        });

        Schema::create('incentive_plans', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('kind', 20);           // sales, project_manager
            $t->json('config');               // weights, targets, rates, caps, gates
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('incentive_awards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('incentive_plan_id')->constrained()->cascadeOnDelete();
            $t->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $t->string('period', 12);          // e.g. FY27-Q2
            $t->date('period_from');
            $t->date('period_to');
            $t->decimal('base_amount', 12, 2)->default(0);
            $t->decimal('score', 6, 3)->default(0);
            $t->decimal('amount', 12, 2)->default(0);
            $t->json('breakdown');
            $t->string('status', 12)->default('calculated');   // calculated, approved, rejected, paid
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('payslip_id')->nullable();
            $t->timestamps();
            $t->unique(['incentive_plan_id', 'staff_id', 'period']);
        });

        Schema::create('payroll_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->char('month', 7);              // YYYY-MM
            $t->string('status', 12)->default('draft');   // draft, approved, paid
            $t->decimal('gross', 14, 2)->default(0);
            $t->decimal('deductions', 14, 2)->default(0);
            $t->decimal('net_pay', 14, 2)->default(0);
            $t->decimal('employer_cost', 14, 2)->default(0);
            $t->unsignedInteger('headcount')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->date('paid_on')->nullable();
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->string('payment_reference', 80)->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'month']);
        });

        Schema::create('payslips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('staff_id')->constrained('staff');
            $t->unsignedTinyInteger('days_in_month');
            $t->decimal('paid_days', 5, 1);
            $t->decimal('lop_days', 5, 1)->default(0);
            $t->decimal('basic', 12, 2)->default(0);
            $t->decimal('hra', 12, 2)->default(0);
            $t->decimal('conveyance', 12, 2)->default(0);
            $t->decimal('special_allowance', 12, 2)->default(0);
            $t->decimal('other_allowance', 12, 2)->default(0);
            $t->decimal('bonus', 12, 2)->default(0);
            $t->decimal('incentive', 12, 2)->default(0);
            $t->decimal('gross', 12, 2)->default(0);          // taxable earnings
            $t->decimal('reimbursement', 12, 2)->default(0);  // not taxable
            $t->decimal('pf_employee', 12, 2)->default(0);
            $t->decimal('esi_employee', 12, 2)->default(0);
            $t->decimal('professional_tax', 12, 2)->default(0);
            $t->decimal('tds', 12, 2)->default(0);
            $t->decimal('advance_recovery', 12, 2)->default(0);
            $t->decimal('other_deduction', 12, 2)->default(0);
            $t->string('other_deduction_note')->nullable();
            $t->decimal('total_deductions', 12, 2)->default(0);
            $t->decimal('net_pay', 12, 2)->default(0);
            $t->decimal('pf_employer', 12, 2)->default(0);
            $t->decimal('esi_employer', 12, 2)->default(0);
            $t->json('workings')->nullable();   // how TDS, PF, ESI and proration were worked out
            $t->timestamps();
            $t->unique(['payroll_run_id', 'staff_id']);
        });

        // PF / ESI / professional tax deposits
        Schema::create('statutory_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('kind', 5);             // pf, esi, pt
            $t->char('period', 7);
            $t->decimal('amount', 12, 2);
            $t->date('paid_on');
            $t->string('reference', 40);
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'kind', 'period']);
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        $a = fn ($code, $name, $type, $group, $key) => DB::table('accounts')->insertOrIgnore(['code' => $code, 'name' => $name, 'type' => $type, 'group' => $group,
            'system_key' => $key, 'created_at' => $now, 'updated_at' => $now]);
        $a('1510', 'Salary advances to staff', 'asset', 'Loans & advances', 'staff_advance');
        $a('2302', 'TDS payable - 192 salaries', 'liability', 'Duties & taxes', 'tds_192');
        $a('2500', 'Salaries payable', 'liability', 'Current liabilities', 'salary_payable');
        $a('2510', 'PF payable', 'liability', 'Duties & taxes', 'pf_payable');
        $a('2511', 'ESI payable', 'liability', 'Duties & taxes', 'esi_payable');
        $a('2512', 'Professional tax payable', 'liability', 'Duties & taxes', 'pt_payable');
        $a('6200', 'Salaries & wages', 'expense', 'Indirect expenses', 'salaries');
        $a('6210', 'Employer PF & ESI contribution', 'expense', 'Indirect expenses', 'employer_contribution');
        $a('6220', 'Incentives & bonus', 'expense', 'Indirect expenses', 'incentive_expense');
        $a('6230', 'Staff reimbursements', 'expense', 'Indirect expenses', 'staff_reimbursement');

        foreach ([['CL', 'Casual leave', 8, true, false], ['SL', 'Sick leave', 8, true, false], ['EL', 'Earned leave', 15, true, true], ['LOP', 'Leave without pay', 0, false, false]] as [$c, $n, $q, $p, $cf]) {
            DB::table('leave_types')->insertOrIgnore(['code' => $c, 'name' => $n, 'annual_quota' => $q, 'paid' => $p, 'carry_forward' => $cf, 'created_at' => $now, 'updated_at' => $now]);
        }
        $company = DB::table('companies')->where('is_default', true)->value('id');
        DB::table('staff')->whereNull('company_id')->update(['company_id' => $company]);

        $new = ['hr' => ['view', 'create', 'edit', 'delete', 'approve'], 'payroll' => ['view', 'create', 'edit', 'delete', 'approve'], 'incentives' => ['view', 'create', 'edit', 'approve']];
        foreach ($new as $module => $actions) {
            foreach ($actions as $act) {
                DB::table('permissions')->insertOrIgnore(['key' => "$module.$act", 'module' => $module, 'action' => $act]);
            }
        }
        $grants = [
            'hr' => ['hr.*', 'payroll.view', 'payroll.create', 'payroll.edit', 'incentives.view', 'incentives.create', 'incentives.edit'],
            'director' => ['hr.view', 'hr.approve', 'payroll.view', 'payroll.approve', 'incentives.*'],
            'accounts' => ['hr.view', 'payroll.*', 'incentives.view'],
        ];
        $perms = DB::table('permissions')->whereIn('module', array_keys($new))->get(['id', 'key']);
        foreach ($grants as $roleKey => $list) {
            $roleId = DB::table('access_roles')->where('key', $roleKey)->value('id');
            foreach ($perms as $p) {
                [$m, $act] = explode('.', $p->key);
                foreach ($list as $g) {
                    [$gm, $ga] = explode('.', $g);
                    if ($roleId && $gm === $m && ($ga === '*' || $ga === $act)) {
                        DB::table('access_role_permission')->insertOrIgnore(['access_role_id' => $roleId, 'permission_id' => $p->id]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['statutory_payments', 'payslips', 'payroll_runs', 'incentive_awards', 'incentive_plans', 'reimbursements', 'salary_advances', 'attendance_marks',
                     'holidays', 'leave_requests', 'leave_types', 'salary_structures'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('staff', function (Blueprint $t) {
            $t->dropConstrainedForeignId('company_id');
            $t->dropConstrainedForeignId('reporting_manager_id');
            $t->dropColumn(['date_of_joining', 'date_of_exit', 'work_location', 'date_of_birth', 'gender', 'pan', 'uan', 'esi_no', 'bank_name',
                'bank_account_encrypted', 'bank_account_last4', 'ifsc', 'tax_regime', 'emergency_contact', 'performance_rating', 'performance_note']);
        });
        DB::table('permissions')->whereIn('module', ['hr', 'payroll', 'incentives'])->delete();
        DB::table('accounts')->whereIn('system_key', ['staff_advance', 'tds_192', 'salary_payable', 'pf_payable', 'esi_payable', 'pt_payable', 'salaries',
            'employer_contribution', 'incentive_expense', 'staff_reimbursement'])->delete();
    }
};
