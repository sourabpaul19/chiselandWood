<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 - commercial & finance (blueprint §39-46):
 *  - client RA billing with advance recovery and retention; receipts with TDS; retention release
 *  - general ledger (chart of accounts, journal entries / lines) fed from every transaction; bank & cash books; bank reconciliation
 *  - TDS challans; e-invoice (IRN) fields; books lock date
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->enum('type', ['asset', 'liability', 'equity', 'income', 'expense']);
            $t->string('group', 60);
            $t->string('system_key', 40)->nullable()->unique();
            $t->boolean('is_bank')->default(false);
            $t->boolean('is_cash')->default(false);
            $t->string('bank_name')->nullable();
            $t->string('account_last4', 4)->nullable();
            $t->string('ifsc', 15)->nullable();
            $t->decimal('opening_balance', 15, 2)->default(0);   // + debit / - credit
            $t->date('opening_date')->nullable();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete(); // opening belongs to a company
            $t->string('status', 10)->default('active');
            $t->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('voucher_no', 40);
            $t->string('voucher_type', 20);   // sales, receipt, purchase, payment, journal, contra, expense, credit_note, subcontract
            $t->date('entry_date');
            $t->string('source_type', 60)->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->string('narration', 500)->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->boolean('is_manual')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['source_type', 'source_id']);
            $t->index(['company_id', 'entry_date']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained('accounts');
            $t->decimal('debit', 15, 2)->default(0);
            $t->decimal('credit', 15, 2)->default(0);
            $t->string('party_type', 30)->nullable();     // client, vendor (subcontractor), supplier
            $t->unsignedBigInteger('party_id')->nullable();
            $t->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->unsignedBigInteger('wbs_id')->nullable();
            $t->string('note', 255)->nullable();
            $t->date('cleared_on')->nullable();          // bank reconciliation
            $t->timestamps();
            $t->index(['account_id', 'project_id']);
            $t->index(['party_type', 'party_id']);
        });

        Schema::create('client_ra_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('ra_no', 40)->unique();
            $t->foreignId('contract_id')->constrained('contracts');
            $t->foreignId('project_id')->constrained('projects');
            $t->foreignId('client_id')->constrained('clients');
            $t->unsignedInteger('sequence');
            $t->date('period_from')->nullable();
            $t->date('period_to');
            $t->boolean('is_final')->default(false);
            $t->decimal('previous_gross', 15, 2)->default(0);
            $t->decimal('gross_amount', 15, 2)->default(0);     // value of work this bill (before GST)
            $t->decimal('advance_recovery', 15, 2)->default(0);
            $t->decimal('retention_amount', 15, 2)->default(0);
            $t->decimal('other_deductions', 15, 2)->default(0);
            $t->string('deduction_note')->nullable();
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->decimal('gst_amount', 15, 2)->default(0);
            $t->decimal('tds_rate', 5, 2)->default(0);
            $t->decimal('tds_amount', 15, 2)->default(0);      // expected TDS the client will deduct
            $t->decimal('net_receivable', 15, 2)->default(0);  // gross + GST - advance - retention - other (before client TDS)
            $t->string('status', 20)->default('draft');        // draft, submitted, certified, disputed, invoiced, partially_paid, paid, cancelled
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('certified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('certified_at')->nullable();
            $t->string('certified_via', 10)->nullable();        // portal / office
            $t->string('client_comment', 1000)->nullable();
            $t->foreignId('service_invoice_id')->nullable()->constrained('service_invoices')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('client_ra_bill_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_ra_bill_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('wbs_id')->nullable();
            $t->unsignedBigInteger('variation_id')->nullable();
            $t->string('description');
            $t->decimal('contract_amount', 15, 2);
            $t->decimal('previous_pct', 6, 2)->default(0);
            $t->decimal('cumulative_pct', 6, 2)->default(0);
            $t->decimal('amount', 15, 2)->default(0);           // this bill
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::table('service_invoices', function (Blueprint $t) {
            $t->decimal('advance_adjusted', 15, 2)->default(0)->after('grand_total');
            $t->decimal('retention_held', 15, 2)->default(0)->after('advance_adjusted');
            $t->decimal('due_amount', 15, 2)->nullable()->after('retention_held');
            $t->date('due_date')->nullable()->after('invoice_date');
        });
        foreach (['service_invoices', 'invoices'] as $tbl) {
            Schema::table($tbl, function (Blueprint $t) use ($tbl) {
                if ($tbl === 'invoices') {
                    $t->date('due_date')->nullable()->after('invoice_date');
                }
                $t->string('irn', 64)->nullable();
                $t->string('ack_no', 30)->nullable();
                $t->dateTime('ack_date')->nullable();
                $t->string('einvoice_status', 15)->nullable();    // null / generated / cancelled / not_applicable
                $t->foreignId('einvoice_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
        if (!Schema::hasColumn('service_invoices', 'finalized_at')) {
            Schema::table('service_invoices', fn (Blueprint $t) => $t->timestamp('finalized_at')->nullable());
        }

        Schema::table('payments', function (Blueprint $t) {
            $t->decimal('tds_amount', 15, 2)->default(0)->after('amount');
            $t->foreignId('bank_account_id')->nullable()->after('payment_method')->constrained('accounts')->nullOnDelete();
            $t->string('reference', 80)->nullable()->after('bank_account_id');
            $t->boolean('tds_certificate_received')->default(false);
        });

        Schema::table('billing_milestones', function (Blueprint $t) {
            $t->boolean('is_advance')->default(false)->after('percent');
        });
        DB::table('billing_milestones')->where('milestone', 'like', 'Advance%')->update(['is_advance' => true]);

        Schema::table('contracts', function (Blueprint $t) {
            $t->decimal('retention_released', 15, 2)->default(0);
            $t->date('retention_released_on')->nullable();
        });

        // Advances to subcontractors are paid against the work order (no RA bill yet)
        Schema::table('subcontract_payments', function (Blueprint $t) {
            $t->foreignId('work_order_id')->nullable()->after('id')->constrained('work_orders')->nullOnDelete();
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
        });
        DB::statement('ALTER TABLE subcontract_payments MODIFY ra_bill_id BIGINT UNSIGNED NULL');
        DB::statement('UPDATE subcontract_payments p JOIN ra_bills b ON b.id = p.ra_bill_id SET p.work_order_id = b.work_order_id');

        foreach (['vendor_payments', 'expenses'] as $tbl) {
            Schema::table($tbl, fn (Blueprint $t) => $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete());
        }

        Schema::create('tds_challans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('section', 10);
            $t->char('period', 7);                 // YYYY-MM the TDS was deducted in
            $t->decimal('amount', 15, 2);
            $t->decimal('interest', 15, 2)->default(0);
            $t->string('challan_no', 20);
            $t->string('bsr_code', 10);
            $t->date('deposited_on');
            $t->foreignId('bank_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'section', 'period']);
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        $company = DB::table('companies')->where('is_default', true)->value('id');
        $a = fn ($code, $name, $type, $group, $key = null, $extra = []) => DB::table('accounts')->insert(array_merge(
            ['code' => $code, 'name' => $name, 'type' => $type, 'group' => $group, 'system_key' => $key, 'created_at' => $now, 'updated_at' => $now], $extra));
        // Assets
        $a('1100', 'Cash in hand', 'asset', 'Cash & bank', 'cash', ['is_cash' => true]);
        $a('1200', 'HDFC Bank - current account', 'asset', 'Cash & bank', 'bank', ['is_bank' => true, 'bank_name' => 'HDFC Bank', 'account_last4' => '4821', 'ifsc' => 'HDFC0000052']);
        $a('1210', 'ICICI Bank - collections account', 'asset', 'Cash & bank', 'bank_collections', ['is_bank' => true, 'bank_name' => 'ICICI Bank', 'account_last4' => '0937', 'ifsc' => 'ICIC0000123']);
        $a('1300', 'Sundry debtors', 'asset', 'Receivables', 'debtors');
        $a('1310', 'Retention receivable from clients', 'asset', 'Receivables', 'retention_receivable');
        $a('1320', 'TDS receivable (deducted by clients)', 'asset', 'Duties & taxes', 'tds_receivable');
        $a('1400', 'Input CGST', 'asset', 'Duties & taxes', 'input_cgst');
        $a('1401', 'Input SGST', 'asset', 'Duties & taxes', 'input_sgst');
        $a('1402', 'Input IGST', 'asset', 'Duties & taxes', 'input_igst');
        $a('1500', 'Advances to subcontractors', 'asset', 'Loans & advances', 'subcontract_advance');
        $a('1700', 'Furniture, tools & equipment', 'asset', 'Fixed assets', 'fixed_assets');
        // Liabilities
        $a('2100', 'Sundry creditors - suppliers', 'liability', 'Payables', 'creditors');
        $a('2110', 'Subcontractor payables', 'liability', 'Payables', 'subcontract_payable');
        $a('2120', 'Retention payable to subcontractors', 'liability', 'Payables', 'retention_payable');
        $a('2200', 'Output CGST', 'liability', 'Duties & taxes', 'output_cgst');
        $a('2201', 'Output SGST', 'liability', 'Duties & taxes', 'output_sgst');
        $a('2202', 'Output IGST', 'liability', 'Duties & taxes', 'output_igst');
        $a('2300', 'TDS payable - 194C contractors', 'liability', 'Duties & taxes', 'tds_194c');
        $a('2301', 'TDS payable - 194Q purchases', 'liability', 'Duties & taxes', 'tds_194q');
        $a('2400', 'Advances from clients', 'liability', 'Current liabilities', 'client_advance');
        // Equity
        $a('3100', 'Share capital', 'equity', 'Capital', 'capital');
        $a('3200', 'Reserves & surplus', 'equity', 'Capital', 'reserves');
        // Income
        $a('4100', 'Contract revenue - interior works', 'income', 'Direct income', 'revenue_contract');
        $a('4200', 'Sales - furniture & goods', 'income', 'Direct income', 'revenue_goods');
        $a('4300', 'Recoveries from contractors', 'income', 'Other income', 'recoveries');
        $a('4900', 'Other income', 'income', 'Other income', 'other_income');
        // Expenses
        $a('5100', 'Material consumed - projects', 'expense', 'Direct costs', 'material_cost');
        $a('5200', 'Subcontract cost', 'expense', 'Direct costs', 'subcontract_cost');
        $a('5300', 'Site labour & expenses', 'expense', 'Direct costs', 'site_expense');
        $a('6100', 'Office & administrative expenses', 'expense', 'Indirect expenses', 'admin_expense');
        $a('6300', 'Bank charges', 'expense', 'Indirect expenses', 'bank_charges');
        // Opening balances so the balance sheet starts square (books open 1 Apr 2026)
        foreach (['bank' => 2500000, 'cash' => 50000, 'fixed_assets' => 650000, 'capital' => -1000000, 'reserves' => -2200000] as $k => $v) {
            DB::table('accounts')->where('system_key', $k)->update(['opening_balance' => $v, 'opening_date' => '2026-04-01', 'company_id' => $company]);
        }

        $new = ['ledger' => ['view', 'create', 'edit', 'delete', 'approve'], 'client_billing' => ['view', 'create', 'edit', 'delete', 'approve'],
            'tax' => ['view', 'create', 'edit', 'delete', 'approve'], 'controls' => ['view']];
        foreach ($new as $module => $actions) {
            foreach ($actions as $act) {
                DB::table('permissions')->insertOrIgnore(['key' => "$module.$act", 'module' => $module, 'action' => $act]);
            }
        }
        $grants = [
            'director' => ['ledger.view', 'ledger.approve', 'client_billing.*', 'tax.view', 'tax.approve', 'controls.*'],
            'accounts' => ['ledger.*', 'client_billing.*', 'tax.*', 'controls.*'],
            'project_manager' => ['client_billing.view', 'client_billing.create', 'client_billing.edit', 'controls.*'],
            'sales' => ['client_billing.view'],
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
        DB::table('settings')->insertOrIgnore([
            ['key' => 'books_locked_until', 'value' => null, 'group' => 'accounts', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'einvoice_gsp_provider', 'value' => null, 'group' => 'einvoice', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'einvoice_turnover_applicable', 'value' => '1', 'group' => 'einvoice', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tds_challans');
        foreach (['vendor_payments', 'expenses', 'subcontract_payments'] as $tbl) {
            Schema::table($tbl, fn (Blueprint $t) => $t->dropConstrainedForeignId('bank_account_id'));
        }
        Schema::table('subcontract_payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('work_order_id'));
        Schema::table('contracts', fn (Blueprint $t) => $t->dropColumn(['retention_released', 'retention_released_on']));
        Schema::table('billing_milestones', fn (Blueprint $t) => $t->dropColumn('is_advance'));
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('bank_account_id');
            $t->dropColumn(['tds_amount', 'reference', 'tds_certificate_received']);
        });
        foreach (['service_invoices', 'invoices'] as $tbl) {
            Schema::table($tbl, function (Blueprint $t) {
                $t->dropConstrainedForeignId('einvoice_by');
                $t->dropColumn(['irn', 'ack_no', 'ack_date', 'einvoice_status', 'due_date']);
            });
        }
        Schema::table('service_invoices', fn (Blueprint $t) => $t->dropColumn(['advance_adjusted', 'retention_held', 'due_amount']));
        Schema::dropIfExists('client_ra_bill_items');
        Schema::dropIfExists('client_ra_bills');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
        DB::table('permissions')->whereIn('module', ['ledger', 'client_billing', 'tax', 'controls'])->delete();
    }
};
