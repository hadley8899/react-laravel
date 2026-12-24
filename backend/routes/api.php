<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyUserManagementController;
use App\Http\Controllers\CompanyVariableController;
use App\Http\Controllers\ConnectedAssistantController;
use App\Http\Controllers\ContactCustomVariableController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerImportController;
use App\Http\Controllers\CustomerTagController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailSectionTemplateController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\FromAddressController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MediaLibraryController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SendingDomainController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TemplateVariableController;
use App\Http\Controllers\TokenController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleMakeModelController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.email');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.reset');
    Route::post('/accept-invitation', [AuthController::class, 'acceptInvitation'])->name('invitations.accept');
});
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->middleware('throttle:6,1')->name('verification.verify');

/* Mailgun webhooks do NOT require auth; Mailgun cannot send a token. */
Route::post('/webhooks/mailgun', [WebhookController::class, 'handle']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [UserController::class, 'user']);

    Route::prefix('/user/two-factor')->controller(TwoFactorController::class)->group(function () {
        Route::get('/', 'status');
        Route::post('/setup', 'begin');
        Route::post('/confirm', 'confirm');
        Route::post('/disable', 'disable');
        Route::post('/recovery-codes', 'regenerate');
    });

    // AI assistants connected through /mcp, and keys for the public API
    Route::get('/connected-assistants', [ConnectedAssistantController::class, 'index']);
    Route::delete('/connected-assistants/{client}', [ConnectedAssistantController::class, 'destroy'])->whereUuid('client');
    Route::get('/tokens', [TokenController::class, 'index']);
    Route::post('/tokens', [TokenController::class, 'store']);
    Route::delete('/tokens/{id}', [TokenController::class, 'destroy'])->whereNumber('id');

    // User routes
    Route::prefix('/users')->group(function () {
        Route::put('/{user:uuid}', [UserController::class, 'update']);
        Route::post('/{user:uuid}/change-password', [UserController::class, 'changePassword']);
        Route::put('/{user:uuid}/preferences', [UserController::class, 'updatePreferences']);
    });

    // Company User Management Routes
    Route::prefix('/company/users')->group(function () {
        Route::get('/', [CompanyUserManagementController::class, 'index']);
        Route::post('/', [CompanyUserManagementController::class, 'store']);
        Route::get('/{user:uuid}', [CompanyUserManagementController::class, 'show']);
        Route::put('/{user:uuid}', [CompanyUserManagementController::class, 'update']);
        Route::delete('/{user:uuid}', [CompanyUserManagementController::class, 'destroy']);
        Route::put('/{user:uuid}/status', [CompanyUserManagementController::class, 'updateStatus']);
        Route::put('/{user:uuid}/roles', [CompanyUserManagementController::class, 'assignRoles']);
        Route::put('/{user:uuid}/permissions', [CompanyUserManagementController::class, 'assignPermissions']);
        Route::post('/{user:uuid}/reset-password', [CompanyUserManagementController::class, 'resetPassword'])->name('companyUserManagement.resetPassword');
    });

    // Dashboard routes
    Route::middleware('can:view_reports')->group(function () {
        Route::get('/dashboard/overview', [DashboardController::class, 'overview']);
        Route::get('/dashboard/charts', [DashboardController::class, 'chartData']);
        Route::get('/dashboard/activity', [DashboardController::class, 'recentActivity']);
    });

    // Role and Permission Routes
    Route::get('/company/roles', [CompanyUserManagementController::class, 'getAvailableRoles']);
    Route::get('/company/permissions', [CompanyUserManagementController::class, 'getAvailablePermissions']);
    Route::patch('/companies/{company:uuid}/setup', [CompanyController::class, 'completeSetup'])->name('companies.completeSetup');

    // Notification routes
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('notifications.index');
        Route::patch('/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.markAsRead');
        Route::patch('/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.markAllAsRead');
        Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    });

    // Customer routes
    Route::prefix('/customers')->group(function () {
        Route::get('/', [CustomerController::class, 'index']);
        Route::post('/', [CustomerController::class, 'store']);
        Route::post('/count-by-tags', [CustomerController::class, 'countByTags'])->middleware('can:view_customers');
        Route::get('/{customer:uuid}', [CustomerController::class, 'show']);
        Route::put('/{customer:uuid}', [CustomerController::class, 'update']);
        Route::delete('/{customer:uuid}', [CustomerController::class, 'destroy']);

        Route::post('/{customer:uuid}/tags', [CustomerTagController::class, 'sync']);
    });

    Route::prefix('/contact-custom-variables')->group(function () {
        Route::get('/', [ContactCustomVariableController::class, 'index']);
        Route::post('/', [ContactCustomVariableController::class, 'store'])->middleware('can:update_company');
        Route::get('/{customVariable:uuid}', [ContactCustomVariableController::class, 'show']);
        Route::post('/{customVariable:uuid}', [ContactCustomVariableController::class, 'update'])->middleware('can:update_company');
        Route::delete('/{customVariable:uuid}', [ContactCustomVariableController::class, 'destroy'])->middleware('can:update_company');
    });

    Route::prefix('/customer-imports')->middleware('can:create_customers')->group(function () {
        Route::get('/template', [CustomerImportController::class, 'template']);

        Route::get('/', [CustomerImportController::class, 'index']);
        Route::post('/', [CustomerImportController::class, 'store']);

        Route::patch('/{import:uuid}', [CustomerImportController::class, 'update'])->whereUuid('import');
        Route::get('/{import:uuid}', [CustomerImportController::class, 'show'])->whereUuid('import');
        Route::get('/{import:uuid}/failures', [CustomerImportController::class, 'downloadFailures'])->whereUuid('import');
    });

    Route::prefix('/tags')->group(function () {
        Route::get('/', [TagController::class, 'index']);
        Route::post('/', [TagController::class, 'store']);
        Route::get('/{tag:uuid}', [TagController::class, 'show']);
        Route::put('/{tag:uuid}', [TagController::class, 'update']);
        Route::delete('/{tag:uuid}', [TagController::class, 'destroy']);

        // Customers with this tag
        Route::get('/{tag:uuid}/customers', [TagController::class, 'customers']);
    });

    // Invoice routes
    Route::prefix('/invoices')->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])->middleware('can:view_invoices');
        Route::post('/', [InvoiceController::class, 'store'])->middleware('can:create_invoices');
        Route::get('/{uuid}', [InvoiceController::class, 'show'])->middleware('can:view_invoices');
        Route::put('/{uuid}', [InvoiceController::class, 'update'])->middleware('can:update_invoices');
        Route::delete('/{uuid}', [InvoiceController::class, 'destroy'])->middleware('can:delete_invoices');
        Route::get('/{uuid}/pdf', [InvoiceController::class, 'generatePdf'])->middleware('can:view_invoices');
        Route::post('/{uuid}/email', [InvoiceController::class, 'email'])->middleware('can:update_invoices');
    });

    // Vehicle routes
    Route::prefix('/vehicles')->group(function () {
        Route::get('/', [VehicleController::class, 'index']);
        Route::post('/', [VehicleController::class, 'store']);
        Route::get('/{vehicle:uuid}', [VehicleController::class, 'show']);
        Route::put('/{vehicle:uuid}', [VehicleController::class, 'update']);
        Route::delete('/{vehicle:uuid}', [VehicleController::class, 'destroy']);
    });

    // Vehicle makes and models
    Route::get('/vehicle-makes', [VehicleMakeModelController::class, 'getMakes']);
    Route::get('/vehicle-makes/{make:uuid}/models', [VehicleMakeModelController::class, 'getModels']);

    // Company routes
    Route::get('/current-company', [CompanyController::class, 'currentCompany']);
    Route::put('/companies/{company:uuid}/settings', [CompanyController::class, 'updateSettings'])->name('companies.updateSettings');
    Route::put('/companies/{company:uuid}/billing', [CompanyController::class, 'updateBilling'])->name('companies.updateBilling');
    Route::put('/companies/{company:uuid}', [CompanyController::class, 'update']);
    Route::get('/companies', [CompanyController::class, 'index']);
    Route::post('/companies/switch-company', [CompanyController::class, 'switchCompany']);

    // Appointments routes
    Route::prefix('/appointments')->group(function () {
        Route::get('/', [AppointmentController::class, 'index']);
        Route::post('/', [AppointmentController::class, 'store']);
        Route::get('/{appointment:uuid}', [AppointmentController::class, 'show']);
        Route::put('/{appointment:uuid}', [AppointmentController::class, 'update']);
        Route::delete('/{appointment:uuid}', [AppointmentController::class, 'destroy']);
    });

    Route::prefix('/media')->group(function () {
        Route::get('/directories', [MediaLibraryController::class, 'listDirectories']);
        Route::post('/directories', [MediaLibraryController::class, 'storeDirectory']);
        Route::patch('/directories/{directory:uuid}', [MediaLibraryController::class, 'updateDirectory']);
        Route::delete('/directories/{directory:uuid}', [MediaLibraryController::class, 'destroyDirectory']);

        Route::get('/assets', [MediaLibraryController::class, 'listAssets']);
        Route::post('/assets', [MediaLibraryController::class, 'uploadAsset']);
        Route::patch('/assets/{asset:uuid}', [MediaLibraryController::class, 'updateAsset']);
        Route::delete('/assets/{asset:uuid}', [MediaLibraryController::class, 'destroyAsset']);
        Route::post('/assets/{asset:uuid}/restore', [MediaLibraryController::class, 'restoreAsset']);
    });

    Route::prefix('/templates')->group(function () {
        Route::get('/', [EmailTemplateController::class, 'index']);
        Route::post('/', [EmailTemplateController::class, 'store']);
        Route::get('/{template:uuid}', [EmailTemplateController::class, 'show']);
        Route::put('/{template:uuid}', [EmailTemplateController::class, 'update']);
        Route::delete('/{template:uuid}', [EmailTemplateController::class, 'destroy']);
        Route::post('/{template:uuid}/duplicate', [EmailTemplateController::class, 'duplicate']);
        Route::get('/{template:uuid}/preview', [EmailTemplateController::class, 'preview']);
    });

    Route::prefix('/company-variables')->group(function () {
        Route::get('/', [CompanyVariableController::class, 'index']);
        Route::post('/', [CompanyVariableController::class, 'store'])->middleware('can:update_company');
        Route::get('/{companyVariable:uuid}', [CompanyVariableController::class, 'show']);
        Route::post('/{companyVariable:uuid}', [CompanyVariableController::class, 'update'])->middleware('can:update_company');
        Route::delete('/{companyVariable:uuid}', [CompanyVariableController::class, 'destroy'])->middleware('can:update_company');
    });

    Route::get('/section-templates', [EmailSectionTemplateController::class, 'index']);

    Route::prefix('/campaigns')->group(function () {
        Route::post('/', [CampaignController::class, 'store'])->middleware('can:send_campaigns');
        Route::get('/', [CampaignController::class, 'index'])->middleware('can:view_campaigns');
        Route::get('/{campaign:uuid}', [CampaignController::class, 'show'])->middleware('can:view_campaigns');
        Route::delete('/{campaign:uuid}', [CampaignController::class, 'destroy'])->middleware('can:delete_campaigns');
    });

    Route::prefix('/sending-domains')->group(function () {

        Route::get('/', [SendingDomainController::class, 'index']);
        Route::post('/', [SendingDomainController::class, 'store'])->middleware('can:update_company');
        Route::post('/{sendingDomain:uuid}/verify', [SendingDomainController::class, 'verify'])->middleware('can:update_company');
        Route::get('/verified', [SendingDomainController::class, 'verified']);

        Route::prefix('/{sendingDomain:uuid}/from-addresses')->group(function () {
            Route::get('/', [FromAddressController::class, 'index']);
            Route::post('/', [FromAddressController::class, 'store'])->middleware('can:update_company');
        });
    });

    Route::get('/from-addresses/verified', [FromAddressController::class, 'verified']);

    Route::get('/template-variables', [TemplateVariableController::class, 'index']);
});
