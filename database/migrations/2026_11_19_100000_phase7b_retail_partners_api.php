<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7B (blueprint §60-63, API): retail POS and experience-centre walk-ins, dealer / architect / contractor partners
 * with portals, schemes and commission, and API tokens for integrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $t) {
            $t->foreignId('inventory_category_id')->nullable()->after('brand_id')->constrained('inventory_categories')->nullOnDelete();
            $t->boolean('is_catalogue')->default(false)->after('status');
            $t->string('image_path')->nullable();
            $t->string('spec_path')->nullable();
        });

        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('partner_code', 20)->unique();
            $t->string('type', 12);                 // dealer, architect, contractor
            $t->string('name');                     // contact person
            $t->string('firm')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('gstin', 15)->nullable();
            $t->string('state', 40)->nullable();
            $t->string('city', 60)->nullable();
            $t->string('address', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('discount_pct', 5, 2)->default(0);     // dealer price = MRP less this
            $t->decimal('commission_pct', 5, 2)->default(0);   // architect / contractor referral commission
            $t->decimal('credit_limit', 12, 2)->default(0);
            $t->unsignedSmallInteger('credit_days')->default(0);
            $t->string('status', 10)->default('active');
            $t->string('notes', 1000)->nullable();
            $t->timestamps();
        });
        Schema::create('schemes', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('partner_type', 12);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->decimal('target_value', 12, 2);
            $t->decimal('bonus_pct', 5, 2);
            $t->string('description', 1000)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('walk_ins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('visit_no', 20)->unique();
            $t->date('visit_date');
            $t->string('name');
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('city', 60)->nullable();
            $t->string('source', 12);               // walk_in, referral, architect, dealer, online, repeat
            $t->string('referral_name')->nullable();
            $t->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $t->foreignId('salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('categories')->nullable();
            $t->decimal('budget', 12, 2)->nullable();
            $t->string('requirement', 2000)->nullable();
            $t->string('stage', 14)->default('visited');
            $t->string('lost_reason')->nullable();
            $t->date('next_follow_up')->nullable();
            $t->unsignedTinyInteger('feedback_rating')->nullable();
            $t->string('feedback_comment', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('retail_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('order_no', 20)->unique();
            $t->string('channel', 12);              // counter, dealer, architect
            $t->string('status', 12)->default('quotation');   // quotation, confirmed, dispatched, delivered, installed, cancelled
            $t->foreignId('walk_in_id')->nullable()->constrained('walk_ins')->nullOnDelete();
            $t->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();         // dealer buying, or architect who referred
            $t->string('customer_name');
            $t->string('customer_phone', 20)->nullable();
            $t->string('customer_gstin', 15)->nullable();
            $t->string('customer_state', 40)->default('WB');
            $t->string('delivery_address', 500)->nullable();
            $t->foreignId('salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->date('order_date');
            $t->decimal('mrp_total', 14, 2)->default(0);
            $t->decimal('discount_amount', 14, 2)->default(0);
            $t->decimal('taxable_amount', 14, 2)->default(0);
            $t->decimal('cgst', 12, 2)->default(0);
            $t->decimal('sgst', 12, 2)->default(0);
            $t->decimal('igst', 12, 2)->default(0);
            $t->decimal('grand_total', 14, 2)->default(0);
            $t->decimal('paid_amount', 14, 2)->default(0);
            $t->decimal('returned_amount', 14, 2)->default(0);
            $t->boolean('on_credit')->default(false);
            $t->date('due_date')->nullable();
            $t->decimal('commission_amount', 12, 2)->default(0);
            $t->decimal('cogs', 14, 2)->default(0);
            $t->string('invoice_no', 20)->nullable()->unique();
            $t->date('invoice_date')->nullable();
            $t->date('dispatched_on')->nullable();
            $t->string('vehicle_no', 20)->nullable();
            $t->string('lr_no', 30)->nullable();
            $t->date('delivered_on')->nullable();
            $t->boolean('installation_required')->default(false);
            $t->date('installed_on')->nullable();
            $t->string('notes', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('walk_ins', fn (Blueprint $t) => $t->foreignId('retail_order_id')->nullable()->constrained('retail_orders')->nullOnDelete());
        Schema::create('retail_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('retail_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->constrained('inventory_items');
            $t->decimal('quantity', 10, 2);
            $t->decimal('mrp', 12, 2);
            $t->decimal('discount_pct', 5, 2)->default(0);
            $t->decimal('rate', 12, 2);              // after discount, before GST
            $t->decimal('gst_rate', 5, 2);
            $t->decimal('taxable', 12, 2);
            $t->decimal('gst', 12, 2);
            $t->decimal('total', 12, 2);
            $t->decimal('cost_rate', 12, 2)->nullable();
            $t->decimal('returned_qty', 10, 2)->default(0);
        });
        Schema::create('retail_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('retail_order_id')->constrained()->cascadeOnDelete();
            $t->date('payment_date');
            $t->decimal('amount', 12, 2);
            $t->string('mode', 10);
            $t->string('reference', 80)->nullable();
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('retail_returns', function (Blueprint $t) {
            $t->id();
            $t->string('return_no', 20)->unique();
            $t->foreignId('retail_order_id')->constrained();
            $t->date('return_date');
            $t->json('lines');
            $t->decimal('taxable', 12, 2);
            $t->decimal('gst', 12, 2);
            $t->decimal('total', 12, 2);
            $t->string('settlement', 10);           // refund, credit
            $t->string('refund_mode', 10)->nullable();
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->string('reason', 500);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('partner_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->constrained();
            $t->date('payout_date');
            $t->decimal('amount', 12, 2);
            $t->string('mode', 10);
            $t->string('reference', 80)->nullable();
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('partner_requests', function (Blueprint $t) {
            $t->id();
            $t->string('request_no', 20)->unique();
            $t->foreignId('partner_id')->constrained();
            $t->string('type', 15);                 // quotation, sample, design_help
            $t->string('project_name')->nullable();
            $t->string('client_name')->nullable();
            $t->string('details', 2000)->nullable();
            $t->json('items')->nullable();          // [{item_id, qty}]
            $t->string('status', 12)->default('open');   // open, in_progress, done, declined
            $t->string('response', 1000)->nullable();
            $t->foreignId('retail_order_id')->nullable()->constrained('retail_orders')->nullOnDelete();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('catalogue_saves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->decimal('quantity', 10, 2)->default(1);
            $t->timestamps();
            $t->unique(['user_id', 'inventory_item_id']);
        });
        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();     // acts as this user
            $t->char('token_hash', 64)->unique();
            $t->string('token_hint', 8);
            $t->json('abilities');
            $t->timestamp('last_used_at')->nullable();
            $t->string('last_ip', 45)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        DB::table('accounts')->insertOrIgnore(['code' => '2130', 'name' => 'Commission payable - partners', 'type' => 'liability', 'group' => 'Payables', 'system_key' => 'commission_payable', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('accounts')->insertOrIgnore(['code' => '6240', 'name' => 'Commission to dealers & architects', 'type' => 'expense', 'group' => 'Indirect expenses', 'system_key' => 'commission', 'created_at' => $now, 'updated_at' => $now]);

        $new = ['retail' => ['view', 'create', 'edit', 'delete', 'approve'], 'partners' => ['view', 'create', 'edit', 'delete', 'approve'], 'integrations' => ['view', 'create', 'delete']];
        foreach ($new as $module => $actions) {
            foreach ($actions as $act) {
                DB::table('permissions')->insertOrIgnore(['key' => "$module.$act", 'module' => $module, 'action' => $act]);
            }
        }
        // Experience-centre sales role
        if (!DB::table('access_roles')->where('key', 'retail_sales')->exists()) {
            DB::table('access_roles')->insert(['key' => 'retail_sales', 'name' => 'Experience Centre Sales', 'description' => 'Walk-ins, counter sales and partner orders at the experience centre.',
                'created_at' => $now, 'updated_at' => $now]);
        }
        $grants = [
            'director' => ['retail.view', 'retail.approve', 'partners.view', 'partners.approve'],
            'accounts' => ['retail.*', 'partners.*'],
            'sales' => ['retail.*', 'partners.view', 'partners.create', 'partners.edit'],
            'retail_sales' => ['dashboard.view', 'retail.view', 'retail.create', 'retail.edit', 'partners.view', 'inventory.view', 'clients.view', 'leads.view', 'leads.create'],
            'store_keeper' => ['retail.view', 'retail.edit'],
        ];
        $perms = DB::table('permissions')->get(['id', 'key']);
        foreach ($grants as $roleKey => $list) {
            $roleId = DB::table('access_roles')->where('key', $roleKey)->value('id');
            foreach ($perms as $p) {
                [$m, $act] = explode('.', $p->key);
                foreach ($list as $g) {
                    [$gm, $ga] = explode('.', $g);
                    if ($roleId && $gm === $m && ($ga === '*' || $ga === $act) && (in_array($m, array_keys($new), true) || $roleKey === 'retail_sales')) {
                        DB::table('access_role_permission')->insertOrIgnore(['access_role_id' => $roleId, 'permission_id' => $p->id]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['api_tokens', 'catalogue_saves', 'partner_requests', 'partner_payouts', 'retail_returns', 'retail_payments', 'retail_order_items'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('walk_ins', fn (Blueprint $t) => $t->dropConstrainedForeignId('retail_order_id'));
        foreach (['retail_orders', 'walk_ins', 'schemes', 'partners'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('inventory_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('inventory_category_id');
            $t->dropColumn(['is_catalogue', 'image_path', 'spec_path']);
        });
        DB::table('permissions')->whereIn('module', ['retail', 'partners', 'integrations'])->delete();
    }
};
