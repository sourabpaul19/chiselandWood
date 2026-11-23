<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C&W OS - Phase 3: procurement, multi-warehouse inventory, payables.
 *
 *  Item master    : HSN, standard rate, max stock, reorder point, lead time, warranty, batch tracking, barcode
 *  Vendor master  : PAN, GST treatment, TDS, bank, credit days, grade A-D, approval status, 4 ratings
 *  Indent / PR    : material_indents (+ items) with budget quantity, stock and over-budget flags
 *  RFQ            : rfqs, rfq_items, rfq_vendors, rfq_quotes -> comparison -> award -> PO
 *  PO             : delivery warehouse, payment terms, warranty, indent / RFQ links
 *  Stock          : warehouse_stock (balance per location) + stock_ledger (every movement) + material_movements
 *                   (transfers, site issues, returns, wastage, adjustments) + allowed wastage per category
 *  Payables       : vendor_bills (+ items) with three-way match, vendor_payments (+ allocations)
 */
return new class extends Migration
{
    public function up(): void
    {
        /* ---------------- Item & vendor master ---------------- */
        Schema::table('inventory_items', function (Blueprint $t) {
            $t->string('hsn_code', 10)->nullable()->after('sku');
            $t->decimal('standard_rate', 10, 2)->nullable()->after('purchase_price');
            $t->decimal('max_stock', 10, 2)->nullable()->after('minimum_stock');
            $t->decimal('reorder_point', 10, 2)->nullable()->after('max_stock');
            $t->unsignedSmallInteger('lead_time_days')->nullable();
            $t->unsignedSmallInteger('warranty_months')->nullable();
            $t->boolean('batch_tracking')->default(false);
            $t->string('barcode', 64)->nullable();
        });
        Schema::table('inventory_categories', fn (Blueprint $t) => $t->decimal('allowed_wastage_pct', 5, 2)->nullable()->after('parent_id'));
        Schema::table('inventory_vendors', function (Blueprint $t) {
            $t->string('pan', 10)->nullable()->after('gstin');
            $t->string('gst_treatment', 20)->nullable();
            $t->boolean('tds_applicable')->default(false);
            $t->decimal('tds_rate', 5, 2)->nullable();
            $t->string('bank_name', 120)->nullable();
            $t->text('bank_account_encrypted')->nullable();
            $t->char('bank_account_last4', 4)->nullable();
            $t->string('ifsc', 11)->nullable();
            $t->unsignedSmallInteger('credit_days')->nullable();
            $t->char('grade', 1)->nullable();                         // A strategic, B approved, C backup, D restricted
            $t->enum('approval_status', ['pending', 'approved', 'blacklisted'])->default('approved');
            $t->unsignedTinyInteger('quality_rating')->nullable();     // 1-5
            $t->unsignedTinyInteger('delivery_rating')->nullable();
            $t->unsignedTinyInteger('price_rating')->nullable();
            $t->unsignedTinyInteger('credit_rating')->nullable();
        });

        /* ---------------- Stock ---------------- */
        Schema::create('warehouse_stock', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 3)->default(0);
            $t->timestamps();
            $t->unique(['warehouse_id', 'inventory_item_id']);
        });

        Schema::create('stock_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $t->string('type', 20);                                    // opening purchase sale sale_return transfer_in transfer_out issue return wastage adjustment
            $t->decimal('qty_in', 14, 3)->default(0);
            $t->decimal('qty_out', 14, 3)->default(0);
            $t->decimal('balance', 14, 3)->default(0);                 // at this warehouse after the movement
            $t->decimal('rate', 12, 2)->nullable();
            $t->decimal('value', 15, 2)->nullable();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reference_type', 40)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('reference_no', 60)->nullable();
            $t->string('note', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('posted_at');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['inventory_item_id', 'warehouse_id', 'posted_at']);
            $t->index(['project_id', 'type']);
            $t->index(['reference_type', 'reference_id']);
        });

        Schema::create('material_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('movement_no', 20)->unique();
            $t->enum('type', ['issue', 'return', 'transfer', 'wastage', 'adjustment']);
            $t->date('movement_date');
            $t->foreignId('from_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->foreignId('to_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('indent_id')->nullable();
            $t->string('received_by', 120)->nullable();                // site employee
            $t->string('purpose', 255)->nullable();
            $t->decimal('total_value', 15, 2)->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('material_movement_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_movement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->decimal('rate', 12, 2)->default(0);
            $t->decimal('value', 15, 2)->default(0);
            $t->string('note', 255)->nullable();
        });

        /* ---------------- Indent / purchase requisition ---------------- */
        Schema::create('material_indents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('indent_no', 20)->unique();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('wbs_id')->nullable()->constrained('project_wbs')->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();    // deliver to (site store / warehouse)
            $t->date('required_by')->nullable();
            $t->enum('priority', ['normal', 'urgent'])->default('normal');
            $t->text('notes')->nullable();
            $t->text('over_budget_reason')->nullable();
            $t->boolean('has_over_budget')->default(false);
            $t->decimal('estimated_value', 15, 2)->default(0);
            $t->enum('status', ['draft', 'pending', 'approved', 'rejected', 'partially_ordered', 'ordered', 'closed', 'cancelled'])->default('draft');
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('material_indent_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_indent_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('procurement_plan_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cost_code_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->decimal('quantity', 14, 3);
            $t->string('uom', 20)->nullable();
            $t->decimal('budget_qty', 14, 3)->nullable();               // from the procurement plan
            $t->decimal('previously_requested', 14, 3)->default(0);
            $t->decimal('available_stock', 14, 3)->default(0);
            $t->decimal('estimated_rate', 12, 2)->default(0);
            $t->decimal('ordered_qty', 14, 3)->default(0);
            $t->boolean('over_budget')->default(false);
        });
        Schema::table('material_movements', fn (Blueprint $t) => $t->foreign('indent_id')->references('id')->on('material_indents')->nullOnDelete());

        /* ---------------- RFQ ---------------- */
        Schema::create('rfqs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('rfq_no', 20)->unique();
            $t->string('title');
            $t->foreignId('indent_id')->nullable()->constrained('material_indents')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->date('quote_due_date')->nullable();
            $t->date('required_by')->nullable();
            $t->text('terms')->nullable();
            $t->enum('status', ['draft', 'sent', 'quotes_in', 'awarded', 'cancelled'])->default('draft');
            $t->foreignId('awarded_vendor_id')->nullable()->constrained('inventory_vendors')->nullOnDelete();
            $t->text('award_reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('rfq_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rfq_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('indent_item_id')->nullable()->constrained('material_indent_items')->nullOnDelete();
            $t->string('description');
            $t->decimal('quantity', 14, 3);
            $t->string('uom', 20)->nullable();
        });
        Schema::create('rfq_vendors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rfq_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_vendor_id')->constrained()->cascadeOnDelete();
            $t->enum('status', ['invited', 'quoted', 'declined'])->default('invited');
            $t->decimal('freight', 12, 2)->default(0);
            $t->unsignedSmallInteger('delivery_days')->nullable();
            $t->unsignedSmallInteger('credit_days')->nullable();
            $t->string('warranty', 120)->nullable();
            $t->date('valid_until')->nullable();
            $t->string('notes', 500)->nullable();
            $t->decimal('subtotal', 15, 2)->default(0);
            $t->decimal('gst_amount', 15, 2)->default(0);
            $t->decimal('landed_total', 15, 2)->default(0);
            $t->unique(['rfq_id', 'inventory_vendor_id']);
        });
        Schema::create('rfq_quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rfq_vendor_id')->constrained()->cascadeOnDelete();
            $t->foreignId('rfq_item_id')->constrained()->cascadeOnDelete();
            $t->decimal('rate', 12, 2);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->unique(['rfq_vendor_id', 'rfq_item_id']);
        });

        /* ---------------- PO & GRN links ---------------- */
        Schema::table('purchase_orders', function (Blueprint $t) {
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();   // delivery location
            $t->foreignId('indent_id')->nullable()->constrained('material_indents')->nullOnDelete();
            $t->foreignId('rfq_id')->nullable()->constrained()->nullOnDelete();
            $t->string('payment_terms', 255)->nullable();
            $t->string('warranty', 255)->nullable();
            $t->decimal('freight', 12, 2)->default(0);
        });
        Schema::table('purchase_order_items', fn (Blueprint $t) => $t->foreignId('indent_item_id')->nullable()->constrained('material_indent_items')->nullOnDelete());
        Schema::table('goods_receipts', function (Blueprint $t) {
            $t->foreignId('warehouse_id')->nullable()->after('vendor_id')->constrained()->nullOnDelete();
            $t->string('challan_no', 60)->nullable();
        });
        Schema::table('goods_receipt_items', fn (Blueprint $t) => $t->decimal('rejected_quantity', 12, 2)->default(0)->after('received_quantity'));

        /* ---------------- Payables ---------------- */
        Schema::create('vendor_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('bill_no', 20)->unique();
            $t->foreignId('inventory_vendor_id')->constrained()->restrictOnDelete();
            $t->string('vendor_invoice_no', 60);
            $t->date('vendor_invoice_date');
            $t->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->date('due_date')->nullable();
            $t->decimal('taxable_amount', 15, 2)->default(0);
            $t->decimal('cgst', 15, 2)->default(0);
            $t->decimal('sgst', 15, 2)->default(0);
            $t->decimal('igst', 15, 2)->default(0);
            $t->decimal('freight', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->decimal('tds_rate', 5, 2)->default(0);
            $t->decimal('tds_amount', 15, 2)->default(0);
            $t->decimal('net_payable', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->default(0);
            $t->enum('match_status', ['matched', 'mismatch', 'not_applicable'])->default('not_applicable');
            $t->json('match_report')->nullable();
            $t->text('mismatch_reason')->nullable();
            $t->enum('status', ['draft', 'pending', 'approved', 'rejected', 'partially_paid', 'paid', 'cancelled'])->default('draft');
            $t->string('document_path')->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['inventory_vendor_id', 'vendor_invoice_no']);
        });
        Schema::create('vendor_bill_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_bill_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('inventory_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->decimal('quantity', 14, 3);
            $t->decimal('rate', 12, 2);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->decimal('amount', 15, 2);                               // taxable
        });
        Schema::create('vendor_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('payment_no', 20)->unique();
            $t->foreignId('inventory_vendor_id')->constrained()->restrictOnDelete();
            $t->date('payment_date');
            $t->decimal('amount', 15, 2);
            $t->string('mode', 30);                                    // NEFT RTGS UPI Cheque Cash
            $t->string('reference', 80)->nullable();                   // UTR / cheque no.
            $t->string('notes', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('vendor_payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_payment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('vendor_bill_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 15, 2);
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();

        /* Opening stock: everything on hand sits in the default warehouse */
        $wh = DB::table('warehouses')->where('is_default', true)->value('id') ?? DB::table('warehouses')->value('id');
        foreach (DB::table('inventory_items')->whereNull('deleted_at')->get(['id', 'stocks', 'purchase_price']) as $it) {
            DB::table('warehouse_stock')->insert(['warehouse_id' => $wh, 'inventory_item_id' => $it->id, 'quantity' => (float) $it->stocks, 'created_at' => $now, 'updated_at' => $now]);
            if ((float) $it->stocks != 0) {
                DB::table('stock_ledger')->insert(['warehouse_id' => $wh, 'inventory_item_id' => $it->id, 'type' => 'opening', 'qty_in' => max(0, (float) $it->stocks),
                    'qty_out' => max(0, -(float) $it->stocks), 'balance' => (float) $it->stocks, 'rate' => $it->purchase_price,
                    'value' => round((float) $it->stocks * (float) $it->purchase_price, 2), 'reference_type' => 'opening', 'note' => 'Opening balance (C&W OS go-live)',
                    'posted_at' => $now, 'created_at' => $now]);
            }
        }
        DB::table('goods_receipts')->whereNull('warehouse_id')->update(['warehouse_id' => $wh]);
        DB::table('purchase_orders')->whereNull('warehouse_id')->update(['warehouse_id' => $wh]);

        /* Vendor grades from the old 1-5 rating */
        DB::table('inventory_vendors')->whereNull('grade')->update(['grade' => DB::raw("CASE WHEN rating >= 5 THEN 'A' WHEN rating >= 4 THEN 'B' WHEN rating >= 3 THEN 'C' WHEN rating IS NULL THEN 'B' ELSE 'D' END")]);

        /* Permissions */
        $new = ['indents' => ['view', 'create', 'edit', 'delete', 'approve'], 'payables' => ['view', 'create', 'edit', 'delete', 'approve']];
        foreach ($new as $module => $actions) {
            foreach ($actions as $a) {
                DB::table('permissions')->insertOrIgnore(['key' => "$module.$a", 'module' => $module, 'action' => $a]);
            }
        }
        $grants = [
            'director' => ['indents.*', 'payables.*'],
            'project_manager' => ['indents.view', 'indents.create', 'indents.edit', 'inventory.create', 'inventory.edit'],
            'purchase_manager' => ['indents.view', 'indents.edit', 'payables.view', 'payables.create', 'payables.edit'],
            'accounts' => ['indents.view', 'payables.*', 'inventory.view'],
            'store_keeper' => ['indents.view', 'indents.create', 'purchase.create', 'purchase.edit'],
        ];
        $perms = DB::table('permissions')->get(['id', 'key']);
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

        /* Approval rules: indents (PM, Director from ₹2 lakh), vendor bills (Accounts, Director from ₹5 lakh) */
        $role = fn ($k) => DB::table('access_roles')->where('key', $k)->value('id');
        foreach ([['indent', 'Material indents', [['project_manager', 0, 'Project manager approval'], ['director', 200000, 'Director sign-off (₹2 lakh+)']]],
            ['vendor_bill', 'Vendor bills', [['accounts', 0, 'Accounts check'], ['director', 500000, 'Director sign-off (₹5 lakh+)']]]] as [$type, $name, $steps]) {
            $rule = DB::table('approval_rules')->insertGetId(['document_type' => $type, 'name' => $name, 'min_amount' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($steps as $i => [$rk, $min, $label]) {
                DB::table('approval_rule_steps')->insert(['approval_rule_id' => $rule, 'sequence' => $i + 1, 'access_role_id' => $role($rk), 'user_id' => null, 'min_amount' => $min, 'label' => $label]);
            }
        }
    }

    public function down(): void
    {
        DB::table('approval_rules')->whereIn('document_type', ['indent', 'vendor_bill'])->delete();
        Schema::dropIfExists('vendor_payment_allocations');
        Schema::dropIfExists('vendor_payments');
        Schema::dropIfExists('vendor_bill_items');
        Schema::dropIfExists('vendor_bills');
        Schema::table('goods_receipt_items', fn (Blueprint $t) => $t->dropColumn('rejected_quantity'));
        Schema::table('goods_receipts', function (Blueprint $t) { $t->dropConstrainedForeignId('warehouse_id'); $t->dropColumn('challan_no'); });
        Schema::table('purchase_order_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('indent_item_id'));
        Schema::table('purchase_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('warehouse_id'); $t->dropConstrainedForeignId('indent_id'); $t->dropConstrainedForeignId('rfq_id');
            $t->dropColumn(['payment_terms', 'warranty', 'freight']);
        });
        Schema::dropIfExists('rfq_quotes');
        Schema::dropIfExists('rfq_vendors');
        Schema::dropIfExists('rfq_items');
        Schema::dropIfExists('rfqs');
        Schema::table('material_movements', fn (Blueprint $t) => $t->dropForeign(['indent_id']));
        Schema::dropIfExists('material_indent_items');
        Schema::dropIfExists('material_indents');
        Schema::dropIfExists('material_movement_items');
        Schema::dropIfExists('material_movements');
        Schema::dropIfExists('stock_ledger');
        Schema::dropIfExists('warehouse_stock');
        Schema::table('inventory_vendors', fn (Blueprint $t) => $t->dropColumn(['pan', 'gst_treatment', 'tds_applicable', 'tds_rate', 'bank_name', 'bank_account_encrypted',
            'bank_account_last4', 'ifsc', 'credit_days', 'grade', 'approval_status', 'quality_rating', 'delivery_rating', 'price_rating', 'credit_rating']));
        Schema::table('inventory_categories', fn (Blueprint $t) => $t->dropColumn('allowed_wastage_pct'));
        Schema::table('inventory_items', fn (Blueprint $t) => $t->dropColumn(['hsn_code', 'standard_rate', 'max_stock', 'reorder_point', 'lead_time_days',
            'warranty_months', 'batch_tracking', 'barcode']));
        \App\Models\Permission::whereIn('module', ['indents', 'payables'])->delete();
    }
};
