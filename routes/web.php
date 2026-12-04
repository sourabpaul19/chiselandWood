<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\EmployeeTypeController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\ProjectTypeController;
use App\Http\Controllers\Admin\ProjectStatusController;
use App\Http\Controllers\Admin\VendorCategoryController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LeadSourceController;
use App\Http\Controllers\Admin\LeadStatusController;
use App\Http\Controllers\Admin\TaskPriorityController;
use App\Http\Controllers\Admin\TaskStatusController;
use App\Http\Controllers\Admin\TaskController;
use App\Http\Controllers\Admin\InventoryCategoryController;
use App\Http\Controllers\Admin\InventoryItemController;
use App\Http\Controllers\Admin\InventoryUnitController;
use App\Http\Controllers\Admin\InventoryBrandController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\CreditNoteController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Gstr1Controller;
use App\Http\Controllers\Admin\ClientLedgerController;
use App\Http\Controllers\Admin\PurchaseOrderController;
use App\Http\Controllers\Admin\GoodsReceiptController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\ExpenseCategoryController;
use App\Http\Controllers\Admin\FinancialReportController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\InventoryVendorController;
use App\Http\Controllers\Admin\InventoryVendorCategoryController;
use App\Http\Controllers\Client\ClientDashboardController;
use App\Http\Controllers\Vendor\VendorDashboardController;
use App\Http\Controllers\Vendor\ProjectCommentController;
use App\Http\Controllers\Admin\DocumentController as AdminDocumentController;
use App\Http\Controllers\Client\DocumentController as ClientDocumentController;
use App\Http\Controllers\Vendor\DocumentController as VendorDocumentController;
use App\Http\Controllers\Admin\ProjectCommentController as AdminProjectCommentController;
use App\Http\Controllers\Client\ProjectCommentController as ClientProjectCommentController;
use App\Http\Controllers\Admin\ServiceInvoiceController;

// Public website (Phase 9 - replaces WordPress). The portal itself starts at /login.
require __DIR__ . '/website.php';
require __DIR__ . '/webadmin.php';   // separate website admin at /website-admin

// Generic "home" for signed-in users (Laravel sends signed-in visitors of /login here): go to your own portal.
Route::get('/dashboard', function () {
    $home = ['admin' => 'admin.dashboard', 'client' => 'client.dashboard', 'vendor' => 'vendor.dashboard', 'staff' => 'staff.dashboard', 'dealer' => 'partner.dashboard', 'architect' => 'partner.dashboard', 'contractor' => 'partner.dashboard'][auth()->user()->role] ?? null;

    return $home ? redirect()->route($home) : redirect()->route('login');
})->middleware(['auth'])->name('dashboard');

