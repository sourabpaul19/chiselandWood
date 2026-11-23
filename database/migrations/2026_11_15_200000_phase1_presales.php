<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C&W OS - Phase 1: pre-sales.
 *
 *  Customer master  : commercial fields on clients; client_sites; contacts (decision makers) for clients and leads
 *  Leads            : blueprint lead-screen fields; full CRM stage list; blueprint lead sources
 *  Tenders          : tender register with GO / NO-GO decision and documents
 *  Rate library     : rate_items + rate_history
 *  Estimation / BOQ : estimates -> estimate_versions (V1, V2 … never overwritten) -> estimate_items (BOQ lines)
 *  Quotations       : quotations pulled from an approved estimate version
 */
return new class extends Migration
{
    public function up(): void
    {
        /* ============================== Customer master ============================== */
        Schema::table('clients', function (Blueprint $t) {
            $t->string('trade_name')->nullable()->after('company_name');
            $t->string('customer_type', 40)->nullable()->after('trade_name');
            $t->string('industry', 60)->nullable()->after('customer_type');
            $t->string('pan', 10)->nullable()->after('gstin');
            $t->decimal('credit_limit', 15, 2)->nullable();
            $t->unsignedSmallInteger('payment_terms_days')->nullable();
            $t->boolean('tds_applicable')->default(false);
            $t->decimal('tds_rate', 5, 2)->nullable();
            $t->string('gst_treatment', 20)->nullable();          // registered | unregistered | composition | sez | overseas
            $t->foreignId('relationship_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->char('rating', 1)->nullable();                    // A B C D
            $t->string('payment_behaviour', 20)->nullable();      // prompt | average | slow | defaulter
        });

        Schema::create('client_sites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->string('label');
            $t->string('address', 500);
            $t->string('city', 100)->nullable();
            $t->string('state', 50)->nullable();
            $t->string('pincode', 6)->nullable();
            $t->string('contact_name')->nullable();
            $t->string('contact_phone', 20)->nullable();
            $t->timestamps();
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->morphs('contactable');                            // Client or Lead
            $t->string('name');
            $t->string('designation', 100)->nullable();
            $t->string('decision_role', 40)->nullable();          // Chairman, Director, Purchase head, Architect, PMC…
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->boolean('is_decision_maker')->default(false);
            $t->boolean('is_primary')->default(false);
            $t->enum('influence', ['high', 'medium', 'low'])->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamps();
        });

        /* ============================== Leads ============================== */
        Schema::table('leads', function (Blueprint $t) {
            $t->foreignId('client_id')->nullable()->after('company_name')->constrained()->nullOnDelete();  // repeat business
            $t->string('project_name')->nullable()->after('client_id');
            $t->string('sector', 60)->nullable()->after('lead_type');
            $t->string('referred_by')->nullable()->after('lead_source_id');
            $t->decimal('estimated_value', 15, 2)->nullable()->after('budget_expectation');
            $t->date('expected_completion_date')->nullable()->after('expected_start_date');
            $t->string('competition', 500)->nullable();
            $t->unsignedTinyInteger('probability')->nullable();   // %
            $t->string('next_action')->nullable();
            $t->foreignId('decision_maker_id')->nullable()->constrained('contacts')->nullOnDelete();
        });

        /* ============================== Tenders ============================== */
        Schema::create('tenders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('tender_no', 20)->unique();
            $t->string('title');
            $t->string('reference_no', 100)->nullable();              // the client's tender reference
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $t->string('client_name')->nullable();                    // when the client is not in the master yet
            $t->string('location')->nullable();
            $t->decimal('tender_value', 15, 2)->nullable();
            $t->dateTime('submission_deadline')->nullable();
            $t->date('pre_bid_date')->nullable();
            $t->decimal('emd_amount', 15, 2)->nullable();
            $t->string('emd_mode', 30)->nullable();                   // DD | BG | Online | Exempt
            $t->enum('emd_status', ['not_required', 'pending', 'paid', 'refunded', 'forfeited'])->default('pending');
            $t->decimal('security_deposit_pct', 5, 2)->nullable();
            $t->unsignedSmallInteger('validity_days')->nullable();
            $t->string('payment_terms', 500)->nullable();
            $t->decimal('expected_margin_pct', 5, 2)->nullable();
            $t->string('competition', 500)->nullable();
            $t->enum('risk_level', ['low', 'medium', 'high'])->nullable();
            $t->text('risk_notes')->nullable();
            $t->unsignedTinyInteger('probability')->nullable();
            $t->enum('decision', ['pending', 'go', 'no_go'])->default('pending');
            $t->text('decision_reason')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->enum('status', ['open', 'submitted', 'won', 'lost', 'dropped'])->default('open');
            $t->decimal('quoted_value', 15, 2)->nullable();
            $t->string('result_notes', 500)->nullable();
            $t->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('tender_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $t->string('type', 30);                               // boq | drawing | specification | nit | corrigendum | other
            $t->string('title');
            $t->string('path');
            $t->string('original_name');
            $t->unsignedInteger('size')->default(0);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        /* ============================== Rate library ============================== */
        Schema::create('rate_items', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->enum('type', ['material', 'labour', 'subcontract', 'equipment', 'transport', 'overhead']);
            $t->string('uom', 20);
            $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('inventory_item_id')->nullable()->constrained()->nullOnDelete();  // links to purchase history
            $t->decimal('current_rate', 15, 2)->default(0);
            $t->decimal('wastage_pct', 5, 2)->default(0);
            $t->decimal('gst_rate', 5, 2)->nullable();
            $t->string('specification', 500)->nullable();
            $t->enum('status', ['active', 'inactive'])->default('active');
            $t->timestamps();
        });

        Schema::create('rate_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rate_item_id')->constrained()->cascadeOnDelete();
            $t->decimal('rate', 15, 2);
            $t->foreignId('inventory_vendor_id')->nullable()->constrained()->nullOnDelete();
            $t->string('vendor_name')->nullable();
            $t->string('source', 20)->default('manual');          // manual | quote | purchase
            $t->date('effective_from');
            $t->string('note', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['rate_item_id', 'effective_from']);
        });

        /* ============================== Estimates / BOQ ============================== */
        Schema::create('estimates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('estimate_no', 20)->unique();
            $t->string('title');
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('tender_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->string('site_location')->nullable();
            $t->unsignedInteger('area_sqft')->nullable();
            $t->unsignedBigInteger('current_version_id')->nullable();
            $t->unsignedBigInteger('approved_version_id')->nullable();
            $t->enum('status', ['draft', 'in_approval', 'approved', 'quoted', 'won', 'lost'])->default('draft');
            $t->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('estimate_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('estimate_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('version_no');
            $t->string('reason', 500)->nullable();                // why this revision was made
            $t->decimal('site_overhead_pct', 5, 2)->default(0);
            $t->decimal('corporate_overhead_pct', 5, 2)->default(0);
            $t->decimal('contingency_pct', 5, 2)->default(0);
            $t->decimal('margin_pct', 5, 2)->default(0);          // default markup for new lines
            $t->decimal('direct_cost', 15, 2)->default(0);
            $t->decimal('total_cost', 15, 2)->default(0);          // direct + overheads + contingency
            $t->decimal('selling_value', 15, 2)->default(0);
            $t->enum('status', ['draft', 'in_approval', 'approved', 'rejected', 'superseded'])->default('draft');
            $t->boolean('is_final')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('locked_at')->nullable();
            $t->timestamps();
            $t->unique(['estimate_id', 'version_no']);
        });

        Schema::create('estimate_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('estimate_version_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->string('item_no', 20)->nullable();                // 1.01, 1.02…
            $t->string('wbs_code', 20)->nullable();
            $t->string('wbs_name')->nullable();
            $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('rate_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('specification', 500)->nullable();
            $t->decimal('quantity', 14, 3)->default(0);
            $t->string('uom', 20)->nullable();
            $t->decimal('material_rate', 15, 2)->default(0);
            $t->decimal('wastage_pct', 5, 2)->default(0);
            $t->decimal('labour_rate', 15, 2)->default(0);
            $t->decimal('subcontract_rate', 15, 2)->default(0);
            $t->decimal('transport_rate', 15, 2)->default(0);
            $t->decimal('markup_pct', 6, 2)->default(0);
            $t->decimal('unit_cost', 15, 2)->default(0);           // loaded cost per unit (incl. overheads)
            $t->decimal('cost_amount', 15, 2)->default(0);
            $t->decimal('selling_rate', 15, 2)->default(0);
            $t->decimal('selling_amount', 15, 2)->default(0);
        });

        Schema::table('estimates', function (Blueprint $t) {
            $t->foreign('current_version_id')->references('id')->on('estimate_versions')->nullOnDelete();
            $t->foreign('approved_version_id')->references('id')->on('estimate_versions')->nullOnDelete();
        });

        /* ============================== Quotations ============================== */
        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('quotation_no', 20)->unique();
            $t->foreignId('estimate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('estimate_version_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $t->string('to_name');
            $t->string('to_company')->nullable();
            $t->string('to_address', 500)->nullable();
            $t->string('to_state', 50)->nullable();
            $t->string('to_gstin', 15)->nullable();
            $t->string('subject');
            $t->date('quotation_date');
            $t->date('valid_until');
            $t->text('cover_letter')->nullable();
            $t->text('scope')->nullable();
            $t->text('exclusions')->nullable();
            $t->text('assumptions')->nullable();
            $t->string('timeline', 500)->nullable();
            $t->json('payment_schedule')->nullable();             // [{milestone, percent}]
            $t->text('warranty')->nullable();
            $t->text('variation_terms')->nullable();
            $t->text('terms')->nullable();
            $t->boolean('show_rates')->default(true);             // print line rates or only section totals
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->decimal('subtotal', 15, 2)->default(0);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->string('gst_type', 10)->default('cgst_sgst');
            $t->decimal('cgst', 15, 2)->default(0);
            $t->decimal('sgst', 15, 2)->default(0);
            $t->decimal('igst', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->enum('status', ['draft', 'sent', 'accepted', 'rejected', 'expired'])->default('draft');
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('responded_at')->nullable();
            $t->string('response_note', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();

        /* ---- CRM stages (blueprint §10). Existing stages keep their ids so leads keep their stage. ---- */
        $stages = [
            ['New', '#6b7280'], ['Contacted', '#0ea5e9'], ['Qualified', '#6366f1'], ['Meeting', '#8b5cf6'], ['Site Visit', '#a855f7'],
            ['Requirement', '#d946ef'], ['Estimation', '#f59e0b'], ['Quotation Sent', '#f97316'], ['Negotiation', '#ef4444'],
            ['LOI', '#14b8a6'], ['Converted', '#16a34a'], ['Lost', '#9ca3af'],
        ];
        foreach ($stages as $i => [$name, $color]) {
            $row = DB::table('lead_statuses')->where('name', $name)->first();
            if ($row) {
                DB::table('lead_statuses')->where('id', $row->id)->update(['position' => $i + 1]);
            } else {
                DB::table('lead_statuses')->insert(['name' => $name, 'position' => $i + 1, 'color' => $color, 'is_won' => false, 'is_lost' => false,
                    'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        /* ---- Lead sources (blueprint §12) ---- */
        foreach (['Architect', 'Developer', 'Hotel', 'BNI', 'Existing Client', 'Direct BD', 'Tender', 'Contractor', 'Dealer'] as $s) {
            if (!DB::table('lead_sources')->where('name', $s)->exists()) {
                DB::table('lead_sources')->insert(['name' => $s, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        /* ---- Permissions for the new modules ---- */
        $new = ['tenders' => ['view', 'create', 'edit', 'delete', 'approve'], 'rates' => ['view', 'create', 'edit', 'delete'],
            'estimates' => ['view', 'create', 'edit', 'delete', 'approve'], 'quotations' => ['view', 'create', 'edit', 'delete']];
        foreach ($new as $module => $actions) {
            foreach ($actions as $a) {
                DB::table('permissions')->insertOrIgnore(['key' => "$module.$a", 'module' => $module, 'action' => $a]);
            }
        }
        $grants = [
            'director' => ['tenders.*', 'rates.view', 'estimates.*', 'quotations.*'],
            'sales' => ['tenders.view', 'tenders.create', 'tenders.edit', 'rates.view', 'estimates.view', 'estimates.create', 'estimates.edit', 'quotations.*'],
            'project_manager' => ['tenders.view', 'rates.view', 'estimates.view', 'estimates.create', 'estimates.edit', 'quotations.view'],
            'purchase_manager' => ['rates.*', 'estimates.view'],
            'accounts' => ['tenders.view', 'estimates.view', 'quotations.view'],
            'designer' => ['estimates.view', 'quotations.view'],
        ];
        $perms = DB::table('permissions')->whereIn('module', array_keys($new))->get(['id', 'key']);
        foreach ($grants as $roleKey => $list) {
            $roleId = DB::table('access_roles')->where('key', $roleKey)->value('id');
            if (!$roleId) {
                continue;
            }
            foreach ($perms as $p) {
                [$m, $a] = explode('.', $p->key);
                foreach ($list as $g) {
                    [$gm, $ga] = explode('.', $g);
                    if ($gm === $m && ($ga === '*' || $ga === $a)) {
                        DB::table('access_role_permission')->insertOrIgnore(['access_role_id' => $roleId, 'permission_id' => $p->id]);
                    }
                }
            }
        }

        /* ---- Estimates need Director sign-off before they can be quoted ---- */
        $director = DB::table('access_roles')->where('key', 'director')->value('id');
        $sales = DB::table('access_roles')->where('key', 'sales')->value('id');
        $rule = DB::table('approval_rules')->insertGetId(['document_type' => 'estimate', 'name' => 'Estimates before quoting', 'min_amount' => 0,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('approval_rule_steps')->insert([
            ['approval_rule_id' => $rule, 'sequence' => 1, 'access_role_id' => $director, 'user_id' => null, 'min_amount' => 0, 'label' => 'Director pricing sign-off'],
        ]);
        $t = DB::table('approval_rules')->insertGetId(['document_type' => 'tender', 'name' => 'Tender GO / NO-GO', 'min_amount' => 0,
            'is_active' => false, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('approval_rule_steps')->insert([
            ['approval_rule_id' => $t, 'sequence' => 1, 'access_role_id' => $director, 'user_id' => null, 'min_amount' => 0, 'label' => 'Director GO / NO-GO'],
        ]);
        unset($sales);
    }

    public function down(): void
    {
        DB::table('approval_rules')->whereIn('document_type', ['estimate', 'tender'])->delete();
        Schema::dropIfExists('quotations');
        Schema::table('estimates', function (Blueprint $t) {
            $t->dropForeign(['current_version_id']);
            $t->dropForeign(['approved_version_id']);
        });
        Schema::dropIfExists('estimate_items');
        Schema::dropIfExists('estimate_versions');
        Schema::dropIfExists('estimates');
        Schema::dropIfExists('rate_history');
        Schema::dropIfExists('rate_items');
        Schema::dropIfExists('tender_documents');
        Schema::dropIfExists('tenders');
        Schema::table('leads', function (Blueprint $t) {
            $t->dropConstrainedForeignId('decision_maker_id');
            $t->dropConstrainedForeignId('client_id');
            $t->dropColumn(['project_name', 'sector', 'referred_by', 'estimated_value', 'expected_completion_date', 'competition', 'probability', 'next_action']);
        });
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('client_sites');
        Schema::table('clients', function (Blueprint $t) {
            $t->dropConstrainedForeignId('relationship_owner_id');
            $t->dropColumn(['trade_name', 'customer_type', 'industry', 'pan', 'credit_limit', 'payment_terms_days', 'tds_applicable', 'tds_rate',
                'gst_treatment', 'rating', 'payment_behaviour']);
        });
        \App\Models\Permission::whereIn('module', ['tenders', 'rates', 'estimates', 'quotations'])->delete();
    }
};
