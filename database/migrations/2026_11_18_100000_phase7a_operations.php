<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7A (blueprint §64-69): asset register with depreciation, after-sales (warranties, AMC, service tickets),
 * manufacturing (BOM, production orders, job cards, QC, finished goods) and the control tower permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        /* ---------------- Assets ---------------- */
        Schema::create('assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('asset_code', 20)->unique();
            $t->string('name');
            $t->string('category', 30);
            $t->string('make_model')->nullable();
            $t->string('serial_no', 80)->nullable();
            $t->date('purchase_date');
            $t->string('supplier')->nullable();
            $t->string('invoice_ref', 60)->nullable();
            $t->decimal('cost', 14, 2);
            $t->decimal('opening_wdv', 14, 2);               // book value when it entered these books
            $t->date('opening_date');                        // the date of that book value
            $t->decimal('depreciation_rate', 5, 2);          // % a year, written-down value
            $t->decimal('depreciation_to_date', 14, 2)->default(0);
            $t->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->foreignId('custodian_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->date('warranty_until')->nullable();
            $t->unsignedSmallInteger('maintenance_interval_days')->nullable();
            $t->date('next_maintenance_on')->nullable();
            $t->string('status', 15)->default('in_use');    // in_use, in_store, at_site, under_repair, disposed
            $t->boolean('capitalise_now')->default(false);   // bought after go-live: post Dr fixed assets / Cr bank
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->date('disposed_on')->nullable();
            $t->decimal('disposal_value', 14, 2)->nullable();
            $t->string('disposal_note')->nullable();
            $t->string('notes', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('asset_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->string('type', 15);          // transfer, maintenance, repair, depreciation, disposal, note
            $t->date('event_date');
            $t->string('summary');
            $t->decimal('cost', 12, 2)->default(0);
            $t->string('vendor')->nullable();
            $t->json('meta')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('depreciation_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->date('period_from');
            $t->date('period_to');
            $t->decimal('amount', 14, 2)->default(0);
            $t->json('lines');               // asset_id => [opening, days, amount]
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        /* ---------------- After-sales ---------------- */
        Schema::create('warranties', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained('clients');
            $t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->string('title');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('scope', 1000)->nullable();
            $t->timestamps();
        });
        Schema::create('amc_contracts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('amc_no', 20)->unique();
            $t->foreignId('client_id')->constrained('clients');
            $t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->decimal('value', 12, 2);
            $t->unsignedTinyInteger('visits_included')->default(2);
            $t->string('scope', 1000)->nullable();
            $t->string('status', 12)->default('active');   // active, expired, cancelled
            $t->foreignId('service_invoice_id')->nullable()->constrained('service_invoices')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('service_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('ticket_no', 20)->unique();
            $t->foreignId('client_id')->constrained('clients');
            $t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->foreignId('warranty_id')->nullable()->constrained('warranties')->nullOnDelete();
            $t->foreignId('amc_contract_id')->nullable()->constrained('amc_contracts')->nullOnDelete();
            $t->string('coverage', 12);      // warranty, amc, chargeable
            $t->string('source', 12)->default('phone');   // portal, phone, visit, preventive
            $t->string('category', 20);
            $t->string('title');
            $t->text('description');
            $t->string('priority', 8)->default('medium');
            $t->timestamp('sla_due_at')->nullable();
            $t->string('status', 12)->default('open');    // open, assigned, scheduled, in_progress, resolved, closed, cancelled
            $t->foreignId('technician_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->date('scheduled_for')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->text('resolution')->nullable();
            $t->decimal('labour_cost', 12, 2)->default(0);
            $t->decimal('parts_cost', 12, 2)->default(0);
            $t->decimal('charge_amount', 12, 2)->default(0);
            $t->foreignId('service_invoice_id')->nullable()->constrained('service_invoices')->nullOnDelete();
            $t->unsignedTinyInteger('feedback_rating')->nullable();
            $t->string('feedback_comment', 1000)->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('service_visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->date('visit_date');
            $t->decimal('hours', 5, 2)->default(1);
            $t->string('notes', 1000);
            $t->string('outcome', 12)->default('in_progress');   // in_progress, resolved, revisit
            $t->timestamps();
        });
        Schema::create('service_parts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->constrained('inventory_items');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->decimal('quantity', 12, 3);
            $t->decimal('rate', 12, 2);
            $t->decimal('value', 12, 2);
            $t->timestamps();
        });

        /* ---------------- Manufacturing ---------------- */
        Schema::create('boms', function (Blueprint $t) {
            $t->id();
            $t->string('bom_no', 20)->unique();
            $t->foreignId('product_item_id')->constrained('inventory_items');
            $t->string('name');
            $t->unsignedSmallInteger('version')->default(1);
            $t->decimal('overhead_pct', 5, 2)->default(10);
            $t->decimal('target_margin_pct', 5, 2)->default(30);
            $t->decimal('selling_price', 12, 2)->nullable();      // set price; empty = cost / (1 - target margin)
            $t->boolean('is_active')->default(true);
            $t->string('notes', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('bom_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bom_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->constrained('inventory_items');
            $t->decimal('quantity', 12, 3);
            $t->decimal('scrap_pct', 5, 2)->default(0);
            $t->unsignedSmallInteger('sort')->default(0);
        });
        Schema::create('bom_operations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bom_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sequence');
            $t->string('name', 80);
            $t->string('workstation', 60)->nullable();
            $t->decimal('hours', 6, 2);
            $t->decimal('rate_per_hour', 10, 2);
        });
        Schema::create('production_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('order_no', 20)->unique();
            $t->foreignId('bom_id')->constrained('boms');
            $t->foreignId('product_item_id')->constrained('inventory_items');
            $t->decimal('quantity', 10, 2);
            $t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->foreignId('warehouse_id')->constrained('warehouses');     // factory store
            $t->date('planned_start');
            $t->date('planned_end');
            $t->string('status', 15)->default('planned');   // planned, in_progress, qc, completed, dispatched, cancelled
            $t->decimal('material_cost', 14, 2)->default(0);
            $t->decimal('labour_cost', 14, 2)->default(0);
            $t->decimal('overhead_cost', 14, 2)->default(0);
            $t->decimal('unit_cost', 12, 2)->default(0);
            $t->decimal('qc_passed', 10, 2)->default(0);
            $t->decimal('qc_rejected', 10, 2)->default(0);
            $t->string('qc_notes', 1000)->nullable();
            $t->foreignId('qc_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('completed_at')->nullable();
            $t->foreignId('dispatch_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->date('dispatched_on')->nullable();
            $t->string('notes', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('job_cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('production_order_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sequence');
            $t->string('operation', 80);
            $t->string('workstation', 60)->nullable();
            $t->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $t->string('worker_name', 80)->nullable();
            $t->decimal('planned_hours', 8, 2);
            $t->decimal('actual_hours', 8, 2)->nullable();
            $t->decimal('rate_per_hour', 10, 2);
            $t->string('status', 12)->default('pending');   // pending, in_progress, done
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamps();
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        $company = DB::table('companies')->where('is_default', true)->value('id');
        // Accounts for depreciation / disposal
        DB::table('accounts')->insertOrIgnore(['code' => '1710', 'name' => 'Accumulated depreciation', 'type' => 'asset', 'group' => 'Fixed assets', 'system_key' => 'accumulated_depreciation', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('accounts')->insertOrIgnore(['code' => '6410', 'name' => 'Loss on sale of assets', 'type' => 'expense', 'group' => 'Indirect expenses', 'system_key' => 'asset_loss', 'created_at' => $now, 'updated_at' => $now]);
        if (DB::table('accounts')->where('code', '6400')->exists()) {
            DB::table('accounts')->where('code', '6400')->whereNull('system_key')->update(['system_key' => 'depreciation']);
        } else {
            DB::table('accounts')->insert(['code' => '6400', 'name' => 'Depreciation', 'type' => 'expense', 'group' => 'Indirect expenses', 'system_key' => 'depreciation', 'created_at' => $now, 'updated_at' => $now]);
        }
        // Factory store
        if (!DB::table('warehouses')->where('code', 'WH-FACTORY')->exists()) {
            DB::table('warehouses')->insert(['company_id' => $company, 'code' => 'WH-FACTORY', 'name' => 'Factory - Dhulagarh', 'type' => 'factory', 'address' => 'Dhulagarh Industrial Park, Howrah',
                'status' => 'active', 'is_default' => false, 'created_at' => $now, 'updated_at' => $now]);
        }

        $new = ['assets' => ['view', 'create', 'edit', 'delete', 'approve'], 'service' => ['view', 'create', 'edit', 'delete', 'approve'],
            'manufacturing' => ['view', 'create', 'edit', 'delete', 'approve'], 'control_tower' => ['view']];
        foreach ($new as $module => $actions) {
            foreach ($actions as $act) {
                DB::table('permissions')->insertOrIgnore(['key' => "$module.$act", 'module' => $module, 'action' => $act]);
            }
        }
        $grants = [
            'director' => ['assets.view', 'assets.approve', 'service.view', 'service.approve', 'manufacturing.view', 'manufacturing.approve', 'control_tower.view'],
            'accounts' => ['assets.*', 'service.view', 'manufacturing.view', 'control_tower.view'],
            'project_manager' => ['service.*', 'manufacturing.view', 'assets.view'],
            'purchase_manager' => ['manufacturing.*', 'assets.view'],
            'store_keeper' => ['manufacturing.view', 'manufacturing.create', 'manufacturing.edit', 'assets.view', 'assets.edit', 'service.view'],
            'sales' => ['service.view'],
            'hr' => ['assets.view'],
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
        foreach (['job_cards', 'production_orders', 'bom_operations', 'bom_items', 'boms', 'service_parts', 'service_visits', 'service_tickets', 'amc_contracts', 'warranties',
                     'depreciation_runs', 'asset_events', 'assets'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('permissions')->whereIn('module', ['assets', 'service', 'manufacturing', 'control_tower'])->delete();
        DB::table('accounts')->whereIn('system_key', ['accumulated_depreciation', 'asset_loss'])->delete();
    }
};
