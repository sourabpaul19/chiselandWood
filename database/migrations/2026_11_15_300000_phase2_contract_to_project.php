<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C&W OS - Phase 2: contract to project.
 *
 *  contracts (+ documents)  : LOI / work order / agreement with advance, retention, LD, security, PG, insurance, warranty
 *  billing_milestones       : billing schedule per contract / project, linked to invoices when raised
 *  variations               : variation requests that change the contract value only once approved
 *  procurement_plan_items   : materials & subcontracts to buy, generated from the estimate
 *  projects                 : project-master fields (contract value, PM, director, retention, RAG status …)
 *  invoices / service_invoices : project_id so billing can be tracked per project
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('contract_no', 20)->unique();
            $t->string('title');
            $t->enum('contract_type', ['loi', 'work_order', 'agreement'])->default('work_order');
            $t->string('client_reference', 100)->nullable();          // client's WO / PO number
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('estimate_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('estimate_version_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->date('contract_date');
            $t->date('start_date')->nullable();
            $t->date('completion_date')->nullable();
            $t->decimal('contract_value', 15, 2);                      // excl. GST
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->decimal('advance_pct', 5, 2)->nullable();
            $t->decimal('retention_pct', 5, 2)->nullable();
            $t->unsignedSmallInteger('retention_release_days')->nullable();  // after handover
            $t->decimal('ld_pct_per_week', 5, 2)->nullable();
            $t->decimal('ld_cap_pct', 5, 2)->nullable();
            $t->decimal('security_deposit_pct', 5, 2)->nullable();
            $t->decimal('performance_guarantee_amount', 15, 2)->nullable();
            $t->date('pg_expiry_date')->nullable();
            $t->string('insurance_policy', 120)->nullable();
            $t->date('insurance_expiry_date')->nullable();
            $t->unsignedSmallInteger('warranty_months')->nullable();
            $t->unsignedSmallInteger('payment_terms_days')->nullable();
            $t->text('payment_terms')->nullable();
            $t->text('variation_rules')->nullable();
            $t->boolean('allow_variation_before_approval')->default(false);
            $t->date('handover_date')->nullable();
            $t->enum('status', ['draft', 'active', 'completed', 'closed', 'terminated'])->default('draft');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('contract_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $t->string('type', 30);
            $t->string('title');
            $t->string('path');
            $t->string('original_name');
            $t->unsignedInteger('size')->default(0);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('projects', function (Blueprint $t) {
            $t->foreignId('contract_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
            $t->foreignId('estimate_id')->nullable()->after('contract_id')->constrained()->nullOnDelete();
            $t->string('sector', 60)->nullable()->after('project_type_id');
            $t->foreignId('project_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('project_director_id')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('contract_value', 15, 2)->nullable();
            $t->date('revised_end_date')->nullable();
            $t->decimal('retention_pct', 5, 2)->nullable();
            $t->decimal('advance_pct', 5, 2)->nullable();
            $t->string('payment_terms', 500)->nullable();
            $t->decimal('expected_margin_pct', 6, 2)->nullable();
            $t->enum('risk_level', ['low', 'medium', 'high'])->nullable();
            $t->enum('rag_status', ['green', 'amber', 'red'])->nullable();
            $t->string('rag_reason', 500)->nullable();
            $t->timestamp('rag_updated_at')->nullable();
            $t->foreignId('rag_updated_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('billing_milestones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contract_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sequence')->default(1);
            $t->string('milestone');
            $t->decimal('percent', 6, 2)->default(0);
            $t->decimal('amount', 15, 2)->default(0);                  // excl. GST
            $t->date('due_date')->nullable();
            $t->enum('status', ['planned', 'due', 'invoiced', 'paid'])->default('planned');
            $t->string('invoice_type', 10)->nullable();               // product | service
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->string('notes', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('variations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('variation_no', 20)->unique();
            $t->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->string('title');
            $t->text('description')->nullable();
            $t->enum('reason', ['client_request', 'design_change', 'site_condition', 'specification_change', 'omission', 'other'])->default('client_request');
            $t->string('requested_by_name')->nullable();              // who asked at the client
            $t->date('requested_on')->nullable();
            $t->decimal('amount', 15, 2);                             // + addition / - omission, excl. GST
            $t->decimal('cost_estimate', 15, 2)->nullable();
            $t->smallInteger('time_impact_days')->default(0);
            $t->enum('status', ['draft', 'pending', 'approved', 'rejected', 'withdrawn'])->default('draft');
            $t->boolean('client_approved')->default(false);
            $t->string('client_approval_ref', 120)->nullable();
            $t->boolean('execution_allowed')->default(false);         // may work start before approval?
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('procurement_plan_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->foreignId('rate_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('type', ['material', 'subcontract', 'other'])->default('material');
            $t->string('name');
            $t->string('specification', 500)->nullable();
            $t->decimal('quantity', 14, 3)->default(0);
            $t->string('uom', 20)->nullable();
            $t->decimal('budget_rate', 15, 2)->default(0);
            $t->decimal('budget_amount', 15, 2)->default(0);
            $t->date('required_by')->nullable();
            $t->enum('status', ['planned', 'requested', 'ordered', 'received', 'cancelled'])->default('planned');
            $t->timestamps();
        });

        foreach (['invoices', 'service_invoices'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->foreignId('project_id')->nullable()->after('client_id')->constrained()->nullOnDelete());
        }

        $this->seed();
    }

    private function seed(): void
    {
        $new = ['contracts' => ['view', 'create', 'edit', 'delete', 'approve'], 'variations' => ['view', 'create', 'edit', 'delete', 'approve']];
        foreach ($new as $module => $actions) {
            foreach ($actions as $a) {
                DB::table('permissions')->insertOrIgnore(['key' => "$module.$a", 'module' => $module, 'action' => $a]);
            }
        }
        $grants = [
            'director' => ['contracts.*', 'variations.*'],
            'project_manager' => ['contracts.view', 'variations.view', 'variations.create', 'variations.edit'],
            'accounts' => ['contracts.view', 'variations.view'],
            'sales' => ['contracts.view', 'contracts.create', 'contracts.edit', 'variations.view', 'variations.create'],
            'purchase_manager' => ['contracts.view'],
        ];
        $perms = DB::table('permissions')->whereIn('module', array_keys($new))->get(['id', 'key']);
        foreach ($grants as $roleKey => $list) {
            $roleId = DB::table('access_roles')->where('key', $roleKey)->value('id');
            foreach ($perms as $p) {
                [$m, $a] = explode('.', $p->key);
                foreach ($list as $g) {
                    [$gm, $ga] = explode('.', $g);
                    if ($roleId && $gm === $m && ($ga === '*' || $ga === $a)) {
                        DB::table('access_role_permission')->insertOrIgnore(['access_role_id' => $roleId, 'permission_id' => $p->id]);
                    }
                }
            }
        }

        // Variations: Project Manager reviews, Director signs off from ₹1 lakh
        $now = now();
        $role = fn ($k) => DB::table('access_roles')->where('key', $k)->value('id');
        $rule = DB::table('approval_rules')->insertGetId(['document_type' => 'variation', 'name' => 'Variations', 'min_amount' => 0, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now]);
        DB::table('approval_rule_steps')->insert([
            ['approval_rule_id' => $rule, 'sequence' => 1, 'access_role_id' => $role('project_manager'), 'user_id' => null, 'min_amount' => 0, 'label' => 'Project manager review'],
            ['approval_rule_id' => $rule, 'sequence' => 2, 'access_role_id' => $role('director'), 'user_id' => null, 'min_amount' => 100000, 'label' => 'Director sign-off (₹1 lakh+)'],
        ]);

        // Existing projects: contract value = budget until a contract is attached; RAG starts unset (computed on screen)
        DB::table('projects')->whereNull('contract_value')->update(['contract_value' => DB::raw('estimated_budget')]);
    }

    public function down(): void
    {
        DB::table('approval_rules')->where('document_type', 'variation')->delete();
        foreach (['invoices', 'service_invoices'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('project_id'));
        }
        Schema::dropIfExists('procurement_plan_items');
        Schema::dropIfExists('variations');
        Schema::dropIfExists('billing_milestones');
        Schema::table('projects', function (Blueprint $t) {
            foreach (['contract_id', 'estimate_id', 'project_manager_id', 'project_director_id', 'rag_updated_by'] as $fk) {
                $t->dropConstrainedForeignId($fk);
            }
            $t->dropColumn(['sector', 'contract_value', 'revised_end_date', 'retention_pct', 'advance_pct', 'payment_terms', 'expected_margin_pct',
                'risk_level', 'rag_status', 'rag_reason', 'rag_updated_at']);
        });
        Schema::dropIfExists('contract_documents');
        Schema::dropIfExists('contracts');
        \App\Models\Permission::whereIn('module', ['contracts', 'variations'])->delete();
    }
};
