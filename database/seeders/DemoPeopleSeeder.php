<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AttendanceMark;
use App\Models\Holiday;
use App\Models\IncentiveAward;
use App\Models\IncentivePlan;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\Reimbursement;
use App\Models\SalaryAdvance;
use App\Models\SalaryStructure;
use App\Models\Staff;
use App\Models\StatutoryPayment;
use App\Models\TdsChallan;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\IncentiveEngine;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Demo people data (Phase 6): HR login, employee records for the back office, HR details and reporting lines,
 * salary structures (one increment), holidays, leave, attendance exceptions, an advance, expense claims,
 * incentive plans (Q2 approved and paid, Q3 provisional), payroll for Sep and Oct paid with PF / ESI / PT / TDS deposited,
 * and November prepared by HR waiting for approval.
 * Run: php artisan db:seed --class=DemoPeopleSeeder (skips if payroll exists)
 */
class DemoPeopleSeeder extends Seeder
{
    public function run(): void
    {
        if (PayrollRun::withoutGlobalScope('company')->exists()) {
            $this->command?->info('People demo data already present.');

            return;
        }
        $now = now();
        $company = (int) DB::table('companies')->where('is_default', true)->value('id');
        $role = fn ($k) => DB::table('access_roles')->where('key', $k)->value('id');

        // Opening bank sized for a firm with a ~₹9L monthly payroll (the Phase 5 opening was set before salaries existed)
        if ((float) DB::table('accounts')->where('system_key', 'bank')->value('opening_balance') == 2500000) {
            DB::table('accounts')->where('system_key', 'bank')->update(['opening_balance' => 6000000]);
            DB::table('accounts')->where('system_key', 'reserves')->update(['opening_balance' => -5700000]);
        }

        // HR login
        if (!User::where('email', 'hr@test.com')->exists()) {
            DB::table('users')->insert(['name' => 'Meera Sinha', 'email' => 'hr@test.com', 'password' => Hash::make('password'), 'role' => 'admin', 'status' => 'active',
                'access_role_id' => $role('hr'), 'default_company_id' => $company, 'must_change_password' => false, 'created_at' => $now, 'updated_at' => $now]);
        }
        $dept = function ($name) use ($now) {
            return DB::table('departments')->where('name', $name)->value('id') ?? DB::table('departments')->insertGetId(['name' => $name, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        };
        $dMgmt = $dept('Management');
        $dProj = $dept('Projects & Execution');
        $dProc = $dept('Procurement');
        $dAcc = DB::table('departments')->where('name', 'like', 'Accounts%')->value('id');
        $dHr = DB::table('departments')->where('name', 'like', 'HR%')->value('id');
        $dDesign = DB::table('departments')->where('name', 'like', 'Interior Design%')->value('id');
        $dSales = DB::table('departments')->where('name', 'like', 'Sales%')->value('id');
        $full = DB::table('employee_types')->where('name', 'Full Time')->value('id');

        // email => [designation, dept, joined, gross, location, dob, gender, rating, note]
        $people = [
            'director@test.com' => ['Director', $dMgmt, '2019-04-01', 180000, 'Head office, Park Street', '1978-06-14', 'male', 4.5, 'Steady growth, strong client relationships'],
            'accounts@test.com' => ['Finance & Accounts Manager', $dAcc, '2021-07-12', 75000, 'Head office, Park Street', '1986-02-03', 'female', 4.0, 'Clean month-end close'],
            'purchase@test.com' => ['Purchase Manager', $dProc, '2022-01-17', 55000, 'Head office, Park Street', '1988-11-21', 'male', 3.5, 'Improve vendor lead times'],
            'pm@test.com' => ['Senior Project Manager', $dProj, '2020-09-01', 85000, 'Sites, Kolkata', '1984-09-30', 'female', 4.0, 'Good delivery; watch cost overruns on carpentry'],
            'sales@test.com' => ['Sales Manager', $dSales, '2021-03-08', 65000, 'Experience centre', '1989-05-19', 'male', 4.0, 'Strong order book'],
            'hr@test.com' => ['HR Manager', $dHr, '2022-06-01', 50000, 'Head office, Park Street', '1990-12-08', 'female', 4.0, ''],
            'ananya.sen@example.com' => [null, $dDesign, '2021-11-15', 65000, 'Studio & sites', '1992-03-11', 'female', 4.5, 'Excellent site quality'],
            'rahul.dutta@example.com' => ['Project Manager', $dProj, '2022-04-04', 72000, 'Sites, Kolkata', '1987-07-25', 'male', 3.5, ''],
            'moumita.roy@example.com' => [null, $dDesign, '2023-02-01', 40000, 'Studio', '1996-01-17', 'female', 4.0, ''],
            'arjun.bose@example.com' => [null, $dSales, '2024-01-08', 35000, 'Experience centre', '1997-08-02', 'male', 3.0, 'Needs more conversions'],
            'sneha.chatterjee@example.com' => [null, $dAcc, '2023-08-21', 38000, 'Head office, Park Street', '1994-10-12', 'female', 3.5, ''],
            'vikram.das@example.com' => [null, $dProj, '2024-06-10', 19800, 'Sites, Kolkata', '1993-04-28', 'male', 3.5, 'Reliable supervisor'],
            'pooja.nandi@example.com' => [null, $dHr, '2024-09-02', 30000, 'Head office, Park Street', '1998-02-22', 'female', 3.5, ''],
        ];
        $banks = [['HDFC Bank', 'HDFC0000052'], ['ICICI Bank', 'ICIC0000123'], ['State Bank of India', 'SBIN0001234'], ['Axis Bank', 'UTIB0000005']];
        $staffByEmail = [];
        $i = 0;
        foreach ($people as $email => [$desig, $dep, $doj, $gross, $loc, $dob, $gender, $rating, $note]) {
            $u = User::where('email', $email)->first();
            if (!$u) {
                continue;
            }
            $s = Staff::firstOrCreate(['user_id' => $u->id], ['employee_type_id' => $full, 'status' => 'active', 'designation' => $desig]);
            $letters = strtoupper(substr(preg_replace('/[^a-z]/i', '', $u->name), 0, 1));
            $s->fill(['company_id' => $company, 'department_id' => $dep, 'designation' => $desig ?? $s->designation, 'date_of_joining' => $doj, 'work_location' => $loc,
                'date_of_birth' => $dob, 'gender' => $gender, 'pan' => 'A' . chr(65 + $i % 26) . 'CP' . $letters . str_pad((string) (2210 + $i * 37), 4, '0', STR_PAD_LEFT) . chr(70 + $i % 10),
                'uan' => '1009' . str_pad((string) (48211 + $i * 7919), 8, '0', STR_PAD_LEFT), 'esi_no' => $gross <= 21000 ? '31000' . str_pad((string) (55120 + $i), 12, '0', STR_PAD_LEFT) : null,
                'bank_name' => $banks[$i % 4][0], 'ifsc' => $banks[$i % 4][1], 'tax_regime' => 'new', 'emergency_contact' => 'Family · 98300 ' . str_pad((string) (10000 + $i * 731), 5, '0', STR_PAD_LEFT),
                'performance_rating' => $rating, 'performance_note' => $note ?: null, 'salary' => $gross, 'status' => 'active']);
            $s->setBankAccount('5010' . str_pad((string) (2280011 + $i * 3313), 10, '0', STR_PAD_LEFT));
            $s->save();
            $staffByEmail[$email] = $s;
            $basic = round($gross * 0.5);
            $hra = round($gross * 0.2);
            $conv = $gross >= 15000 ? 1600 : 0;
            SalaryStructure::updateOrCreate(['staff_id' => $s->id, 'effective_from' => '2026-04-01'], ['basic' => $basic, 'hra' => $hra, 'conveyance' => $conv,
                'special_allowance' => $gross - $basic - $hra - $conv, 'other_allowance' => 0, 'pf_applicable' => $email !== 'director@test.com', 'pt_applicable' => true, 'note' => 'FY 2026-27 structure']);
            $i++;
        }
        // Mid-year increment
        $ananya = $staffByEmail['ananya.sen@example.com'];
        SalaryStructure::updateOrCreate(['staff_id' => $ananya->id, 'effective_from' => '2026-10-01'], ['basic' => 35100, 'hra' => 14040, 'conveyance' => 1600, 'special_allowance' => 19460,
            'other_allowance' => 0, 'pf_applicable' => true, 'pt_applicable' => true, 'note' => 'Promotion to Lead Designer (+8%)']);
        $ananya->update(['designation' => 'Lead Interior Designer', 'salary' => 70200]);

        // Reporting lines
        $mgr = ['accounts@test.com' => 'director@test.com', 'purchase@test.com' => 'director@test.com', 'pm@test.com' => 'director@test.com', 'sales@test.com' => 'director@test.com',
            'hr@test.com' => 'director@test.com', 'ananya.sen@example.com' => 'pm@test.com', 'rahul.dutta@example.com' => 'pm@test.com', 'moumita.roy@example.com' => 'ananya.sen@example.com',
            'arjun.bose@example.com' => 'sales@test.com', 'sneha.chatterjee@example.com' => 'accounts@test.com', 'vikram.das@example.com' => 'rahul.dutta@example.com', 'pooja.nandi@example.com' => 'hr@test.com'];
        foreach ($mgr as $e => $m) {
            if (isset($staffByEmail[$e], $staffByEmail[$m])) {
                $staffByEmail[$e]->update(['reporting_manager_id' => $staffByEmail[$m]->id]);
            }
        }

        // Holiday calendar (West Bengal, 2026 - edit on the Leave page)
        foreach ([['2026-01-26', 'Republic Day'], ['2026-03-04', 'Holi'], ['2026-04-15', 'Bengali New Year'], ['2026-05-01', 'May Day'], ['2026-08-15', 'Independence Day'],
                     ['2026-10-02', 'Gandhi Jayanti'], ['2026-10-19', 'Durga Puja - Mahashtami'], ['2026-10-20', 'Durga Puja - Mahanavami'], ['2026-10-21', 'Vijaya Dashami'],
                     ['2026-11-09', 'Kali Puja (observed)'], ['2026-11-11', 'Bhai Phonta', true], ['2026-12-25', 'Christmas']] as $h) {
            Holiday::updateOrCreate(['company_id' => $company, 'holiday_date' => $h[0]], ['name' => $h[1], 'optional' => $h[2] ?? false]);
        }

        // Leave
        $lt = LeaveType::pluck('id', 'code');
        $att = app(AttendanceService::class);
        $leave = function ($email, $code, $from, $to, $reason, $status, $by = null, $half = false) use ($staffByEmail, $lt, $att) {
            $s = $staffByEmail[$email];
            $days = $att->leaveDays(Carbon::parse($from), Carbon::parse($to), $half);
            LeaveRequest::create(['staff_id' => $s->id, 'leave_type_id' => $lt[$code], 'from_date' => $from, 'to_date' => $to, 'half_day' => $half, 'days' => $days, 'reason' => $reason,
                'status' => $status, 'decided_by' => $by ? User::where('email', $by)->value('id') : null, 'decided_at' => $by ? Carbon::parse($from)->subDays(3) : null,
                'created_at' => Carbon::parse($from)->subDays(5), 'updated_at' => Carbon::parse($from)->subDays(3)]);
        };
        $leave('rahul.dutta@example.com', 'SL', '2026-09-14', '2026-09-14', 'Fever', 'approved', 'pm@test.com');
        $leave('ananya.sen@example.com', 'CL', '2026-10-26', '2026-10-27', 'Family function in Siliguri', 'approved', 'pm@test.com');
        $leave('vikram.das@example.com', 'LOP', '2026-10-09', '2026-10-09', 'Personal work (no leave left)', 'approved', 'rahul.dutta@example.com');
        $leave('moumita.roy@example.com', 'EL', '2026-11-02', '2026-11-04', 'Trip home', 'approved', 'ananya.sen@example.com');
        $leave('sales@test.com', 'CL', '2026-11-13', '2026-11-13', 'Bank work', 'approved', 'director@test.com', true);
        $leave('sneha.chatterjee@example.com', 'CL', '2026-09-30', '2026-09-30', 'Half-year closing week - asked to move it', 'rejected', 'accounts@test.com');
        $leave('ananya.sen@example.com', 'CL', '2026-11-23', '2026-11-24', 'Sister\'s wedding', 'pending');
        $leave('arjun.bose@example.com', 'CL', '2026-11-20', '2026-11-20', 'Personal', 'pending');
        AttendanceMark::updateOrCreate(['staff_id' => $staffByEmail['vikram.das@example.com']->id, 'work_date' => '2026-11-06'],
            ['status' => 'absent', 'note' => 'Did not report; no intimation', 'marked_by' => User::where('email', 'hr@test.com')->value('id')]);

        // Advance & claims
        $hdfc = Account::key('bank')->id;
        $acc = User::where('email', 'accounts@test.com')->first();
        Auth::setUser($acc);
        SalaryAdvance::create(['staff_id' => $staffByEmail['vikram.das@example.com']->id, 'amount' => 10000, 'monthly_recovery' => 2500, 'reason' => 'Medical expenses for mother',
            'status' => 'paid', 'paid_on' => '2026-10-05', 'mode' => 'IMPS', 'reference' => 'IMPS627805112', 'bank_account_id' => $hdfc, 'approved_by' => $acc->id, 'approved_at' => '2026-10-04 06:00:00']);
        SalaryAdvance::create(['staff_id' => $staffByEmail['arjun.bose@example.com']->id, 'amount' => 15000, 'monthly_recovery' => 5000, 'reason' => 'Two-wheeler repair', 'status' => 'requested']);
        $receipt = function ($label) {
            $im = imagecreatetruecolor(360, 220);
            imagefill($im, 0, 0, imagecolorallocate($im, 252, 250, 245));
            $ink = imagecolorallocate($im, 40, 40, 40);
            imagestring($im, 5, 16, 16, 'RECEIPT', $ink);
            imagestring($im, 3, 16, 60, substr($label, 0, 44), $ink);
            imagestring($im, 2, 16, 190, 'Demo receipt image', imagecolorallocate($im, 150, 150, 150));
            ob_start();
            imagepng($im);
            imagedestroy($im);

            return ob_get_clean();
        };
        $claim = function ($email, $date, $cat, $amt, $desc, $status, $project = null) use ($staffByEmail, $receipt, $acc) {
            $s = $staffByEmail[$email];
            $path = 'reimbursements/' . $s->id . '/demo-' . md5($desc) . '.png';
            Storage::disk('local')->put($path, $receipt($desc . ' Rs ' . $amt));
            Reimbursement::create(['staff_id' => $s->id, 'claim_date' => $date, 'category' => $cat, 'amount' => $amt, 'description' => $desc, 'project_id' => $project, 'receipt_path' => $path,
                'status' => $status, 'decided_by' => $status === 'submitted' ? null : $acc->id, 'decided_at' => $status === 'submitted' ? null : Carbon::parse($date)->addDays(2)]);
        };
        $claim('ananya.sen@example.com', '2026-10-28', 'travel', 1850, 'Cabs to Mukherjee site and vendor visits', 'approved', 1);
        $claim('vikram.das@example.com', '2026-10-15', 'site_purchase', 640, 'Screws and silicone bought locally for site', 'approved', 1);
        $claim('sales@test.com', '2026-11-10', 'food', 3200, 'Client lunch - Kapoor Cafe pitch', 'approved');
        $claim('rahul.dutta@example.com', '2026-11-05', 'mobile', 999, 'Mobile bill - October', 'submitted');

        // Incentive plans; Q2 approved by the director (paid in October), Q3 provisional
        $plans = [];
        foreach (IncentiveEngine::defaults() as $p) {
            $plans[] = IncentivePlan::firstOrCreate(['kind' => $p['kind']], $p + ['is_active' => true]);
        }
        $engine = app(IncentiveEngine::class);
        [$q2, $q2f, $q2t] = IncentiveEngine::quarter(Carbon::parse('2026-08-15'));
        [$q3, $q3f, $q3t] = IncentiveEngine::quarter(today());
        $director = User::where('email', 'director@test.com')->first();
        $q2Awards = collect();
        foreach ($plans as $plan) {
            $q2Awards = $q2Awards->concat($engine->calculate($plan, $q2, $q2f, $q2t));
            $engine->calculate($plan, $q3, $q3f, $q3t);
        }

        // Payroll: HR prepares, accounts approves and pays
        $hr = User::where('email', 'hr@test.com')->first();
        $pay = app(PayrollService::class);
        foreach ([['2026-09', '2026-10-01', 'HDFC-BATCH-0926'], ['2026-10', '2026-11-02', 'HDFC-BATCH-1026']] as [$m, $paidOn, $ref]) {
            if ($m === '2026-10') {   // Q2 incentives approved in the 5 Oct management meeting -> October salary
                foreach ($q2Awards as $a) {
                    $a->update(['status' => 'approved', 'approved_by' => $director->id, 'approved_at' => '2026-10-05 06:00:00', 'note' => 'Q2 reviewed in the management meeting']);
                }
            }
            Auth::setUser($hr);
            $run = $pay->prepare($m, $company);
            $run->forceFill(['created_at' => Carbon::parse($paidOn)->subDays(3)])->saveQuietly();
            Auth::setUser($acc);
            $pay->approve($run->fresh(), $acc);
            $run->refresh()->forceFill(['approved_at' => Carbon::parse($paidOn)->subDay()->setTime(6, 0)])->saveQuietly();
            $pay->pay($run->fresh(), ['paid_on' => $paidOn, 'bank_account_id' => $hdfc, 'reference' => $ref]);
            // statutory deposits and salary TDS
            $slips = $run->payslips()->get();
            $next = Carbon::parse($m . '-01')->addMonthNoOverflow();
            foreach (['pf' => $slips->sum('pf_employee') + $slips->sum('pf_employer'), 'esi' => $slips->sum('esi_employee') + $slips->sum('esi_employer'), 'pt' => $slips->sum('professional_tax')] as $k => $amt) {
                if ($amt > 0 && $next->copy()->day(13)->lte(today())) {
                    StatutoryPayment::create(['company_id' => $company, 'kind' => $k, 'period' => $m, 'amount' => $amt, 'paid_on' => $next->copy()->day(13), 'bank_account_id' => $hdfc,
                        'reference' => strtoupper($k) . '-' . $next->format('ym') . '-' . substr(md5($k . $m), 0, 6), 'created_by' => $acc->id]);
                }
            }
            if ($slips->sum('tds') > 0 && $next->copy()->day(6)->lte(today())) {
                TdsChallan::create(['company_id' => $company, 'section' => '192', 'period' => $m, 'amount' => $slips->sum('tds'), 'interest' => 0,
                    'challan_no' => str_pad((string) (20000 + crc32('192' . $m) % 79999), 5, '0', STR_PAD_LEFT), 'bsr_code' => '0510308', 'deposited_on' => $next->copy()->day(6),
                    'bank_account_id' => $hdfc, 'created_by' => $acc->id]);
            }
        }
        Auth::setUser($hr);
        $nov = $pay->prepare(today()->format('Y-m'), $company);
        $nov->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();

        $this->command?->info('People demo data seeded. HR login: hr@test.com / password.');
    }
}
