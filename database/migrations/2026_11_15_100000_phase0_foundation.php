<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C&W OS - Phase 0 foundation.
 *
 *  Group structure : companies (legal entities) -> branches (each with its own GSTIN) -> warehouses / sites
 *  Costing         : cost_codes, wbs_templates (+ items), project_wbs; project / WBS / cost-code tags on transactions
 *  Ownership       : company_id on transaction tables (existing rows -> the default company)
 *  Access          : access_roles, permissions, access_role_permission; users.access_role_id / default_company_id
 *  Approvals       : approval_rules (+ steps), approval_requests, approval_actions
 *  Notifications   : Laravel's notifications table (in-app; email when mail is configured)
 *  Audit           : audit_logs
 */
return new class extends Migration
{
    /** Transaction tables that belong to a company. */
    private const COMPANY_TABLES = ['projects', 'leads', 'invoices', 'service_invoices', 'credit_notes', 'payments',
        'purchase_orders', 'goods_receipts', 'expenses'];

    public function up(): void
    {
        /* ============================== Group structure ============================== */
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();                 // CW01, CW02…
            $t->string('legal_name');
            $t->string('trade_name')->nullable();
            $t->string('entity_type', 40)->nullable();        // Proprietorship / Pvt Ltd / LLP…
            $t->string('business_line', 120)->nullable();     // Turnkey, Retail, Manufacturing…
            $t->string('pan', 10)->nullable();
            $t->string('cin', 21)->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('address', 500)->nullable();
            $t->string('state', 50)->nullable();
            $t->string('pincode', 6)->nullable();
            $t->string('invoice_prefix', 20)->nullable();
            $t->string('logo')->nullable();
            $t->boolean('is_default')->default(false);
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->string('gstin', 15)->nullable();
            $t->string('state', 50);
            $t->string('address', 500)->nullable();
            $t->string('pincode', 6)->nullable();
            $t->string('phone', 20)->nullable();
            $t->boolean('is_head_office')->default(false);
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['company_id', 'code']);
            $t->unique('gstin');
        });

        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->enum('type', ['warehouse', 'experience_centre', 'site', 'factory', 'transit'])->default('warehouse');
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();  // for site stores
            $t->string('address', 500)->nullable();
            $t->foreignId('manager_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('is_default')->default(false);
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
            $t->softDeletes();
        });

        /* ============================== Cost codes & WBS ============================== */
        Schema::create('cost_codes', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('name');
            $t->foreignId('parent_id')->nullable()->constrained('cost_codes')->nullOnDelete();
            $t->string('description', 500)->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
        });

        Schema::create('wbs_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->foreignId('project_type_id')->nullable()->constrained('project_types')->nullOnDelete();
            $t->string('description', 500)->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('wbs_template_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('wbs_template_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('project_wbs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('budget_amount', 15, 2)->default(0);
            $t->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
            $t->unique(['project_id', 'code']);
        });

        /* ============================== Company + costing tags ============================== */
        foreach (self::COMPANY_TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete());
        }
        foreach (['expenses', 'purchase_orders'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
                $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        Schema::table('tasks', fn (Blueprint $t) => $t->foreignId('wbs_id')->nullable()->after('project_id')->constrained('project_wbs')->nullOnDelete());
        Schema::table('expenses', fn (Blueprint $t) => $t->enum('approval_status', ['approved', 'pending', 'rejected'])->default('approved')->after('is_approved'));

        /* ============================== Access ============================== */
        Schema::create('access_roles', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->string('name');
            $t->string('description', 255)->nullable();
            $t->boolean('is_super')->default(false);     // full control, bypasses permission checks
            $t->boolean('is_system')->default(false);    // cannot be deleted
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('key', 80)->unique();             // e.g. purchase.approve
            $t->string('module', 40);
            $t->string('action', 20);
        });
        Schema::create('access_role_permission', function (Blueprint $t) {
            $t->foreignId('access_role_id')->constrained()->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $t->primary(['access_role_id', 'permission_id']);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('access_role_id')->nullable()->after('role')->constrained('access_roles')->nullOnDelete();
            $t->foreignId('default_company_id')->nullable()->after('access_role_id')->constrained('companies')->nullOnDelete();
        });

        /* ============================== Approvals ============================== */
        Schema::create('approval_rules', function (Blueprint $t) {
            $t->id();
            $t->string('document_type', 40);            // purchase_order | expense | …
            $t->string('name');
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();   // null = all companies
            $t->decimal('min_amount', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('approval_rule_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('approval_rule_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('sequence');
            $t->foreignId('access_role_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('min_amount', 15, 2)->default(0);   // step only applies at/above this amount
            $t->string('label', 80)->nullable();
        });
        Schema::create('approval_requests', function (Blueprint $t) {
            $t->id();
            $t->string('document_type', 40);
            $t->unsignedBigInteger('document_id');
            $t->string('title');
            $t->decimal('amount', 15, 2)->default(0);
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('approval_rule_id')->nullable()->constrained()->nullOnDelete();
            $t->json('steps');                            // resolved steps: [{sequence, role_id, user_id, label}]
            $t->unsignedTinyInteger('current_step')->default(1);
            $t->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['document_type', 'document_id']);
            $t->index('status');
        });
        Schema::create('approval_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('step');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('action', ['approved', 'rejected', 'submitted', 'cancelled']);
            $t->string('comment', 1000)->nullable();
            $t->boolean('is_override')->default(false);
            $t->timestamp('created_at')->useCurrent();
        });

        /* ============================== Notifications & audit ============================== */
        if (!Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('type');
                $t->morphs('notifiable');
                $t->text('data');
                $t->timestamp('read_at')->nullable();
                $t->timestamps();
            });
        }
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event', 20);                     // created | updated | deleted | restored | login | approval
            $t->string('auditable_type', 120)->nullable();
            $t->unsignedBigInteger('auditable_id')->nullable();
            $t->string('label')->nullable();             // human-readable record name, e.g. "Invoice INV-…"
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('url', 500)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['auditable_type', 'auditable_id']);
            $t->index('created_at');
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        $setting = fn ($k, $d = null) => DB::table('settings')->where('key', $k)->value('value') ?? $d;

        /* ---- Entity 01 from current settings; existing data belongs to it ---- */
        $gstin = $setting('gstin');
        $companyId = DB::table('companies')->insertGetId([
            'code' => 'CW01', 'legal_name' => $setting('company_name', 'Chisel & Wood'), 'trade_name' => 'Chisel & Wood',
            'business_line' => 'Interior design, furniture, furnishings, hardware, turnkey execution',
            'pan' => $gstin ? substr($gstin, 2, 10) : null, 'email' => $setting('admin_email'),
            'address' => $setting('company_address'), 'state' => $setting('company_state', 'WB'), 'pincode' => $setting('pincode'),
            'invoice_prefix' => $setting('invoice_prefix', 'INV-'), 'is_default' => true, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $branchId = DB::table('branches')->insertGetId([
            'company_id' => $companyId, 'code' => 'HO', 'name' => 'Head Office', 'gstin' => $gstin,
            'state' => $setting('company_state', 'WB'), 'address' => $setting('company_address'), 'pincode' => $setting('pincode'),
            'is_head_office' => true, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('warehouses')->insert([
            'company_id' => $companyId, 'branch_id' => $branchId, 'code' => 'WH-CENTRAL', 'name' => 'Central Warehouse',
            'type' => 'warehouse', 'is_default' => true, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (self::COMPANY_TABLES as $table) {
            DB::table($table)->whereNull('company_id')->update(['company_id' => $companyId]);
        }

        /* ---- Cost codes (blueprint §8) ---- */
        $codes = ['Civil', 'Flooring', 'False Ceiling', 'Electrical', 'Plumbing', 'HVAC', 'Painting', 'UPVC', 'Furniture', 'Hardware',
            'Furnishing', 'MEP', 'Labour', 'Transport', 'Site Overhead', 'Design', 'Professional Fees', 'Equipment', 'Miscellaneous'];
        $codeIds = [];
        foreach ($codes as $i => $name) {
            $code = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            $codeIds[$name] = DB::table('cost_codes')->insertGetId(['code' => $code, 'name' => $name, 'sort' => $i + 1,
                'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        }

        /* ---- WBS template (blueprint §9) ---- */
        $tpl = DB::table('wbs_templates')->insertGetId(['name' => 'Standard turnkey project', 'is_default' => true,
            'description' => 'Preliminaries to handover - the default structure for every new project.', 'created_at' => $now, 'updated_at' => $now]);
        $wbs = [['Preliminaries', 'Site Overhead'], ['Civil', 'Civil'], ['Electrical', 'Electrical'], ['Plumbing', 'Plumbing'],
            ['Flooring', 'Flooring'], ['False Ceiling', 'False Ceiling'], ['Painting', 'Painting'], ['UPVC', 'UPVC'],
            ['Furniture', 'Furniture'], ['Furnishing', 'Furnishing'], ['MEP', 'MEP'], ['Handover', 'Miscellaneous']];
        foreach ($wbs as $i => [$name, $cost]) {
            DB::table('wbs_template_items')->insert(['wbs_template_id' => $tpl, 'code' => 'WBS-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                'name' => $name, 'cost_code_id' => $codeIds[$cost] ?? null, 'sort' => $i + 1]);
        }

        /* ---- Permissions & roles ---- */
        foreach (config('permissions.modules') as $module => $def) {
            foreach ($def['actions'] as $action) {
                DB::table('permissions')->insert(['key' => "$module.$action", 'module' => $module, 'action' => $action]);
            }
        }
        $permIds = DB::table('permissions')->pluck('id', 'key');
        foreach (config('permissions.roles') as $key => $role) {
            $roleId = DB::table('access_roles')->insertGetId([
                'key' => $key, 'name' => $role['name'], 'description' => $role['description'] ?? null,
                'is_super' => $role['super'] ?? false, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($this->expand($role['grants'] ?? [], $permIds->keys()->all()) as $perm) {
                DB::table('access_role_permission')->insert(['access_role_id' => $roleId, 'permission_id' => $permIds[$perm]]);
            }
        }
        $superId = DB::table('access_roles')->where('key', 'super_admin')->value('id');
        DB::table('users')->where('role', 'admin')->whereNull('access_role_id')->update(['access_role_id' => $superId, 'default_company_id' => $companyId]);
        DB::table('users')->whereNull('default_company_id')->update(['default_company_id' => $companyId]);

        /* ---- Default approval rules ---- */
        $roleId = fn ($k) => DB::table('access_roles')->where('key', $k)->value('id');
        $po = DB::table('approval_rules')->insertGetId(['document_type' => 'purchase_order', 'name' => 'Purchase orders', 'min_amount' => 0,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('approval_rule_steps')->insert([
            ['approval_rule_id' => $po, 'sequence' => 1, 'access_role_id' => $roleId('purchase_manager'), 'user_id' => null, 'min_amount' => 0, 'label' => 'Purchase review'],
            ['approval_rule_id' => $po, 'sequence' => 2, 'access_role_id' => $roleId('director'), 'user_id' => null, 'min_amount' => 100000, 'label' => 'Director sign-off (₹1 lakh+)'],
        ]);
        $ex = DB::table('approval_rules')->insertGetId(['document_type' => 'expense', 'name' => 'Expenses ₹10,000 and above', 'min_amount' => 10000,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('approval_rule_steps')->insert([
            ['approval_rule_id' => $ex, 'sequence' => 1, 'access_role_id' => $roleId('accounts'), 'user_id' => null, 'min_amount' => 0, 'label' => 'Accounts check'],
            ['approval_rule_id' => $ex, 'sequence' => 2, 'access_role_id' => $roleId('director'), 'user_id' => null, 'min_amount' => 50000, 'label' => 'Director sign-off (₹50,000+)'],
        ]);
    }

    /** "projects.*" / "*.view" / "purchase.approve" -> concrete permission keys */
    private function expand(array $grants, array $all): array
    {
        $out = [];
        foreach ($grants as $g) {
            [$m, $a] = explode('.', $g);
            foreach ($all as $key) {
                [$km, $ka] = explode('.', $key);
                if (($m === '*' || $m === $km) && ($a === '*' || $a === $ka)) {
                    $out[$key] = true;
                }
            }
        }

        return array_keys($out);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('approval_actions');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_rule_steps');
        Schema::dropIfExists('approval_rules');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('access_role_id');
            $t->dropConstrainedForeignId('default_company_id');
        });
        Schema::dropIfExists('access_role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('access_roles');
        Schema::table('expenses', fn (Blueprint $t) => $t->dropColumn('approval_status'));
        Schema::table('tasks', fn (Blueprint $t) => $t->dropConstrainedForeignId('wbs_id'));
        foreach (['expenses', 'purchase_orders'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('project_id');
                $t->dropConstrainedForeignId('wbs_id');
                $t->dropConstrainedForeignId('cost_code_id');
            });
        }
        foreach (self::COMPANY_TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('company_id'));
        }
        Schema::dropIfExists('project_wbs');
        Schema::dropIfExists('wbs_template_items');
        Schema::dropIfExists('wbs_templates');
        Schema::dropIfExists('cost_codes');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('companies');
    }
};
