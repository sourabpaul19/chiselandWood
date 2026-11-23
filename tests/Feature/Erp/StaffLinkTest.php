<?php

namespace Tests\Feature\Erp;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Every employee is one staff record linked to one login; how they sign in (staff portal / back office) is separate. */
class StaffLinkTest extends TestCase
{
    public function test_every_staff_record_has_exactly_one_live_login(): void
    {
        $this->assertSame(0, Staff::whereNull('user_id')->count(), 'Employee with no login');
        $this->assertSame(0, Staff::whereDoesntHave('user')->count(), 'Employee linked to a missing user');
        $this->assertSame(0, DB::table('staff')->whereNotNull('user_id')->select('user_id')->groupBy('user_id')->havingRaw('COUNT(*) > 1')->get()->count(), 'Two employee records for one login');
        $this->assertSame(0, User::where('role', 'staff')->whereDoesntHave('staff')->count(), 'Staff-portal login with no employee record');
    }

    public function test_staff_codes_use_one_format(): void
    {
        $this->assertSame([], Staff::withTrashed()->pluck('staff_id')->reject(fn ($c) => preg_match('/^STF\d{5}$/', (string) $c))->values()->all());
        $s = Staff::create(['user_id' => User::where('email', 'admin@test.com')->value('id'), 'status' => 'active']);
        $this->assertMatchesRegularExpression('/^STF\d{5}$/', $s->staff_id);
    }

    public function test_staff_list_shows_back_office_employees_too(): void
    {
        $this->as('hr@test.com')->get('/admin/staff')->assertOk()
            ->assertSee('Pallavi Das')->assertSee('Back office')->assertSee('Vikram Das')->assertSee('Staff portal');
    }

    public function test_managers_can_be_assigned_tasks(): void
    {
        $ids = User::employees()->where('status', 'active')->pluck('email');
        $this->assertContains('pm@test.com', $ids);
        $this->assertContains('vikram.das@example.com', $ids);
        $this->assertNotContains('rohan.mukherjee@example.com', $ids);   // clients are not employees
    }

    public function test_staff_page_cannot_switch_off_a_back_office_login(): void
    {
        $pm = User::where('email', 'pm@test.com')->first();
        $this->as('hr@test.com')->post("/admin/staff/{$pm->id}/status-toggle")->assertNotFound();
        $this->assertSame('active', $pm->fresh()->status);
    }

    public function test_hr_can_give_a_back_office_login_an_employee_record_once(): void
    {
        $u = User::create(['name' => 'Test Manager', 'email' => 'test.manager@example.com', 'password' => 'x', 'role' => 'admin', 'status' => 'active',
            'access_role_id' => DB::table('access_roles')->where('key', 'accounts')->value('id')]);
        $data = ['user_id' => $u->id, 'department_id' => DB::table('departments')->value('id'), 'designation' => 'Manager', 'date_of_joining' => '2026-06-01'];
        $this->as('hr@test.com')->post('/admin/hr/employees', $data)->assertRedirect();
        $this->assertTrue($u->fresh()->isEmployee());
        $this->as('hr@test.com')->post('/admin/hr/employees', $data)->assertStatus(422);
        $this->assertSame(1, Staff::where('user_id', $u->id)->count());
    }
}
