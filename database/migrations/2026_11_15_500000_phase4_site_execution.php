<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C&W OS - Phase 4: site execution.
 *
 *  Schedule      : schedule_activities (WBS, dates, predecessors, planned / completed qty, responsible)
 *  Site diary    : daily_reports (+ manpower, progress), site_attendance (GPS check-in)
 *  Photos        : site_photos (polymorphic - DPR, inspection, snag, safety, RA bill)
 *  Subcontract   : work_orders (+ items), ra_bills (+ items, 6-stage workflow), subcontract_payments
 *  Quality       : qa_checklists, qa_inspections, snags
 *  Safety        : safety_records
 *  Design        : drawings + drawing_revisions, rfis, material_approvals
 */
return new class extends Migration
{
    public function up(): void
    {
        /* ---------------- Schedule ---------------- */
        Schema::create('schedule_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->string('uom', 20)->nullable();
            $t->decimal('planned_qty', 14, 3)->default(0);
            $t->decimal('completed_qty', 14, 3)->default(0);
            $t->date('start_date');
            $t->date('end_date');
            $t->date('actual_start')->nullable();
            $t->date('actual_finish')->nullable();
            $t->json('predecessors')->nullable();                     // activity ids that must finish first (finish-to-start)
            $t->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['project_id', 'code']);
        });

        /* ---------------- Site diary ---------------- */
        Schema::create('daily_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->date('report_date');
            $t->string('weather', 30)->nullable();
            $t->text('work_completed')->nullable();
            $t->text('materials_received')->nullable();
            $t->text('issues')->nullable();
            $t->text('safety_notes')->nullable();
            $t->text('client_instructions')->nullable();
            $t->text('tomorrow_plan')->nullable();
            $t->enum('status', ['draft', 'submitted', 'reviewed'])->default('draft');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'report_date']);
        });
        Schema::create('dpr_manpower', function (Blueprint $t) {
            $t->id();
            $t->foreignId('daily_report_id')->constrained()->cascadeOnDelete();
            $t->string('trade', 40);
            $t->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();   // subcontractor supplying the labour
            $t->unsignedSmallInteger('headcount');
            $t->decimal('hours', 5, 1)->default(8);
            $t->decimal('rate', 10, 2)->default(0);                    // per man-day
        });
        Schema::create('dpr_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('daily_report_id')->constrained()->cascadeOnDelete();
            $t->foreignId('schedule_activity_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->string('note', 255)->nullable();
        });
        Schema::create('site_attendance', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('work_date');
            $t->timestamp('check_in_at')->nullable();
            $t->timestamp('check_out_at')->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->unsignedInteger('accuracy_m')->nullable();
            $t->string('method', 12)->default('app');                  // app (GPS) | manual
            $t->string('note', 255)->nullable();
            $t->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['project_id', 'user_id', 'work_date']);
        });
        Schema::create('site_photos', function (Blueprint $t) {
            $t->id();
            $t->morphs('photoable');
            $t->string('path');
            $t->string('caption', 255)->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        /* ---------------- Subcontract ---------------- */
        Schema::table('vendors', function (Blueprint $t) {
            $t->string('pan', 10)->nullable()->after('gstin');
            $t->decimal('tds_rate', 5, 2)->nullable();
            $t->char('grade', 1)->nullable();
        });
        Schema::create('work_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('wo_no', 20)->unique();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $t->string('title');
            $t->text('scope')->nullable();
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->decimal('value', 15, 2)->default(0);                  // excl. GST
            $t->decimal('advance_pct', 5, 2)->default(0);
            $t->decimal('retention_pct', 5, 2)->default(0);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->decimal('tds_rate', 5, 2)->default(1);
            $t->string('payment_terms', 500)->nullable();
            $t->enum('status', ['draft', 'pending', 'approved', 'rejected', 'completed', 'cancelled'])->default('draft');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('work_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->string('description');
            $t->string('uom', 20)->nullable();
            $t->decimal('quantity', 14, 3);
            $t->decimal('rate', 12, 2);
            $t->decimal('amount', 15, 2);
        });
        Schema::create('ra_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ra_no', 24)->unique();                        // WO-0003/RA-02
            $t->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sequence');
            $t->date('period_from')->nullable();
            $t->date('period_to');
            $t->decimal('gross_amount', 15, 2)->default(0);           // certified work this bill
            $t->decimal('advance_recovery', 15, 2)->default(0);
            $t->decimal('retention_amount', 15, 2)->default(0);
            $t->decimal('other_deductions', 15, 2)->default(0);
            $t->string('deduction_note', 500)->nullable();
            $t->decimal('gst_amount', 15, 2)->default(0);
            $t->decimal('tds_amount', 15, 2)->default(0);
            $t->decimal('net_payable', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->default(0);
            $t->enum('status', ['draft', 'submitted', 'site_verified', 'certified', 'pm_approved', 'accounts_verified', 'partially_paid', 'paid', 'rejected'])->default('draft');
            $t->string('rejection_reason', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('certified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('certified_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('accounts_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('accounts_at')->nullable();
            $t->timestamps();
            $t->unique(['work_order_id', 'sequence']);
        });
        Schema::create('ra_bill_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_bill_id')->constrained()->cascadeOnDelete();
            $t->foreignId('work_order_item_id')->constrained()->cascadeOnDelete();
            $t->decimal('previous_qty', 14, 3)->default(0);           // certified in earlier bills
            $t->decimal('claimed_qty', 14, 3)->default(0);            // this bill, as claimed
            $t->decimal('certified_qty', 14, 3)->default(0);          // this bill, as certified by the engineer
            $t->decimal('rate', 12, 2);
            $t->decimal('amount', 15, 2)->default(0);                 // certified × rate
        });
        Schema::create('subcontract_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_bill_id')->constrained()->cascadeOnDelete();
            $t->date('payment_date');
            $t->decimal('amount', 15, 2);
            $t->string('mode', 30);
            $t->string('reference', 80)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        /* ---------------- Quality & safety ---------------- */
        Schema::create('qa_checklists', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('discipline', 40);
            $t->json('points');                                       // ["Line & level checked", …]
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('qa_inspections', function (Blueprint $t) {
            $t->id();
            $t->string('inspection_no', 20)->unique();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->foreignId('qa_checklist_id')->constrained()->restrictOnDelete();
            $t->string('location')->nullable();
            $t->date('inspection_date');
            $t->foreignId('inspector_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('results');                                      // [{point, result: ok|fail|na, remark}]
            $t->enum('result', ['pass', 'conditional', 'fail']);
            $t->text('rectification')->nullable();
            $t->enum('status', ['open', 'closed'])->default('open');
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->string('closure_note', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('snags', function (Blueprint $t) {
            $t->id();
            $t->string('snag_no', 20)->unique();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('qa_inspection_id')->nullable()->constrained()->nullOnDelete();
            $t->string('location');
            $t->string('issue', 500);
            $t->string('trade', 40)->nullable();
            $t->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_date')->nullable();
            $t->enum('priority', ['low', 'medium', 'high'])->default('medium');
            $t->enum('status', ['open', 'rectified', 'verified', 'closed'])->default('open');
            $t->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('rectified_at')->nullable();
            $t->foreignId('rectified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('safety_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('type', 30);
            $t->date('record_date');
            $t->string('title');
            $t->text('description')->nullable();
            $t->enum('severity', ['low', 'medium', 'high', 'critical'])->nullable();
            $t->unsignedSmallInteger('people_count')->nullable();
            $t->boolean('compliant')->nullable();                     // inspections / PPE checks
            $t->boolean('injury')->default(false);
            $t->decimal('lost_hours', 6, 1)->default(0);
            $t->text('corrective_action')->nullable();
            $t->enum('status', ['open', 'closed'])->default('closed');
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        /* ---------------- Design control ---------------- */
        Schema::create('drawings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('drawing_no', 40);
            $t->string('title');
            $t->string('discipline', 40)->nullable();
            $t->unsignedBigInteger('current_revision_id')->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'drawing_no']);
        });
        Schema::create('drawing_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('drawing_id')->constrained()->cascadeOnDelete();
            $t->string('revision', 10);                               // R0, R1, A, B…
            $t->date('revision_date');
            $t->foreignId('designer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('path')->nullable();
            $t->string('original_name')->nullable();
            $t->string('change_note', 500)->nullable();
            $t->enum('status', ['submitted', 'approved', 'rejected', 'superseded'])->default('submitted');
            $t->string('review_comment', 500)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->unique(['drawing_id', 'revision']);
        });
        Schema::table('drawings', fn (Blueprint $t) => $t->foreign('current_revision_id')->references('id')->on('drawing_revisions')->nullOnDelete());
        Schema::create('rfis', function (Blueprint $t) {
            $t->id();
            $t->string('rfi_no', 20)->unique();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->foreignId('drawing_id')->nullable()->constrained()->nullOnDelete();
            $t->string('subject');
            $t->text('question');
            $t->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('raised_on');
            $t->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_date')->nullable();
            $t->text('response')->nullable();
            $t->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('responded_at')->nullable();
            $t->enum('status', ['open', 'under_review', 'answered', 'closed'])->default('open');
            $t->timestamps();
        });
        Schema::create('material_approvals', function (Blueprint $t) {
            $t->id();
            $t->string('ma_no', 20)->unique();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('material');
            $t->string('brand', 120)->nullable();
            $t->string('specification', 500)->nullable();
            $t->string('location_use', 255)->nullable();               // where it will be used
            $t->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('sample_submitted_on')->nullable();
            $t->enum('status', ['proposed', 'sample_submitted', 'designer_approved', 'client_approved', 'rejected'])->default('proposed');
            $t->string('designer_comment', 500)->nullable();
            $t->foreignId('designer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('designer_at')->nullable();
            $t->string('client_comment', 500)->nullable();
            $t->foreignId('client_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('client_at')->nullable();
            $t->timestamps();
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        $new = ['site' => ['view', 'create', 'edit', 'delete', 'approve'], 'subcontract' => ['view', 'create', 'edit', 'delete', 'approve'],
            'quality' => ['view', 'create', 'edit', 'delete', 'approve'], 'design' => ['view', 'create', 'edit', 'delete', 'approve']];
        foreach ($new as $module => $actions) {
            foreach ($actions as $a) {
                DB::table('permissions')->insertOrIgnore(['key' => "$module.$a", 'module' => $module, 'action' => $a]);
            }
        }
        $grants = [
            'director' => ['site.*', 'subcontract.*', 'quality.*', 'design.*'],
            'project_manager' => ['site.*', 'subcontract.view', 'subcontract.create', 'subcontract.edit', 'subcontract.approve', 'quality.*', 'design.view', 'design.create', 'design.edit'],
            'designer' => ['design.*', 'site.view', 'quality.view'],
            'accounts' => ['subcontract.view', 'site.view'],
            'purchase_manager' => ['site.view', 'design.view'],
            'store_keeper' => ['site.view', 'site.create'],
            'sales' => ['design.view'],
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

        // Work orders: PM review, Director from ₹5 lakh
        $role = fn ($k) => DB::table('access_roles')->where('key', $k)->value('id');
        $rule = DB::table('approval_rules')->insertGetId(['document_type' => 'work_order', 'name' => 'Subcontract work orders', 'min_amount' => 0, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now]);
        DB::table('approval_rule_steps')->insert([
            ['approval_rule_id' => $rule, 'sequence' => 1, 'access_role_id' => $role('project_manager'), 'user_id' => null, 'min_amount' => 0, 'label' => 'Project manager approval'],
            ['approval_rule_id' => $rule, 'sequence' => 2, 'access_role_id' => $role('director'), 'user_id' => null, 'min_amount' => 500000, 'label' => 'Director sign-off (₹5 lakh+)'],
        ]);

        // QA/QC checklist library (blueprint §56)
        $lib = [
            'Civil' => ['Line, level and plumb within tolerance', 'Block / brick joints filled and raked', 'Plaster thickness and finish uniform', 'Curing done for the required days', 'Openings as per drawing'],
            'Electrical' => ['Conduits as per drawing, no sharp bends', 'Wire gauge as per load schedule', 'Earthing continuity tested', 'Switchboards level and labelled', 'Insulation resistance test done'],
            'Plumbing' => ['Pressure test passed (no drop for 2 hours)', 'Slopes on drain lines correct', 'Fixtures at the specified height', 'No leaks at joints', 'Traps and cleanouts accessible'],
            'Flooring' => ['Tile batch / shade matched', 'Level and slope checked', 'Joints uniform, grout filled', 'No hollow sound (tapping test)', 'Skirting aligned'],
            'False ceiling' => ['Grid level within ±3 mm', 'Hangers at specified spacing', 'Joints taped and finished', 'Cut-outs for lights / AC as per RCP', 'Access panels provided'],
            'Painting' => ['Surface putty and primer done', 'Shade matches the approved sample', 'Two finish coats, no patches', 'No drips or brush marks', 'Edges cut clean'],
            'Furniture' => ['Dimensions as per shop drawing', 'Laminate / veneer edges sealed', 'Hardware (hinges, channels) working smoothly', 'Shutters aligned, gaps uniform', 'Fixed level and secured to wall'],
            'UPVC' => ['Frame plumb and square', 'Sealant continuous', 'Hardware and locks working', 'Glass free of scratches', 'Drainage slots clear'],
            'MEP' => ['Ducting supported and insulated', 'Drain pipes sloped for AC units', 'Fire / sprinkler points as per drawing', 'Panels tested and labelled', 'Coordination with ceiling done'],
            'Final handover' => ['Snag list closed', 'Deep cleaning done', 'All keys, manuals and warranties handed over', 'Client walkthrough completed', 'As-built drawings submitted'],
        ];
        foreach ($lib as $disc => $points) {
            DB::table('qa_checklists')->insert(['name' => $disc . ' inspection', 'discipline' => $disc, 'points' => json_encode($points), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('approval_rules')->where('document_type', 'work_order')->delete();
        Schema::dropIfExists('material_approvals');
        Schema::dropIfExists('rfis');
        Schema::table('drawings', fn (Blueprint $t) => $t->dropForeign(['current_revision_id']));
        Schema::dropIfExists('drawing_revisions');
        Schema::dropIfExists('drawings');
        Schema::dropIfExists('safety_records');
        Schema::dropIfExists('snags');
        Schema::dropIfExists('qa_inspections');
        Schema::dropIfExists('qa_checklists');
        Schema::dropIfExists('subcontract_payments');
        Schema::dropIfExists('ra_bill_items');
        Schema::dropIfExists('ra_bills');
        Schema::dropIfExists('work_order_items');
        Schema::dropIfExists('work_orders');
        Schema::table('vendors', fn (Blueprint $t) => $t->dropColumn(['pan', 'tds_rate', 'grade']));
        Schema::dropIfExists('site_photos');
        Schema::dropIfExists('site_attendance');
        Schema::dropIfExists('dpr_progress');
        Schema::dropIfExists('dpr_manpower');
        Schema::dropIfExists('daily_reports');
        Schema::dropIfExists('schedule_activities');
        \App\Models\Permission::whereIn('module', ['site', 'subcontract', 'quality', 'design'])->delete();
    }
};