Route::middleware('auth')->group(function () {
    // Private files (contracts, signed PDFs, KYC, project files, task attachments) - Phase 8; the controller checks who may open each one
    Route::get('files/{path}', [\App\Http\Controllers\FileController::class, 'show'])->where('path', '.*')->name('files.show');
    // My account: change password (every role)
    Route::get('/account/password', [\App\Http\Controllers\AccountController::class, 'edit'])->name('account.password');
    Route::put('/account/password', [\App\Http\Controllers\AccountController::class, 'updatePassword'])
        ->middleware('throttle:6,1')->name('account.password.update');

    // Site execution - back office and staff portal (permissions in App\Support\SiteAccess)
    /* ================= C&W OS - Phase 7A after-sales: technicians (staff portal & back office) ================= */
    Route::get('tech/service', [\App\Http\Controllers\ServicePortalController::class, 'mine'])->name('tech.mine');
    Route::post('tech/service/{ticket}/visit', [\App\Http\Controllers\ServicePortalController::class, 'visit'])->name('tech.visit');
    Route::get('tech/service-photos/{photo}', [\App\Http\Controllers\ServicePortalController::class, 'photo'])->name('tech.photo');
    /* ================= C&W OS - Phase 6 people: self-service for every employee ================= */
    Route::prefix('me')->name('me.')->controller(\App\Http\Controllers\SelfServiceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('leave', 'applyLeave')->name('leave');
        Route::post('leave/{leave}/cancel', 'cancelLeave')->name('leave.cancel');
        Route::post('team-leave/{leave}', 'decideLeave')->name('leave.decide');
        Route::post('claims', 'claim')->middleware('throttle:20,1')->name('claim');
        Route::post('advance', 'requestAdvance')->name('advance');
        Route::get('payslips/{payslip}', 'payslip')->name('payslip');
        Route::get('incentives/{award}', 'award')->name('award');
    });
    Route::prefix('site')->name('site.')->controller(\App\Http\Controllers\SiteController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('photo/{photo}', 'photo')->name('photo');
        Route::get('{project}', 'hub')->name('hub');
        Route::get('{project}/dpr', 'dprIndex')->name('dpr.index');
        Route::get('{project}/dpr/edit', 'dprEdit')->name('dpr.edit');
        Route::post('{project}/dpr', 'dprSave')->name('dpr.save');
        Route::get('{project}/dpr/{report}', 'dprShow')->name('dpr.show');
        Route::post('{project}/dpr/{report}/review', 'dprReview')->name('dpr.review');
        Route::post('{project}/check-in', 'checkIn')->name('check-in');
        Route::get('{project}/attendance', 'attendance')->name('attendance');
        Route::post('{project}/attendance', 'markAttendance')->name('attendance.mark');
        Route::get('{project}/schedule', 'schedule')->name('schedule');
        Route::post('{project}/schedule', 'saveActivity')->name('schedule.store');
        Route::post('{project}/schedule/generate', 'generateSchedule')->name('schedule.generate');
        Route::put('{project}/schedule/{activity}', 'saveActivity')->name('schedule.update');
        Route::delete('{project}/schedule/{activity}', 'deleteActivity')->name('schedule.delete');
        Route::get('{project}/snags', 'snags')->name('snags');
        Route::post('{project}/snags', 'storeSnag')->name('snags.store');
        Route::post('{project}/snags/{snag}/advance', 'advanceSnag')->name('snags.advance');
        Route::get('{project}/safety', 'safety')->name('safety');
        Route::post('{project}/safety', 'storeSafety')->name('safety.store');
        Route::post('{project}/safety/{record}/close', 'closeSafety')->name('safety.close');
        Route::get('{project}/inspections', 'inspections')->name('inspections');
        Route::post('{project}/inspections', 'storeInspection')->name('inspections.store');
        Route::post('{project}/inspections/{inspection}/close', 'closeInspection')->name('inspections.close');
    });

    // Task workspace - one page for admin, staff, clients and vendors (permissions in App\Support\TaskAccess)
    Route::prefix('tasks')->name('tasks.')->controller(\App\Http\Controllers\TaskWorkspaceController::class)->group(function () {
        Route::get('{task}', 'show')->whereNumber('task')->name('show');
        Route::post('{task}/comments', 'comment')->middleware('throttle:30,1')->name('comment');
        Route::put('comments/{comment}', 'updateComment')->name('comment.update');
        Route::delete('comments/{comment}', 'deleteComment')->name('comment.delete');
        Route::post('{task}/work', 'updateWork')->name('work');
        Route::post('{task}/visibility', 'updateVisibility')->name('visibility');
        Route::post('{task}/checklist', 'addChecklist')->name('checklist.add');
        Route::post('checklist/{item}/toggle', 'toggleChecklist')->name('checklist.toggle');
        Route::delete('checklist/{item}', 'deleteChecklist')->name('checklist.delete');
        Route::post('{task}/files', 'upload')->middleware('throttle:20,1')->name('files.upload');
        Route::get('files/{attachment}', 'download')->name('files.download');
        Route::delete('files/{attachment}', 'deleteFile')->name('files.delete');
    });

    // Lead workspace - admin, and staff for leads they own
    Route::prefix('leads')->name('leads.')->controller(\App\Http\Controllers\LeadWorkspaceController::class)->group(function () {
        Route::get('{lead}', 'show')->whereNumber('lead')->name('show');
        Route::post('{lead}/activities', 'logActivity')->middleware('throttle:40,1')->name('activity');
        Route::post('{lead}/stage', 'changeStage')->name('stage');
        Route::post('{lead}/follow-up', 'followUp')->name('follow-up');
        Route::post('{lead}/assign', 'assign')->name('assign');
        Route::post('{lead}/convert', 'convert')->name('convert');
        Route::delete('activities/{activity}', 'deleteActivity')->name('activity.delete');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::middleware(['auth', 'role:admin'])->group(function () {
        Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])
            ->name('admin.dashboard');
    });

    Route::middleware('role:vendor')->group(function () {
        Route::get('/vendor/dashboard', [VendorDashboardController::class, 'dashboard'])
            ->name('vendor.dashboard');
        
        Route::get('/vendor/projects', [VendorDashboardController::class, 'projects'])
        ->name('vendor.projects');

        Route::get('projects/{id}/comments', [ProjectCommentController::class, 'index'])
        ->name('vendor.project.comments');

        Route::post('projects/comments/store', [ProjectCommentController::class, 'store'])
            ->name('vendor.project.comments.store');

        Route::post('projects/comments/update/{id}', [ProjectCommentController::class, 'update'])
            ->name('vendor.project.comments.update');

        // Deletes must be DELETE requests (with CSRF), never plain links.
        Route::delete('projects/comments/delete/{id}', [ProjectCommentController::class, 'destroy'])
            ->name('vendor.project.comments.delete');

        Route::delete('projects/comments/image/delete/{id}', [ProjectCommentController::class, 'deleteImage'])
            ->name('vendor.comment.image.delete');

        Route::get('vendor/tasks', [\App\Http\Controllers\SharedTasksController::class, 'index'])->name('vendor.tasks');
        Route::get('vendor/work-orders', [\App\Http\Controllers\Vendor\VendorWorkController::class, 'index'])->name('vendor.work-orders');
        Route::get('vendor/work-orders/{workOrder}', [\App\Http\Controllers\Vendor\VendorWorkController::class, 'show'])->name('vendor.work-orders.show');
        Route::post('vendor/work-orders/{workOrder}/claim', [\App\Http\Controllers\Vendor\VendorWorkController::class, 'claim'])->middleware('throttle:10,1')->name('vendor.work-orders.claim');

        Route::get('vendor/documents', [VendorDocumentController::class,'index'])->name('vendor.documents.index');
        Route::get('vendor/documents/{id}', [VendorDocumentController::class,'show'])->name('vendor.documents.show');
        Route::post('vendor/documents/{id}/sign', [VendorDocumentController::class,'sign'])->name('vendor.documents.sign');


        // Route::get('vendor/invoice/{id}/receipts', [VendorDashboardController::class, 'showReceipts'])
        // ->name('vendor.invoice.receipts');

        // Route::get('vendor/invoice/{invoice}/download', [VendorDashboardController::class, 'pdf'])
        // ->name('vendor.invoice.pdf');

        // Route::get('vendor/receipt/{payment}/download', [VendorDashboardController::class, 'downloadReceipt'])
        // ->name('vendor.receipt.download');
    });

    Route::middleware('role:client')->group(function () {
        Route::get('/client/dashboard', [ClientDashboardController::class, 'dashboard'])
            ->name('client.dashboard');
        
        Route::get('/client/projects', [ClientDashboardController::class, 'projects'])
        ->name('client.projects');

        Route::get('/client/invoices', [ClientDashboardController::class, 'invoices'])
        ->name('client.invoices');

        Route::get('client/invoice/{id}/receipts', [ClientDashboardController::class, 'showReceipts'])
        ->name('client.invoice.receipts');

        Route::get('client/invoice/{invoice}/download', [ClientDashboardController::class, 'pdf'])
        ->name('client.invoice.pdf');

        Route::get('client/service-invoice/{serviceInvoice}/download', [ClientDashboardController::class, 'servicePdf'])
        ->name('client.service-invoice.pdf');

        Route::get('client/receipt/{payment}/download', [ClientDashboardController::class, 'downloadReceipt'])
        ->name('client.receipt.download');

        Route::get('client/tasks', [\App\Http\Controllers\SharedTasksController::class, 'index'])->name('client.tasks');
        Route::get('client/approvals', [\App\Http\Controllers\Client\ClientApprovalController::class, 'index'])->name('client.approvals');
        Route::post('client/approvals/{material}', [\App\Http\Controllers\Client\ClientApprovalController::class, 'decide'])->name('client.approvals.decide');
        Route::get('client/drawings/{drawing}', [\App\Http\Controllers\Client\ClientApprovalController::class, 'drawing'])->name('client.drawings.download');
        Route::get('client/samples/{photo}', [\App\Http\Controllers\Client\ClientApprovalController::class, 'sample'])->name('client.samples.photo');

        Route::get('client/ra-bills', [\App\Http\Controllers\Client\ClientRaBillController::class, 'index'])->name('client.ra-bills');
        Route::get('client/ra-bills/{bill}', [\App\Http\Controllers\Client\ClientRaBillController::class, 'show'])->name('client.ra-bills.show');
        Route::post('client/ra-bills/{bill}', [\App\Http\Controllers\Client\ClientRaBillController::class, 'decide'])->middleware('throttle:10,1')->name('client.ra-bills.decide');
        Route::get('client/service', [\App\Http\Controllers\ServicePortalController::class, 'client'])->name('client.service');
        Route::post('client/service', [\App\Http\Controllers\ServicePortalController::class, 'raise'])->middleware('throttle:10,1')->name('client.service.raise');
        Route::post('client/service/{ticket}/feedback', [\App\Http\Controllers\ServicePortalController::class, 'feedback'])->name('client.service.feedback');
        Route::get('client/documents', [ClientDocumentController::class,'index'])->name('client.documents.index');
        Route::get('client/documents/{id}', [ClientDocumentController::class,'show'])->name('client.documents.show');
        Route::post('client/documents/{id}/sign', [ClientDocumentController::class,'sign'])->name('client.documents.sign');

        Route::get('client/projects/{id}/comments', [ClientProjectCommentController::class, 'show'])
            ->name('client.projects.comments');

        Route::post('client/projects/comments/store', [ClientProjectCommentController::class, 'store'])
            ->name('client.projects.comments.store');

        Route::post('client/projects/comments/{id}/update', [ClientProjectCommentController::class, 'update'])
            ->name('client.projects.comments.update');

        Route::delete('client/projects/comments/{id}/delete', [ClientProjectCommentController::class, 'destroy'])
            ->name('client.projects.comments.delete');

        Route::delete('client/projects/comments/image/delete/{id}', [ClientProjectCommentController::class, 'deleteImage'])
            ->name('client.projects.comments.image.delete');
    });

    // ---------------- Dealer / architect / contractor portal ----------------
    Route::middleware('role:dealer,architect,contractor')->prefix('partner')->name('partner.')->controller(\App\Http\Controllers\PartnerPortalController::class)->group(function () {
        Route::get('dashboard', 'dashboard')->name('dashboard');
        Route::get('catalogue', 'catalogue')->name('catalogue');
        Route::get('catalogue/{item}/spec', 'spec')->name('spec');
        Route::post('list', 'save')->middleware('throttle:60,1')->name('save');
        Route::get('list', 'list')->name('list');
        Route::post('list/update', 'updateList')->name('list.update');
        Route::post('orders', 'placeOrder')->middleware('throttle:10,1')->name('orders.place');
        Route::get('orders', 'orders')->name('orders');
        Route::get('orders/{order}/invoice', 'invoice')->name('invoice');
        Route::get('requests', 'requests')->name('requests');
        Route::post('requests', 'storeRequest')->middleware('throttle:10,1')->name('requests.store');
    });

    // ---------------- Staff portal ----------------
    Route::middleware('role:staff')->prefix('staff')->name('staff.')->controller(\App\Http\Controllers\Staff\StaffPortalController::class)->group(function () {
        Route::get('dashboard', 'dashboard')->name('dashboard');
        Route::get('tasks', 'tasks')->name('tasks');
        Route::post('tasks/{task}/status', 'updateTaskStatus')->name('tasks.status');
        Route::get('projects', 'projects')->name('projects');
        Route::get('projects/{project}', 'thread')->name('project');
        Route::get('leads', 'leads')->name('leads');
        Route::post('comments', 'storeComment')->name('comments.store');
        Route::post('comments/{id}', 'updateComment')->name('comments.update');
        Route::delete('comments/{id}', 'deleteComment')->name('comments.delete');
        Route::delete('comments/images/{id}', 'deleteImage')->name('comments.image.delete');
    });

});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {

    Route::get('documents', [AdminDocumentController::class,'index'])->name('documents.index');
    Route::get('documents/create', [AdminDocumentController::class,'create'])->name('documents.create');
    Route::post('documents/store', [AdminDocumentController::class,'store'])->name('documents.store');
    Route::get('documents/signed', [AdminDocumentController::class,'signedIndex'])->name('documents.signed');

    Route::get('documents/{id}/edit', [AdminDocumentController::class,'edit'])->name('documents.edit');
    Route::post('documents/{id}/update', [AdminDocumentController::class,'update'])->name('documents.update');

    // Project comments
    Route::get('projects/{id}/comments', [AdminProjectCommentController::class, 'show'])
        ->name('projects.comments');

    Route::post('projects/comments/store', [AdminProjectCommentController::class, 'store'])
        ->name('projects.comments.store');

    Route::post('projects/comments/{id}/update', [AdminProjectCommentController::class, 'update'])
        ->name('projects.comments.update');

    Route::post('projects/comments/{id}/delete', [AdminProjectCommentController::class, 'destroy'])
            ->name('projects.comments.delete');
    
    Route::post('projects/comments/image/delete/{id}', [AdminProjectCommentController::class, 'deleteImage'])
            ->name('projects.comments.image.delete');

    Route::resource('service-invoices', ServiceInvoiceController::class);
    Route::get('service-invoices/{serviceInvoice}/edit', [ServiceInvoiceController::class,'edit'])->name('service-invoices.edit');
    Route::put('service-invoices/{serviceInvoice}', [ServiceInvoiceController::class,'update'])->name('service-invoices.update');
    Route::get('service-invoices/{serviceInvoice}/pdf', [ServiceInvoiceController::class,'pdf'])->name('service-invoices.pdf');
    Route::post('service-invoices/{serviceInvoice}/finalize', [ServiceInvoiceController::class, 'finalize'])->name('service-invoices.finalize');
    Route::post('service-invoices/{serviceInvoice}/payment',[PaymentController::class,'storeService'])->name('service-invoices.payment');
    Route::get('service-invoices/{serviceInvoice}/ledger',[ServiceInvoiceController::class, 'ledger'])->name('service-invoices.ledger');
    Route::post('service-invoices/{serviceInvoice}/cancel',[ServiceInvoiceController::class, 'cancel'])->name('service-invoices.cancel');

    Route::get('service-payments/{payment}/receipt',[PaymentController::class, 'downloadReceipt'])->name('service-payments.receipt');


    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('/clients/create', [ClientController::class, 'create'])->name('clients.create');
    Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit');
    Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');
    Route::delete('/clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');
    Route::get('/clients/trash', [ClientController::class, 'trash'])->name('clients.trash');
    Route::post('/clients/{id}/restore', [ClientController::class, 'restore'])->name('clients.restore');
    Route::delete('/clients/{id}/force', [ClientController::class, 'force'])->name('clients.force');
    Route::patch('/clients/{client}/status-toggle', [ClientController::class, 'toggleStatus'])->name('clients.status.toggle');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');

    Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
    Route::get('staff/create', [StaffController::class, 'create'])->name('staff.create');

    /* 🔥 MOVE THIS UP */
    Route::get('staff/trash', [StaffController::class, 'trash'])->name('staff.trash');

    Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
    Route::get('staff/{user}/edit', [StaffController::class, 'edit'])->name('staff.edit');
    Route::put('staff/{user}', [StaffController::class, 'update'])->name('staff.update');
    Route::delete('staff/{user}', [StaffController::class, 'destroy'])->name('staff.destroy');
    Route::post('staff/{id}/restore', [StaffController::class, 'restore'])->name('staff.restore');
    Route::delete('staff/{id}/force', [StaffController::class, 'force'])->name('staff.force');
    Route::post('staff/{user}/status-toggle', [StaffController::class, 'toggleStatus'])->name('staff.status.toggle');

    /* ⛔ KEEP THIS LAST */
    Route::get('staff/{user}', [StaffController::class, 'show'])->name('staff.show');
    
    /* ======================
    DEPARTMENTS
    ====================== */
    Route::resource('departments', DepartmentController::class)->except(['show', 'create']);
    Route::get('departments/trash', [DepartmentController::class,'trash'])->name('departments.trash');
    Route::post('departments/{id}/restore', [DepartmentController::class,'restore'])->name('departments.restore');
    Route::post('departments/{id}/force',[DepartmentController::class,'force'])->name('departments.force');
    Route::patch('departments/{department}/status-toggle',[DepartmentController::class, 'toggleStatus'])->name('departments.status.toggle');


    /* ======================
    EMPLOYEE TYPES
    ====================== */
    Route::resource('employee-types', EmployeeTypeController::class)->except(['show', 'create']);
    Route::get('employee-types/trash', [EmployeeTypeController::class,'trash'])->name('employee-types.trash');
    Route::post('employee-types/{id}/restore', [EmployeeTypeController::class,'restore'])->name('employee-types.restore');
    Route::post('employee-types/{id}/force',[EmployeeTypeController::class,'force'])->name('employee-types.force');
    Route::patch('employee-types/{employeeType}/status-toggle',[EmployeeTypeController::class, 'toggleStatus'])->name('employee-types.status.toggle');


    /* ======================
    PROJECTS
    ====================== */

    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('projects/create', [ProjectController::class, 'create'])->name('projects.create');

    /* 🔥 TRASH ROUTES MUST COME FIRST */
    Route::get('projects/trash', [ProjectController::class, 'trash'])->name('projects.trash');
    Route::post('projects/{id}/restore', [ProjectController::class, 'restore'])->name('projects.restore');
    Route::delete('projects/{id}/force', [ProjectController::class, 'force'])->name('projects.force');

    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');

    /* ⛔ KEEP THIS ABSOLUTELY LAST */
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::post('projects/{project}/status-toggle',[ProjectController::class, 'toggleStatus'])->name('projects.status.toggle');



    /* PROJECT TYPES */
    Route::resource('project-types', ProjectTypeController::class)->except(['show', 'create']);
    Route::get('project-types/trash', [ProjectTypeController::class, 'trash'])->name('project-types.trash');
    Route::post('project-types/{id}/restore', [ProjectTypeController::class, 'restore'])->name('project-types.restore');
    Route::delete('project-types/{id}/force', [ProjectTypeController::class, 'force'])->name('project-types.force');
    Route::patch('project-types/{types}/status-toggle',[ProjectTypeController::class, 'toggleStatus'])->name('project-types.status.toggle');

    /* PROJECT STATUSES */
    Route::resource('project-statuses', ProjectStatusController::class)->except(['show', 'create']);
    Route::get('project-statuses/trash', [ProjectStatusController::class, 'trash'])->name('project-statuses.trash');
    Route::post('project-statuses/{id}/restore', [ProjectStatusController::class, 'restore'])->name('project-statuses.restore');
    Route::delete('project-statuses/{id}/force', [ProjectStatusController::class, 'force'])->name('project-statuses.force');
    Route::patch('project-statuses/{statuses}/status-toggle',[ProjectStatusController::class, 'toggleStatus'])->name('project-statuses.status.toggle');

    /* VENDOR CATGORIES */
    Route::resource('vendor-category', VendorCategoryController::class)->except(['show', 'create']);
    Route::get('vendor-category/trash', [VendorCategoryController::class, 'trash'])->name('vendor-category.trash');
    Route::post('vendor-category/{id}/restore', [VendorCategoryController::class, 'restore'])->name('vendor-category.restore');
    Route::delete('vendor-category/{id}/force', [VendorCategoryController::class, 'force'])->name('vendor-category.force');
    Route::patch('vendor-category/{statuses}/status-toggle',[VendorCategoryController::class, 'toggleStatus'])->name('vendor-category.status.toggle');

    // Route::get('vendors', [VendorController::class, 'index'])->name('vendors.index');
    // Route::get('vendors/create', [VendorController::class, 'create'])->name('vendors.create');
    // Route::post('vendors/{vendor}/status', [VendorController::class, 'toggleStatus']);



    Route::get('vendors', [VendorController::class, 'index'])->name('vendors.index');
    Route::get('vendors/create', [VendorController::class, 'create'])->name('vendors.create');
    Route::post('vendors', [VendorController::class, 'store'])->name('vendors.store');
    Route::get('vendors/{user}/edit', [VendorController::class, 'edit'])->name('vendors.edit');
    Route::put('vendors/{user}', [VendorController::class, 'update'])->name('vendors.update');
    Route::post('vendors/{user}/status-toggle', [VendorController::class, 'toggleStatus'])->name('vendors.status.toggle');
    Route::delete('vendors/{user}', [VendorController::class, 'destroy'])->name('vendors.destroy');
    Route::get('vendors/trash', [VendorController::class, 'trash'])->name('vendors.trash');
    Route::post('vendors/{id}/restore', [VendorController::class, 'restore'])->name('vendors.restore');
    Route::delete('vendors/{id}/force', [VendorController::class, 'force'])->name('vendors.force');
    Route::get('/vendors/{user}', [VendorController::class, 'show'])->name('vendors.show');

    /* VENDOR CATGORIES */
    Route::resource('inventory-vendor-category', InventoryVendorCategoryController::class)->except(['show', 'create']);
    Route::get('inventory-vendor-category/trash', [InventoryVendorCategoryController::class, 'trash'])->name('inventory-vendor-category.trash');
    Route::post('inventory-vendor-category/{id}/restore', [InventoryVendorCategoryController::class, 'restore'])->name('inventory-vendor-category.restore');
    Route::delete('inventory-vendor-category/{id}/force', [InventoryVendorCategoryController::class, 'force'])->name('inventory-vendor-category.force');
    Route::patch('inventory-vendor-category/{statuses}/status-toggle',[InventoryVendorCategoryController::class, 'toggleStatus'])->name('inventory-vendor-category.status.toggle');

    // Route::get('vendors', [VendorController::class, 'index'])->name('vendors.index');
    // Route::get('vendors/create', [VendorController::class, 'create'])->name('vendors.create');
    // Route::post('vendors/{vendor}/status', [VendorController::class, 'toggleStatus']);



    Route::get('inventory-vendors', [InventoryVendorController::class, 'index'])->name('inventory-vendors.index');
    Route::get('inventory-vendors/create', [InventoryVendorController::class, 'create'])->name('inventory-vendors.create');
    Route::post('inventory-vendors', [InventoryVendorController::class, 'store'])->name('inventory-vendors.store');
    Route::get('inventory-vendors/{user}/edit', [InventoryVendorController::class, 'edit'])->name('inventory-vendors.edit');
    Route::put('inventory-vendors/{user}', [InventoryVendorController::class, 'update'])->name('inventory-vendors.update');
    Route::post('inventory-vendors/{user}/status-toggle', [InventoryVendorController::class, 'toggleStatus'])->name('inventory-vendors.status.toggle');
    Route::delete('inventory-vendors/{user}', [InventoryVendorController::class, 'destroy'])->name('inventory-vendors.destroy');
    Route::get('inventory-vendors/trash', [InventoryVendorController::class, 'trash'])->name('inventory-vendors.trash');
    Route::post('inventory-vendors/{id}/restore', [InventoryVendorController::class, 'restore'])->name('inventory-vendors.restore');
    Route::delete('inventory-vendors/{id}/force', [InventoryVendorController::class, 'force'])->name('inventory-vendors.force');
    Route::get('/inventory-vendors/{user}', [InventoryVendorController::class, 'show'])->name('inventory-vendors.show');

    /* PROJECT TYPES */
    Route::resource('lead-sources', LeadSourceController::class)->except(['show', 'create']);
    Route::get('lead-sources/trash', [LeadSourceController::class, 'trash'])->name('lead-sources.trash');
    Route::post('lead-sources/{id}/restore', [LeadSourceController::class, 'restore'])->name('lead-sources.restore');
    Route::delete('lead-sources/{id}/force', [LeadSourceController::class, 'force'])->name('lead-sources.force');
    Route::patch('lead-sources/{sources}/status-toggle',[LeadSourceController::class, 'toggleStatus'])->name('lead-sources.status.toggle');

    /* PROJECT STATUSES */
    Route::resource('lead-statuses', LeadStatusController::class)->except(['show', 'create']);
    Route::get('lead-statuses/trash', [LeadStatusController::class, 'trash'])->name('lead-statuses.trash');
    Route::post('lead-statuses/{id}/restore', [LeadStatusController::class, 'restore'])->name('lead-statuses.restore');
    Route::delete('lead-statuses/{id}/force', [LeadStatusController::class, 'force'])->name('lead-statuses.force');
    Route::patch('lead-statuses/{statuses}/status-toggle',[LeadStatusController::class, 'toggleStatus'])->name('lead-statuses.status.toggle');


    Route::get('leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('leads/create', [LeadController::class, 'create'])->name('leads.create');
    Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
    Route::get('leads/{lead}/edit', [LeadController::class, 'edit'])->name('leads.edit');
    Route::put('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
    Route::post('leads/{lead}/status-toggle', [LeadController::class, 'toggleStatus'])->name('leads.status.toggle');
    Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->name('leads.destroy');
    Route::get('leads/trash', [LeadController::class, 'trash'])->name('leads.trash');
    Route::post('leads/{id}/restore', [LeadController::class, 'restore'])->name('leads.restore');
    Route::delete('leads/{id}/force', [LeadController::class, 'force'])->name('leads.force');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->name('leads.show');



    /* PROJECT STATUSES */
    Route::resource('task-statuses', TaskStatusController::class)->except(['show', 'create']);
    Route::get('task-statuses/trash', [TaskStatusController::class, 'trash'])->name('task-statuses.trash');
    Route::post('task-statuses/{id}/restore', [TaskStatusController::class, 'restore'])->name('task-statuses.restore');
    Route::delete('task-statuses/{id}/force', [TaskStatusController::class, 'force'])->name('task-statuses.force');
    Route::patch('task-statuses/{statuses}/status-toggle',[TaskStatusController::class, 'toggleStatus'])->name('task-statuses.status.toggle');

    /* PROJECT STATUSES */
    Route::resource('task-priorities', TaskPriorityController::class)->except(['show', 'create']);
    Route::get('task-priorities/trash', [TaskPriorityController::class, 'trash'])->name('task-priorities.trash');
    Route::post('task-priorities/{id}/restore', [TaskPriorityController::class, 'restore'])->name('task-priorities.restore');
    Route::delete('task-priorities/{id}/force', [TaskPriorityController::class, 'force'])->name('task-priorities.force');
    Route::patch('task-priorities/{priorities}/status-toggle',[TaskPriorityController::class, 'toggleStatus'])->name('task-priorities.status.toggle');


    Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('tasks/create', [TaskController::class, 'create'])->name('tasks.create');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::get('tasks/{task}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
    Route::put('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::post('tasks/{task}/status-toggle', [TaskController::class, 'toggleStatus'])->name('tasks.status.toggle');
    Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::get('tasks/trash', [TaskController::class, 'trash'])->name('tasks.trash');
    Route::post('tasks/{id}/restore', [TaskController::class, 'restore'])->name('tasks.restore');
    Route::delete('tasks/{id}/force', [TaskController::class, 'force'])->name('tasks.force');

    // Kanban & Calendar
    Route::get('tasks-kanban', [TaskController::class, 'kanban'])->name('tasks.kanban');
    Route::post('tasks/{task}/update-status', [TaskController::class, 'updateStatus'])->name('tasks.updateStatus');
    Route::get('tasks-calendar', [TaskController::class, 'calendar'])->name('tasks.calendar');
    Route::get('tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');


    Route::resource('inventory-categories', InventoryCategoryController::class)->except(['show', 'create']);
    Route::get('inventory-categories/trash', [InventoryCategoryController::class, 'trash'])->name('inventory-categories.trash');
    Route::post('inventory-categories/{id}/restore', [InventoryCategoryController::class, 'restore'])->name('inventory-categories.restore');
    Route::delete('inventory-categories/{id}/force', [InventoryCategoryController::class, 'force'])->name('inventory-categories.force');
    Route::patch('inventory-categories/{categories}/status-toggle',[InventoryCategoryController::class, 'toggleStatus'])->name('inventory-categories.status.toggle');
    Route::get('inventory-categories/{category}/children',[InventoryCategoryController::class, 'children'])->name('inventory-categories.children');


    Route::resource('inventory-units', InventoryUnitController::class)->except(['show', 'create']);
    Route::get('inventory-units/trash', [InventoryUnitController::class, 'trash'])->name('inventory-units.trash');
    Route::post('inventory-units/{id}/restore', [InventoryUnitController::class, 'restore'])->name('inventory-units.restore');
    Route::delete('inventory-units/{id}/force', [InventoryUnitController::class, 'force'])->name('inventory-units.force');
    Route::patch('inventory-units/{units}/status-toggle',[InventoryUnitController::class, 'toggleStatus'])->name('inventory-units.status.toggle');

    Route::resource('inventory-brands', InventoryBrandController::class)->except(['show', 'create']);
    Route::get('inventory-brands/trash', [InventoryBrandController::class, 'trash'])->name('inventory-brands.trash');
    Route::post('inventory-brands/{id}/restore', [InventoryBrandController::class, 'restore'])->name('inventory-brands.restore');
    Route::delete('inventory-brands/{id}/force', [InventoryBrandController::class, 'force'])->name('inventory-brands.force');
    Route::patch('inventory-brands/{brands}/status-toggle',[InventoryBrandController::class, 'toggleStatus'])->name('inventory-brands.status.toggle');


    Route::get('inventory-items', [InventoryItemController::class, 'index'])->name('inventory-items.index');
    Route::get('inventory-items/create', [InventoryItemController::class, 'create'])->name('inventory-items.create');
    Route::post('inventory-items', [InventoryItemController::class, 'store'])->name('inventory-items.store');
    Route::get('inventory-items/{inventoryItem}/edit', [InventoryItemController::class, 'edit'])->name('inventory-items.edit');
    Route::put('inventory-items/{inventoryItem}', [InventoryItemController::class, 'update'])->name('inventory-items.update');
    Route::post('inventory-items/{inventoryItem}/status-toggle', [InventoryItemController::class, 'toggleStatus'])->name('inventory-items.status.toggle');
    Route::delete('inventory-items/{inventoryItem}', [InventoryItemController::class, 'destroy'])->name('inventory-items.destroy');
    Route::get('inventory-items/trash', [InventoryItemController::class, 'trash'])->name('inventory-items.trash');
    Route::post('inventory-items/{id}/restore', [InventoryItemController::class, 'restore'])->name('inventory-items.restore');
    Route::delete('inventory-items/{id}/force', [InventoryItemController::class, 'force'])->name('inventory-items.force');
    Route::get('inventory/get-sub-categories',[InventoryItemController::class, 'getSubCategories'])->name('inventory.get-sub-categories');
    Route::get('/inventory-items/{inventoryItem}', [InventoryItemController::class, 'show'])->name('inventory-items.show');
    
    Route::resource('invoices', InvoiceController::class);
    Route::get('invoices/{invoice}/edit', [InvoiceController::class,'edit'])->name('invoices.edit');
    Route::put('invoices/{invoice}', [InvoiceController::class,'update'])->name('invoices.update');
    Route::post('invoices/{invoice}/cancel',[InvoiceController::class, 'cancel'])->name('invoices.cancel');
    Route::get('invoices/{invoice}/pdf',[InvoiceController::class, 'pdf'])->name('invoices.pdf');

    //Route::post('credit-notes', [CreditNoteController::class, 'store'])->name('credit-notes.store');
    Route::post('credit-notes/store', [CreditNoteController::class, 'store'])->name('credit-notes.store');
    Route::get('credit-notes/create/{invoice}',[CreditNoteController::class, 'create'])->name('credit-notes.create');


    // // Show form to create a new credit note for an invoice
    // Route::get('invoices/{invoice}/credit-notes/create', [CreditNoteController::class, 'create'])->name('credit-notes.create');
    // // Store new credit note
    // Route::post('credit-notes', [CreditNoteController::class, 'store'])->name('credit-notes.store');
    // Edit existing credit note
    Route::get('credit-notes/{creditNote}/edit', [CreditNoteController::class, 'edit'])->name('credit-notes.edit');
    // Update credit note
    Route::put('credit-notes/{creditNote}', [CreditNoteController::class, 'update'])->name('credit-notes.update');
    // Cancel credit note
    Route::post('credit-notes/{creditNote}/cancel', [CreditNoteController::class, 'cancel'])->name('credit-notes.cancel');

    Route::get('credit-notes/{credit_note}/pdf', [CreditNoteController::class, 'downloadPdf'])->name('credit-notes.pdf');
    Route::post('credit-notes/{creditNote}/reversal', [CreditNoteController::class, 'reversal'])->name('credit-notes.reversal');



    Route::post('invoices/{invoice}/payment',[PaymentController::class,'store'])->name('invoices.payment');
    Route::get('reports',[ReportController::class,'index'])->name('reports');


    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');

    Route::get('reports/gstr1', [Gstr1Controller::class, 'report'])->name('reports.gstr1');


    Route::get('invoices/{invoice}/ledger',[InvoiceController::class, 'ledger'])->name('invoices.ledger');

    Route::get('payments/{payment}/receipt',[PaymentController::class, 'downloadReceipt'])->name('payments.receipt');

    Route::get('clients/{client}/ledger',[ClientLedgerController::class, 'index'])->name('clients.ledger');
    // web.php or admin.php routes file
    Route::post('invoices/{invoice}/finalize', [InvoiceController::class, 'finalize'])->name('invoices.finalize');

    Route::resource('purchase-orders', PurchaseOrderController::class);
    Route::post('purchase-orders/{id}/submit', [PurchaseOrderController::class, 'submitForApproval'])->name('purchase-orders.submit');
    Route::get('get-vendor-items/{vendor}',[PurchaseOrderController::class, 'getVendorItems']);

     Route::get('get-vendor-items/{vendor}',[PurchaseOrderController::class, 'getVendorItems'])->name('get.vendor.items');

    Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
    Route::post('purchase-orders/store', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');

    Route::get('purchase-receipts/create', [GoodsReceiptController::class, 'create'])->name('purchase-receipts.create');
    Route::post('purchase-receipts/store', [GoodsReceiptController::class, 'store'])->name('purchase-receipts.store');
    Route::resource('purchase-receipts', GoodsReceiptController::class)->only(['index', 'show']);

    Route::resource('expenses', ExpenseController::class);

    Route::resource('expense-categories', ExpenseCategoryController::class)->except(['show', 'create']);
    Route::get('expense-categories/trash', [ExpenseCategoryController::class, 'trash'])->name('expense-categories.trash');
    Route::post('expense-categories/{id}/restore', [ExpenseCategoryController::class, 'restore'])->name('expense-categories.restore');
    Route::delete('expense-categories/{id}/force', [ExpenseCategoryController::class, 'force'])->name('expense-categories.force');
    Route::patch('expense-categories/{brands}/status-toggle',[ExpenseCategoryController::class, 'toggleStatus'])->name('expense-categories.status.toggle');

    Route::get('reports/financial-summary', fn () => redirect()->route('admin.dashboard', request()->query() + ['classic' => 1]))->name('reports.financial.summary');   // merged into the ledger-based report (Phase 8 report clean-up)
    Route::get('reports/monthly-profit', [FinancialReportController::class, 'monthlyProfit'])->name('reports.monthly_profit');
    Route::get('reports/expense-by-category', [FinancialReportController::class, 'expenseByCategory'])->name('reports.expense_category');
    Route::get('reports/tax-summary', fn () => redirect()->route('admin.gst-summary.index', request()->query() + []))->name('reports.tax_summary');   // merged into the ledger-based report (Phase 8 report clean-up)
    Route::get('reports/outstanding', fn () => redirect()->route('admin.collections.index', request()->query() + []))->name('reports.outstanding');   // merged into the ledger-based report (Phase 8 report clean-up)
    Route::get('reports/cashflow', fn () => redirect()->route('admin.bank-book.index', request()->query() + []))->name('reports.cashflow');   // merged into the ledger-based report (Phase 8 report clean-up)
    Route::get('reports/balance-sheet', fn () => redirect()->route('admin.financials.balance-sheet', request()->query() + []))->name('reports.balance.sheet');   // merged into the ledger-based report (Phase 8 report clean-up)


    Route::get('reports/profit-loss', fn () => redirect()->route('admin.financials.profit-loss', request()->query() + []))->name('reports.profit.loss');   // merged into the ledger-based report (Phase 8 report clean-up)
    Route::get('reports/revenue-chart', fn () => redirect()->route('admin.reports.year_comparison', request()->query() + []))->name('reports.revenue.chart');   // merged into the ledger-based report (Phase 8 report clean-up)
    Route::get('reports/profit-product',[AnalyticsController::class,'profitByProduct'])->name('reports.profit.product');
    Route::get('reports/profit-client',[AnalyticsController::class,'profitByClient'])->name('reports.profit.client');
    Route::get('reports/gst-wise',[AnalyticsController::class,'gstWiseRevenue'])->name('reports.gst.wise');
    Route::get('reports/profit-loss-export',[AnalyticsController::class,'exportProfitLoss'])->name('reports.profit.loss.export');
    Route::get('reports/year-comparison',[AnalyticsController::class,'yearlyComparison'])->name('reports.year_comparison');
    Route::get('reports/inventory-valuation',[AnalyticsController::class,'inventoryValuation'])->name('reports.inventory.valuation');
    Route::get('reports/aging-report', fn () => redirect()->route('admin.collections.index', request()->query() + []))->name('reports.aging_report');   // merged into the ledger-based report (Phase 8 report clean-up)
    Route::get('reports/inventory/movement/{id}', [AnalyticsController::class, 'movementReport'])->name('reports.inventory.movement');

    Route::get('reports/stock-aging',[AnalyticsController::class,'stockAging'])->name('reports.stock.aging');
    Route::get('reports/low-stock',[AnalyticsController::class,'lowStock'])->name('reports.low.stock');
    Route::get('reports/daily-closing',[AnalyticsController::class,'dailyClosing'])->name('reports.daily.closing');
    Route::get('reports/dead-stock',[AnalyticsController::class,'deadStock'])->name('reports.dead.stock');

    /* ================= C&W OS - Phase 0 foundation ================= */
    // Organisation: companies -> branches (GSTIN) -> warehouses / sites
    Route::controller(\App\Http\Controllers\Admin\OrganisationController::class)->group(function () {
        Route::get('organisation', 'index')->name('companies.index');
        Route::post('companies', 'storeCompany')->name('companies.store');
        Route::put('companies/{company}', 'updateCompany')->name('companies.update');
        Route::delete('companies/{company}', 'destroyCompany')->name('companies.destroy');
        Route::post('branches', 'storeBranch')->name('branches.store');
        Route::put('branches/{branch}', 'updateBranch')->name('branches.update');
        Route::delete('branches/{branch}', 'destroyBranch')->name('branches.destroy');
        Route::post('warehouses', 'storeWarehouse')->name('warehouses.store');
        Route::put('warehouses/{warehouse}', 'updateWarehouse')->name('warehouses.update');
        Route::delete('warehouses/{warehouse}', 'destroyWarehouse')->name('warehouses.destroy');
    });

    // Cost codes & WBS templates
    Route::controller(\App\Http\Controllers\Admin\CostingController::class)->group(function () {
        Route::get('cost-codes', 'index')->name('cost-codes.index');
        Route::post('cost-codes', 'storeCode')->name('cost-codes.store');
        Route::put('cost-codes/{costCode}', 'updateCode')->name('cost-codes.update');
        Route::delete('cost-codes/{costCode}', 'destroyCode')->name('cost-codes.destroy');
        Route::post('wbs-templates', 'storeTemplate')->name('wbs-templates.store');
        Route::put('wbs-templates/{wbsTemplate}', 'updateTemplate')->name('wbs-templates.update');
        Route::delete('wbs-templates/{wbsTemplate}', 'destroyTemplate')->name('wbs-templates.destroy');
    });

    // Project WBS & budgets
    Route::controller(\App\Http\Controllers\Admin\ProjectWbsController::class)->group(function () {
        Route::post('projects/{project}/wbs/apply-template', 'applyTemplate')->name('project-wbs.apply');
        Route::post('projects/{project}/wbs', 'store')->name('project-wbs.store');
        Route::post('projects/{project}/wbs/budgets', 'budgets')->name('project-wbs.budgets');
        Route::get('projects/{project}/wbs-options', 'options')->name('project-wbs.options');
        Route::put('project-wbs/{projectWb}', 'update')->name('project-wbs.update');
        Route::delete('project-wbs/{projectWb}', 'destroy')->name('project-wbs.destroy');
    });

    // Users & access roles
    Route::controller(\App\Http\Controllers\Admin\UserRoleController::class)->group(function () {
        Route::get('users', 'users')->name('users.index');
        Route::post('users', 'storeUser')->name('users.store');
        Route::put('users/{user}', 'updateUser')->name('users.update');
        Route::get('roles', 'roles')->name('roles.index');
        Route::post('roles', 'storeRole')->name('roles.store');
        Route::put('roles/{role}', 'updateRole')->name('roles.update');
        Route::delete('roles/{role}', 'destroyRole')->name('roles.destroy');
    });

    // Approvals inbox + rules
    Route::controller(\App\Http\Controllers\Admin\ApprovalController::class)->group(function () {
        Route::get('approvals', 'index')->name('approvals.index');
        Route::get('approvals/{approval}', 'show')->name('approvals.show');
        Route::post('approvals/{approval}/decide', 'decide')->middleware('throttle:30,1')->name('approvals.decide');
        Route::post('approvals/{approval}/cancel', 'cancel')->name('approvals.cancel');
        Route::get('approval-rules', 'rules')->name('approval-rules.index');
        Route::post('approval-rules', 'storeRule')->name('approval-rules.store');
        Route::put('approval-rules/{approvalRule}', 'updateRule')->name('approval-rules.update');
        Route::delete('approval-rules/{approvalRule}', 'destroyRule')->name('approval-rules.destroy');
    });

    // Audit log, notifications, company switcher
    Route::controller(\App\Http\Controllers\Admin\SystemController::class)->group(function () {
        Route::get('audit-log', 'audit')->name('audit-log.index');
        Route::get('notifications', 'notifications')->name('notifications.index');
        Route::get('notifications/{id}/open', 'openNotification')->name('notifications.open');
        Route::post('notifications/read-all', 'readAll')->name('notifications.read-all');
        Route::post('company/switch', 'switchCompany')->name('company.switch');
    });

    Route::post('expenses/{expense}/submit-approval', [ExpenseController::class, 'submitApproval'])->name('expenses.submit-approval');

    /* ================= C&W OS - Phase 1 pre-sales ================= */
    // Contacts / decision makers + client sites
    Route::controller(\App\Http\Controllers\Admin\ContactController::class)->group(function () {
        Route::post('clients/{client}/contacts', 'storeForClient')->name('client-contacts.store');
        Route::post('leads/{lead}/contacts', 'storeForLead')->name('lead-contacts.store');
        Route::put('contacts/{contact}', 'update')->name('contacts.update');
        Route::delete('contacts/{contact}', 'destroy')->name('contacts.destroy');
        Route::post('clients/{client}/sites', 'storeSite')->name('client-sites.store');
        Route::put('client-sites/{site}', 'updateSite')->name('client-sites.update');
        Route::delete('client-sites/{site}', 'destroySite')->name('client-sites.destroy');
    });

    // Tenders
    Route::controller(\App\Http\Controllers\Admin\TenderController::class)->group(function () {
        Route::post('tenders/{tender}/decide', 'decide')->name('tenders.decide');
        Route::post('tenders/{tender}/result', 'result')->name('tenders.result');
        Route::post('tenders/{tender}/documents', 'upload')->name('tenders.documents.upload');
        Route::get('tender-documents/{document}', 'download')->name('tenders.documents.download');
        Route::delete('tender-documents/{document}', 'deleteDocument')->name('tenders.documents.delete');
    });
    Route::resource('tenders', \App\Http\Controllers\Admin\TenderController::class);

    // Rate library
    Route::get('rates/search', [\App\Http\Controllers\Admin\RateLibraryController::class, 'search'])->name('rates.search');
    Route::post('rates/{rate}/rates', [\App\Http\Controllers\Admin\RateLibraryController::class, 'addRate'])->name('rates.add-rate');
    Route::resource('rates', \App\Http\Controllers\Admin\RateLibraryController::class)->except(['create', 'edit']);

    // Estimates & BOQ
    Route::controller(\App\Http\Controllers\Admin\EstimateController::class)->group(function () {
        Route::post('estimates/{estimate}/items', 'saveItems')->name('estimates.save-items');
        Route::post('estimates/{estimate}/revise', 'revise')->name('estimates.revise');
        Route::post('estimates/{estimate}/submit', 'submit')->name('estimates.submit');
        Route::get('estimates/{estimate}/compare', 'compare')->name('estimates.compare');
    });
    Route::resource('estimates', \App\Http\Controllers\Admin\EstimateController::class)->except(['edit']);

    // Quotations
    Route::get('quotations/{quotation}/pdf', [\App\Http\Controllers\Admin\QuotationController::class, 'pdf'])->name('quotations.pdf');
    Route::post('quotations/{quotation}/status', [\App\Http\Controllers\Admin\QuotationController::class, 'status'])->name('quotations.status');
    Route::resource('quotations', \App\Http\Controllers\Admin\QuotationController::class);

    Route::get('reports/lead-sources', [\App\Http\Controllers\Admin\LeadSourceReportController::class, 'index'])->name('reports.lead_sources');
    Route::controller(\App\Http\Controllers\Admin\RegisterReportController::class)->group(function () {   // Phase 8 report clean-up: registers and partner reports
        Route::get('reports/sales-register', 'sales')->name('reports.sales_register');
        Route::get('reports/purchase-register', 'purchases')->name('reports.purchase_register');
        Route::get('reports/supplier-performance', 'suppliers')->name('reports.supplier_performance');
        Route::get('reports/contractor-statement', 'contractors')->name('reports.contractor_statement');
    });

    /* ================= C&W OS - Phase 2 contract to project ================= */
    Route::controller(\App\Http\Controllers\Admin\ContractController::class)->group(function () {
        Route::post('contracts/{contract}/activate', 'activate')->name('contracts.activate');
        Route::post('contracts/{contract}/status', 'status')->name('contracts.status');
        Route::post('contracts/{contract}/documents', 'upload')->name('contracts.documents.upload');
        Route::get('contract-documents/{document}', 'download')->name('contracts.documents.download');
        Route::delete('contract-documents/{document}', 'deleteDocument')->name('contracts.documents.delete');
        Route::post('contracts/{contract}/milestones', 'storeMilestone')->name('billing-milestones.store');
        Route::put('billing-milestones/{milestone}', 'updateMilestone')->name('billing-milestones.update');
        Route::delete('billing-milestones/{milestone}', 'destroyMilestone')->name('billing-milestones.destroy');
    });
    Route::resource('contracts', \App\Http\Controllers\Admin\ContractController::class);

    Route::post('variations/{variation}/submit', [\App\Http\Controllers\Admin\VariationController::class, 'submit'])->name('variations.submit');
    Route::post('variations/{variation}/withdraw', [\App\Http\Controllers\Admin\VariationController::class, 'withdraw'])->name('variations.withdraw');
    Route::resource('variations', \App\Http\Controllers\Admin\VariationController::class);

    /* ================= C&W OS - Phase 3 procurement & inventory ================= */
    Route::controller(\App\Http\Controllers\Admin\IndentController::class)->group(function () {
        Route::post('indents/{indent}/submit', 'submit')->name('indents.submit');
        Route::post('indents/{indent}/status', 'status')->name('indents.status');
        Route::get('indents/plan/{project}', 'plan')->name('indents.plan');
    });
    Route::resource('indents', \App\Http\Controllers\Admin\IndentController::class);

    Route::controller(\App\Http\Controllers\Admin\RfqController::class)->group(function () {
        Route::get('rfqs', 'index')->name('rfqs.index');
        Route::get('rfqs/create', 'create')->name('rfqs.create');
        Route::post('rfqs', 'store')->name('rfqs.store');
        Route::get('rfqs/{rfq}', 'show')->name('rfqs.show');
        Route::post('rfq-vendors/{rfqVendor}/quote', 'quote')->name('rfqs.quote');
        Route::post('rfqs/{rfq}/vendors', 'addVendor')->name('rfqs.add-vendor');
        Route::post('rfqs/{rfq}/sent', 'markSent')->name('rfqs.sent');
        Route::post('rfqs/{rfq}/award', 'award')->name('rfqs.award');
        Route::post('rfqs/{rfq}/cancel', 'cancel')->name('rfqs.cancel');
    });

    Route::controller(\App\Http\Controllers\Admin\StockController::class)->prefix('stock')->name('stock.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('item/{item}', 'ledger')->name('ledger');
        Route::get('movements', 'movements')->name('movements');
        Route::get('movements/create', 'create')->name('create');
        Route::post('movements', 'store')->name('store');
        Route::get('movements/{movement}', 'movement')->name('movement');
        Route::get('project/{project}', 'project')->name('project');
    });

    Route::controller(\App\Http\Controllers\Admin\PayablesController::class)->group(function () {
        Route::get('vendor-bills', 'bills')->name('vendor-bills.index');
        Route::get('vendor-bills/create', 'createBill')->name('vendor-bills.create');
        Route::post('vendor-bills', 'storeBill')->name('vendor-bills.store');
        Route::get('vendor-bills/{bill}', 'bill')->name('vendor-bills.show');
        Route::get('vendor-bills/{bill}/edit', 'editBill')->name('vendor-bills.edit');
        Route::put('vendor-bills/{bill}', 'updateBill')->name('vendor-bills.update');
        Route::post('vendor-bills/{bill}/submit', 'submitBill')->name('vendor-bills.submit');
        Route::post('vendor-bills/{bill}/cancel', 'cancelBill')->name('vendor-bills.cancel');
        Route::get('vendor-payments', 'payments')->name('vendor-payments.index');
        Route::get('vendor-payments/create', 'createPayment')->name('vendor-payments.create');
        Route::post('vendor-payments', 'storePayment')->name('vendor-payments.store');
        Route::get('vendor-payments/{payment}', 'payment')->name('vendor-payments.show');
        Route::get('payables/vendor/{vendor}', 'vendor')->name('payables.vendor');
        Route::post('inventory-vendors/{vendor}/profile', 'updateVendorProfile')->name('inventory-vendors.profile');
    });

    /* ================= C&W OS - Phase 4 site execution ================= */
    Route::controller(\App\Http\Controllers\Admin\SubcontractController::class)->group(function () {
        Route::post('work-orders/{workOrder}/submit', 'submit')->name('work-orders.submit');
        Route::post('work-orders/{workOrder}/status', 'status')->name('work-orders.status');
        Route::get('work-orders/{workOrder}/ra-bills/create', 'createRa')->name('ra-bills.create');
        Route::post('work-orders/{workOrder}/ra-bills', 'storeRa')->name('ra-bills.store');
        Route::get('ra-bills/{raBill}', 'showRa')->name('ra-bills.show');
        Route::post('ra-bills/{raBill}/advance', 'advanceRa')->name('ra-bills.advance');
        Route::post('ra-bills/{raBill}/reject', 'rejectRa')->name('ra-bills.reject');
        Route::post('ra-bills/{raBill}/pay', 'payRa')->name('ra-bills.pay');
    });
    Route::resource('work-orders', \App\Http\Controllers\Admin\SubcontractController::class)->except(['destroy']);
    /* ================= C&W OS - Phase 7A control tower, assets, after-sales, manufacturing ================= */
    Route::get('morning', [\App\Http\Controllers\Admin\ControlTowerController::class, 'morning'])->name('control-tower.morning');
    Route::get('control-tower', [\App\Http\Controllers\Admin\ControlTowerController::class, 'tower'])->name('control-tower.index');
    Route::controller(\App\Http\Controllers\Admin\AssetController::class)->group(function () {
        Route::get('assets', 'index')->name('assets.index');
        Route::post('assets', 'store')->name('assets.store');
        Route::post('assets/depreciation', 'depreciation')->name('assets.depreciation');
        Route::get('assets/{asset}', 'show')->name('assets.show');
        Route::post('assets/{asset}/move', 'move')->name('assets.move');
        Route::post('assets/{asset}/log', 'maintain')->name('assets.log');
        Route::post('assets/{asset}/dispose', 'dispose')->name('assets.dispose');
    });
    Route::controller(\App\Http\Controllers\Admin\ServiceDeskController::class)->group(function () {
        Route::get('service', 'index')->name('service.index');
        Route::post('service', 'store')->name('service.store');
        Route::get('service/warranties', 'warranties')->name('service.warranties');
        Route::post('service/amc', 'storeAmc')->name('service.amc.store');
        Route::get('service/{ticket}', 'show')->name('service.show');
        Route::post('service/{ticket}/assign', 'assign')->name('service.assign');
        Route::post('service/{ticket}/visit', 'visit')->name('service.visit');
        Route::post('service/{ticket}/charge', 'charge')->name('service.charge');
        Route::post('service/{ticket}/close', 'close')->name('service.close');
    });
    Route::controller(\App\Http\Controllers\Admin\ManufacturingController::class)->group(function () {
        Route::get('boms', 'boms')->name('boms.index');
        Route::get('boms/create', 'bomForm')->name('boms.create');
        Route::post('boms', 'saveBom')->name('boms.store');
        Route::get('boms/{bom}/edit', 'bomForm')->name('boms.edit');
        Route::put('boms/{bom}', 'saveBom')->name('boms.update');
        Route::get('production', 'production')->name('production.index');
        Route::post('production', 'storeOrder')->name('production.store');
        Route::post('production/indent', 'indent')->name('production.indent');
        Route::get('production/{production}', 'show')->name('production.show');
        Route::post('production/{production}/issue', 'issue')->name('production.issue');
        Route::post('production/{production}/qc', 'qc')->name('production.qc');
        Route::post('production/{production}/dispatch', 'dispatch')->name('production.dispatch');
        Route::post('production/{production}/cancel', 'cancel')->name('production.cancel');
        Route::post('job-cards/{card}', 'job')->name('production.job');
    });
    /* ================= C&W OS - Phase 6 people: HR, payroll, incentives ================= */
    Route::controller(\App\Http\Controllers\Admin\HrController::class)->group(function () {
        Route::get('hr', 'dashboard')->name('hr.dashboard');
        Route::get('hr/employees', 'employees')->name('hr.employees');
        Route::post('hr/employees', 'storeEmployee')->name('hr.store');
        Route::get('hr/employees/{staff}', 'employee')->name('hr.employee');
        Route::put('hr/employees/{staff}', 'updateEmployee')->name('hr.update');
        Route::post('hr/employees/{staff}/salary', 'storeStructure')->name('hr.structure');
        Route::get('hr/leave', 'leave')->name('hr.leave');
        Route::post('hr/leave', 'storeLeave')->name('hr.leave.store');
        Route::post('hr/leave/{leave}/decide', 'decideLeave')->name('hr.leave.decide');
        Route::post('hr/holidays', 'storeHoliday')->name('hr.holidays.store');
        Route::delete('hr/holidays/{holiday}', 'destroyHoliday')->name('hr.holidays.destroy');
        Route::get('hr/attendance', 'attendance')->name('hr.attendance');
        Route::post('hr/attendance', 'mark')->name('hr.attendance.mark');
    });
    Route::controller(\App\Http\Controllers\Admin\PayrollController::class)->group(function () {
        Route::get('payroll', 'index')->name('payroll.index');
        Route::post('payroll', 'prepare')->name('payroll.store');
        Route::get('payroll/statutory', 'statutory')->name('payroll.statutory');
        Route::post('payroll/statutory', 'storeStatutory')->name('payroll.statutory.store');
        Route::get('payroll/claims', 'claims')->name('payroll.claims');
        Route::post('payroll/advances/{advance}/decide', 'decideAdvance')->name('payroll.advances.decide');
        Route::post('payroll/advances/{advance}/pay', 'payAdvance')->name('payroll.advances.pay');
        Route::post('payroll/claims/{claim}/decide', 'decideClaim')->name('payroll.claims.decide');
        Route::get('payroll/claims/{claim}/receipt', 'claimReceipt')->name('payroll.claims.receipt');
        Route::get('payroll/payslips/{payslip}', 'payslip')->name('payroll.payslip');
        Route::put('payroll/payslips/{payslip}', 'updateSlip')->name('payroll.slip.update');
        Route::get('payroll/{payroll}', 'show')->name('payroll.show');
        Route::post('payroll/{payroll}/recompute', 'recompute')->name('payroll.recompute');
        Route::post('payroll/{payroll}/approve', 'approve')->name('payroll.approve');
        Route::post('payroll/{payroll}/pay', 'pay')->name('payroll.pay');
    });
    Route::controller(\App\Http\Controllers\Admin\IncentiveController::class)->group(function () {
        Route::get('incentives', 'index')->name('incentives.index');
        Route::post('incentives/plans/{plan}/calculate', 'calculate')->name('incentives.calculate');
        Route::put('incentives/plans/{plan}', 'updatePlan')->name('incentives.plan.update');
        Route::get('incentives/awards/{award}', 'show')->name('incentives.show');
        Route::post('incentives/awards/{award}/decide', 'decide')->name('incentives.decide');
    });
    /* ================= C&W OS - Phase 5 commercial & finance ================= */
    Route::post('work-orders/{workOrder}/pay-advance', [\App\Http\Controllers\Admin\SubcontractController::class, 'payAdvance'])->name('work-orders.pay-advance');
    Route::controller(\App\Http\Controllers\Admin\ClientBillingController::class)->group(function () {
        Route::get('client-ra-bills', 'index')->name('client-ra-bills.index');
        Route::get('contracts/{contract}/client-ra-bills/create', 'create')->name('client-ra-bills.create');
        Route::post('contracts/{contract}/client-ra-bills', 'store')->name('client-ra-bills.store');
        Route::get('client-ra-bills/{clientRaBill}', 'show')->name('client-ra-bills.show');
        Route::get('client-ra-bills/{clientRaBill}/edit', 'edit')->name('client-ra-bills.edit');
        Route::put('client-ra-bills/{clientRaBill}', 'update')->name('client-ra-bills.update');
        Route::post('client-ra-bills/{clientRaBill}/submit', 'submit')->name('client-ra-bills.submit');
        Route::post('client-ra-bills/{clientRaBill}/certify', 'certify')->name('client-ra-bills.certify');
        Route::post('client-ra-bills/{clientRaBill}/invoice', 'invoice')->name('client-ra-bills.invoice');
        Route::post('client-ra-bills/{clientRaBill}/cancel', 'cancel')->name('client-ra-bills.cancel');
        Route::post('contracts/{contract}/release-retention', 'releaseRetention')->name('client-ra-bills.release-retention');
        Route::get('collections', 'collections')->name('collections.index');
        Route::post('service-invoices/{serviceInvoice}/receipts', 'receive')->name('collections.receive');
    });
    Route::controller(\App\Http\Controllers\Admin\AccountingController::class)->group(function () {
        Route::get('accounts/chart', 'chart')->name('chart-of-accounts.index');
        Route::post('accounts/chart', 'storeAccount')->name('chart-of-accounts.store');
        Route::put('accounts/chart/{account}', 'updateAccount')->name('chart-of-accounts.update');
        Route::get('accounts/ledger', 'ledger')->name('ledger.index');
        Route::get('accounts/day-book', 'daybook')->name('journals.index');
        Route::get('accounts/journals/create', 'createJournal')->name('journals.create');
        Route::post('accounts/journals', 'storeJournal')->name('journals.store');
        Route::get('accounts/journals/{journal}', 'showEntry')->name('journals.show');
        Route::delete('accounts/journals/{journal}', 'destroyJournal')->name('journals.destroy');
        Route::get('accounts/trial-balance', 'trialBalance')->name('financials.trial-balance');
        Route::get('accounts/profit-loss', 'profitLoss')->name('financials.profit-loss');
        Route::get('accounts/balance-sheet', 'balanceSheet')->name('financials.balance-sheet');
        Route::get('accounts/bank-book', 'bankBook')->name('bank-book.index');
        Route::post('accounts/bank-book/reconcile', 'reconcile')->name('bank-book.reconcile');
        Route::post('accounts/lock', 'lock')->name('books-lock.update');
    });
    Route::controller(\App\Http\Controllers\Admin\FinanceControlController::class)->group(function () {
        Route::get('project-pl', 'portfolio')->name('project-pl.index');
        Route::get('project-pl/{project}', 'project')->name('project-pl.show');
        Route::get('cash-flow', 'cashFlow')->name('cash-flow.index');
    });
    Route::controller(\App\Http\Controllers\Admin\TaxController::class)->group(function () {
        Route::get('tax/tds', 'tds')->name('tds.index');
        Route::post('tax/tds/challans', 'storeChallan')->name('tds.challan');
        Route::post('tax/tds/certificate/{payment}', 'certificate')->name('tds.certificate');
        Route::get('tax/gst-summary', 'gst')->name('gst-summary.index');
        Route::get('tax/e-invoice', 'einvoice')->name('e-invoice.index');
        Route::get('tax/e-invoice/{kind}/{id}/json', 'einvoiceJson')->name('e-invoice.json');
        Route::post('tax/e-invoice/{kind}/{id}/irn', 'recordIrn')->name('e-invoice.irn');
    });
    Route::controller(\App\Http\Controllers\Admin\DesignController::class)->group(function () {
        Route::get('drawings', 'drawings')->name('drawings.index');
        Route::post('drawings', 'storeDrawing')->name('drawings.store');
        Route::post('drawings/{drawing}/revisions', 'storeRevision')->name('drawings.revise');
        Route::post('drawing-revisions/{revision}/review', 'reviewRevision')->name('drawings.review');
        Route::get('drawing-revisions/{revision}/download', 'downloadRevision')->name('drawings.download');
        Route::get('rfis', 'rfis')->name('rfis.index');
        Route::post('rfis', 'storeRfi')->name('rfis.store');
        Route::post('rfis/{rfi}', 'updateRfi')->name('rfis.update');
        Route::get('material-approvals', 'materials')->name('material-approvals.index');
        Route::post('material-approvals', 'storeMaterial')->name('material-approvals.store');
        Route::post('material-approvals/{material}/advance', 'advanceMaterial')->name('material-approvals.advance');
    });

    Route::controller(\App\Http\Controllers\Admin\RetailController::class)->prefix('retail')->name('retail.')->group(function () {
        Route::get('/', 'dashboard')->name('index');
        Route::get('walk-ins', 'walkIns')->name('walk-ins');
        Route::post('walk-ins', 'storeWalkIn')->name('walk-ins.store');
        Route::post('walk-ins/{walkIn}', 'updateWalkIn')->name('walk-ins.update');
        Route::get('pos/{order?}', 'pos')->name('pos');
        Route::get('orders', 'orders')->name('orders');
        Route::post('orders', 'saveOrder')->name('orders.store');
        Route::post('orders/{order}/update', 'saveOrder')->name('orders.update');
        Route::get('orders/{order}', 'show')->name('orders.show');
        Route::post('orders/{order}/confirm', 'confirm')->name('orders.confirm');
        Route::post('orders/{order}/dispatch', 'dispatch')->name('orders.dispatch');
        Route::post('orders/{order}/progress', 'progress')->name('orders.progress');
        Route::post('orders/{order}/pay', 'pay')->name('orders.pay');
        Route::post('orders/{order}/return', 'return')->name('orders.return');
        Route::get('orders/{order}/invoice', 'invoice')->name('orders.invoice');
    });
    Route::controller(\App\Http\Controllers\Admin\PartnerController::class)->group(function () {
        Route::get('partners', 'index')->name('partners.index');
        Route::post('partners', 'store')->name('partners.store');
        Route::post('partners/{partner}', 'update')->name('partners.update');
        Route::post('partners/{partner}/payout', 'payout')->name('partners.payout');
        Route::post('partner-schemes', 'storeScheme')->name('partners.schemes.store');
        Route::post('partner-requests/{req}', 'handleRequest')->name('partners.requests.handle');
        Route::get('api-tokens', 'tokens')->name('api-tokens.index');
        Route::post('api-tokens', 'issueToken')->name('api-tokens.store');
        Route::post('api-tokens/{token}/revoke', 'revokeToken')->name('api-tokens.revoke');
    });

    /* ================= C&W OS - Phase 9: public website content & careers ================= */
    Route::prefix('website')->name('website.')->controller(\App\Http\Controllers\Admin\WebsiteController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('site-details', 'settings')->name('settings');
        Route::put('site-details', 'saveSettings')->name('settings.update');
        Route::get('{entry}/edit', 'edit')->name('edit');
        Route::put('{entry}', 'update')->name('update');
        Route::delete('{entry}', 'destroy')->name('destroy');
    });
    Route::prefix('careers')->name('careers.')->controller(\App\Http\Controllers\Admin\CareerController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('applications', 'applications')->name('applications');
        Route::put('applications/{application}', 'updateApplication')->name('applications.update');
        Route::get('applications/{application}/cv', 'resume')->name('applications.resume');
        Route::get('{job}/edit', 'edit')->name('edit');
        Route::put('{job}', 'update')->name('update');
        Route::delete('{job}', 'destroy')->name('destroy');
    });

    Route::post('projects/{project}/rag', [ProjectController::class, 'updateRag'])->name('projects.rag');
    Route::post('projects/{project}/master', [ProjectController::class, 'updateMaster'])->name('projects.master');


    

});

Route::post('/admin/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect('/login');
})->name('admin.logout');

// Tax data: admins only (these were previously reachable without logging in).
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/gstr1', [Gstr1Controller::class, 'index']);                          // JSON view
    Route::get('/gstr1/export', [Gstr1Controller::class, 'export'])->name('gstr1.export'); // Excel export
});


require __DIR__.'/auth.php';
