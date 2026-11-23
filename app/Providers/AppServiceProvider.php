<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The portal uses Bootstrap 5, not Tailwind - render page links with Bootstrap markup.
        \Illuminate\Pagination\Paginator::useBootstrapFive();

        // Outgoing email: SMTP details saved under Settings override the .env ones (MAIL_MAILER still decides whether SMTP is used).
        try {
            if ($host = setting('smtp_host')) {
                $pw = setting('smtp_password');
                try { $pw = $pw ? \Illuminate\Support\Facades\Crypt::decryptString($pw) : null; } catch (\Throwable) { /* older plain value */ }
                $enc = setting('smtp_encryption');
                config(['mail.mailers.smtp.host' => $host, 'mail.mailers.smtp.port' => (int) (setting('smtp_port') ?: 587),
                    'mail.mailers.smtp.username' => setting('smtp_username'), 'mail.mailers.smtp.password' => $pw,
                    'mail.mailers.smtp.scheme' => $enc === 'ssl' ? 'smtps' : ($enc === 'tls' ? 'smtp' : null)]);
            }
            if ($from = setting('mail_from_address')) {
                config(['mail.from.address' => $from, 'mail.from.name' => setting('mail_from_name') ?: setting('company_name', config('mail.from.name'))]);
            }
        } catch (\Throwable) {
            // database not ready (install / migrations) - keep the .env mail settings
        }

        // Back-office permissions: @can('purchase.approve'), Gate::allows('expenses.create')…
        \Illuminate\Support\Facades\Gate::before(function ($user, string $ability) {
            if (str_contains($ability, '.') && $user->role === 'admin') {
                return $user->hasPermission($ability);
            }

            return null;
        });

        // Header data for back-office pages: company switcher, approvals count, notifications.
        \Illuminate\Support\Facades\View::composer('layouts.admin', function ($view) {
            $user = auth()->user();
            if (!$user || $user->role !== 'admin') {
                return;
            }
            $view->with('hdrCompanies', \App\Support\CompanyContext::all())
                ->with('hdrCompanyFilter', \App\Support\CompanyContext::filterId())
                ->with('hdrApprovals', app(\App\Services\ApprovalService::class)->pendingCount($user))
                ->with('hdrNotifications', $user->notifications()->latest()->limit(8)->get())
                ->with('hdrUnread', $user->unreadNotifications()->count());
        });

        // Older stock screens (GRN, invoices, credit notes) write stock_transactions - mirror them into the warehouse ledger.
        \App\Models\StockTransaction::created(fn ($t) => app(\App\Services\StockService::class)->fromTransaction($t));

        // General ledger: every finance document keeps its own journal entry in step (blueprint §42).
        foreach ([\App\Models\ServiceInvoice::class, \App\Models\Invoice::class, \App\Models\Payment::class, \App\Models\CreditNote::class,
                     \App\Models\VendorBill::class, \App\Models\VendorPayment::class, \App\Models\RaBill::class, \App\Models\SubcontractPayment::class,
                     \App\Models\Expense::class, \App\Models\TdsChallan::class,
                     \App\Models\PayrollRun::class, \App\Models\SalaryAdvance::class, \App\Models\StatutoryPayment::class,
                     \App\Models\Asset::class, \App\Models\DepreciationRun::class,
                     \App\Models\RetailOrder::class, \App\Models\RetailPayment::class, \App\Models\RetailReturn::class, \App\Models\PartnerPayout::class,
                     \App\Models\StockLedger::class] as $cls) {   // Phase 8: perpetual inventory
            $cls::saved(fn ($doc) => app(\App\Services\AccountingService::class)->sync($doc));
            $cls::deleted(fn ($doc) => app(\App\Services\AccountingService::class)->remove($doc));
        }
        // Chart of accounts changed: drop the per-request chart cache used by the financial statements (Phase 8).
        \App\Models\Account::saved(fn () => \App\Services\FinancialStatements::flush());
        \App\Models\Account::deleted(fn () => \App\Services\FinancialStatements::flush());

        // A goods receipt booked after its supplier bill: re-post the PO's bills so they clear "Goods received, not invoiced".
        \App\Models\StockLedger::created(function ($l) {
            if ($l->type === 'purchase' && $l->reference_type === 'goods_receipt') {
                $po = \Illuminate\Support\Facades\DB::table('goods_receipts')->where('id', $l->reference_id)->value('purchase_order_id');
                \App\Models\VendorBill::withoutGlobalScope('company')->where('purchase_order_id', $po)->get()
                    ->each(fn ($b) => app(\App\Services\AccountingService::class)->sync($b));
            }
        });

        // Login / logout trail.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($e) {
            \App\Models\AuditLog::record('login', $e->user->name . ' signed in', $e->user);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, function ($e) {
            \App\Models\AuditLog::record('login_failed', 'Failed sign-in for ' . ($e->credentials['email'] ?? 'unknown'));
        });
    }
}
