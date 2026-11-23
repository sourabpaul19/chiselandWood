<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Demo back-office team - one login per key role, so approvals and permissions can be tried out.
 * Password for all: "password". Run: php artisan db:seed --class=DemoTeamSeeder (safe to re-run)
 *
 * Also gives the first two demo projects a WBS from the default template with budgets,
 * and tags a few existing expenses / POs to project lines so the budget view has data.
 */
class DemoTeamSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $company = DB::table('companies')->where('is_default', true)->value('id');
        $team = [
            ['Rohit Banerjee', 'director@test.com', 'director'],
            ['Sneha Kapoor', 'accounts@test.com', 'accounts'],
            ['Imran Sheikh', 'purchase@test.com', 'purchase_manager'],
            ['Pallavi Das', 'pm@test.com', 'project_manager'],
            ['Karan Mehta', 'sales@test.com', 'sales'],
        ];
        foreach ($team as [$name, $email, $roleKey]) {
            if (DB::table('users')->where('email', $email)->exists()) {
                continue;
            }
            DB::table('users')->insert([
                'name' => $name, 'email' => $email, 'password' => Hash::make('password'), 'role' => 'admin', 'status' => 'active',
                'access_role_id' => DB::table('access_roles')->where('key', $roleKey)->value('id'),
                'default_company_id' => $company, 'must_change_password' => false, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // WBS + budgets on the first two projects
        $tpl = DB::table('wbs_templates')->where('is_default', true)->value('id');
        $items = DB::table('wbs_template_items')->where('wbs_template_id', $tpl)->orderBy('sort')->get();
        $budgets = [150000, 420000, 310000, 180000, 260000, 140000, 120000, 90000, 950000, 230000, 160000, 40000];
        foreach (DB::table('projects')->whereNull('deleted_at')->orderBy('id')->limit(2)->pluck('id') as $n => $projectId) {
            if (DB::table('project_wbs')->where('project_id', $projectId)->exists()) {
                continue;
            }
            // Cost budget = contract value less the expected margin, spread in the template's proportions
            $pr = DB::table('projects')->where('id', $projectId)->first();
            $target = (float) ($pr->contract_value ?: $pr->estimated_budget) * (1 - (float) ($pr->expected_margin_pct ?: 20) / 100);
            $scale = $target > 0 ? $target / array_sum($budgets) : ($n ? 0.6 : 1);
            foreach ($items as $i => $it) {
                DB::table('project_wbs')->insert([
                    'project_id' => $projectId, 'code' => $it->code, 'name' => $it->name, 'cost_code_id' => $it->cost_code_id,
                    'budget_amount' => round(($budgets[$i] ?? 100000) * $scale, -3), 'sort' => $it->sort, 'status' => 'active',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // Tag up to 4 untagged site expenses and 2 POs to this project's lines (office rent, salaries and utilities stay overheads)
            $lines = DB::table('project_wbs')->where('project_id', $projectId)->get()->keyBy('code');
            foreach (DB::table('expenses')->whereNull('project_id')->whereIn('expense_category_id', DB::table('expense_categories')->whereIn('name', ['Transport', 'Site Expenses'])->pluck('id'))->orderBy('id')->limit(4)->pluck('id') as $k => $expenseId) {
                $line = $lines->values()[[1, 2, 6, 8][$k] ?? 0];
                DB::table('expenses')->where('id', $expenseId)->update(['project_id' => $projectId, 'wbs_id' => $line->id, 'cost_code_id' => $line->cost_code_id]);
            }
            foreach (DB::table('purchase_orders')->whereNull('project_id')->orderBy('id')->limit(2)->pluck('id') as $k => $poId) {
                $line = $lines->values()[[8, 9][$k]];
                DB::table('purchase_orders')->where('id', $poId)->update(['project_id' => $projectId, 'wbs_id' => $line->id, 'cost_code_id' => $line->cost_code_id]);
            }
        }

        $this->command?->info('Demo team added: director@ / accounts@ / purchase@ / pm@ / sales@test.com (password: password).');
    }
}
