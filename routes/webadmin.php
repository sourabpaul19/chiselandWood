<?php

use App\Http\Controllers\WebAdmin;
use Illuminate\Support\Facades\Route;

/*
 * Separate website admin at /website-admin - its own accounts (web_admins), its own look.
 * Everything the public website shows is managed here; enquiries still become portal Leads.
 */
Route::prefix('website-admin')->name('webadmin.')->group(function () {
    Route::middleware('guest:webadmin')->group(function () {
        Route::get('login', [WebAdmin\AuthController::class, 'show'])->name('login');
        Route::post('login', [WebAdmin\AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.store');
    });

    Route::middleware('webadmin')->group(function () {
        Route::post('logout', [WebAdmin\AuthController::class, 'logout'])->name('logout');
        Route::get('/', [WebAdmin\DashboardController::class, 'index'])->name('dashboard');

        // page sections (home banner, headings, FAQs, stats, logos ...)
        Route::get('sections', [WebAdmin\SectionController::class, 'index'])->name('sections.index');
        Route::get('sections/{section}', [WebAdmin\SectionController::class, 'edit'])->name('sections.edit');
        Route::put('sections/{section}', [WebAdmin\SectionController::class, 'update'])->name('sections.update');

        // content items (studio, ideas, portfolio, catalogues, furniture, blog, testimonials, team)
        Route::get('content', [WebAdmin\ContentController::class, 'index'])->name('content.index');
        Route::get('content/create', [WebAdmin\ContentController::class, 'create'])->name('content.create');
        Route::post('content', [WebAdmin\ContentController::class, 'store'])->name('content.store');
        Route::get('content/{entry}/edit', [WebAdmin\ContentController::class, 'edit'])->name('content.edit');
        Route::put('content/{entry}', [WebAdmin\ContentController::class, 'update'])->name('content.update');
        Route::delete('content/{entry}', [WebAdmin\ContentController::class, 'destroy'])->name('content.destroy');

        // website enquiries (read-only view of the Leads the forms create)
        Route::get('enquiries', [WebAdmin\EnquiryController::class, 'index'])->name('enquiries.index');
        Route::get('enquiries/export', [WebAdmin\EnquiryController::class, 'export'])->name('enquiries.export');
        Route::get('enquiries/{lead}', [WebAdmin\EnquiryController::class, 'show'])->name('enquiries.show');

        // careers
        Route::get('careers', [WebAdmin\CareerController::class, 'index'])->name('careers.index');
        Route::get('careers/create', [WebAdmin\CareerController::class, 'create'])->name('careers.create');
        Route::post('careers', [WebAdmin\CareerController::class, 'store'])->name('careers.store');
        Route::get('careers/applications', [WebAdmin\CareerController::class, 'applications'])->name('careers.applications');
        Route::put('careers/applications/{application}', [WebAdmin\CareerController::class, 'updateApplication'])->name('careers.applications.update');
        Route::get('careers/applications/{application}/cv', [WebAdmin\CareerController::class, 'resume'])->name('careers.applications.cv');
        Route::get('careers/{job}/edit', [WebAdmin\CareerController::class, 'edit'])->name('careers.edit');
        Route::put('careers/{job}', [WebAdmin\CareerController::class, 'update'])->name('careers.update');
        Route::delete('careers/{job}', [WebAdmin\CareerController::class, 'destroy'])->name('careers.destroy');

        // settings & SEO
        Route::get('settings', [WebAdmin\SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [WebAdmin\SettingController::class, 'update'])->name('settings.update');
        Route::get('seo', [WebAdmin\SettingController::class, 'seo'])->name('seo.edit');
        Route::put('seo', [WebAdmin\SettingController::class, 'saveSeo'])->name('seo.update');

        // own account
        Route::get('account', [WebAdmin\AccountController::class, 'edit'])->name('account.edit');
        Route::put('account', [WebAdmin\AccountController::class, 'update'])->middleware('throttle:6,1')->name('account.update');

        // website-admin accounts (administrators only)
        Route::middleware('webadmin:admin')->group(function () {
            Route::get('users', [WebAdmin\UserController::class, 'index'])->name('users.index');
            Route::post('users', [WebAdmin\UserController::class, 'store'])->name('users.store');
            Route::put('users/{admin}', [WebAdmin\UserController::class, 'update'])->name('users.update');
        });
    });
});
