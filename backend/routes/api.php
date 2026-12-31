<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyUserManagementController;
use App\Http\Controllers\ConnectedAssistantController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\TokenController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.email');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.reset');
    Route::post('/accept-invitation', [AuthController::class, 'acceptInvitation'])->name('invitations.accept');
});
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->middleware('throttle:6,1')->name('verification.verify');

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:20,60,feedback');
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
        Route::get('/{customer:uuid}', [CustomerController::class, 'show']);
        Route::put('/{customer:uuid}', [CustomerController::class, 'update']);
        Route::delete('/{customer:uuid}', [CustomerController::class, 'destroy']);
    });

    // Company routes
    Route::get('/current-company', [CompanyController::class, 'currentCompany']);
    Route::put('/companies/{company:uuid}', [CompanyController::class, 'update']);
    Route::get('/companies', [CompanyController::class, 'index']);
    Route::post('/companies/switch-company', [CompanyController::class, 'switchCompany']);
});
