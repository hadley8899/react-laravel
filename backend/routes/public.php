<?php

use App\Http\Controllers\PublicApi\AccountController;
use App\Http\Controllers\PublicApi\CustomerController;
use App\Http\Controllers\PublicApi\DocumentationController;
use Illuminate\Support\Facades\Route;

/* The public API and its documentation, on their own address. PublicApiHost keeps the app's routes off it. */
Route::domain(config('public_api.host'))->group(function (): void {
    Route::controller(DocumentationController::class)->middleware('throttle:120,1')->group(function (): void {
        Route::get('/', 'show')->name('public-api.docs');
        Route::get('/openapi.json', 'openApi')->name('public-api.openapi');
        Route::redirect('/docs', '/');
    });

    Route::prefix('v1')->middleware(['throttle:public', 'public_api_json'])->group(function (): void {
        Route::get('/account', [AccountController::class, 'show'])->middleware('public_api');

        // Emails are only accepted in the body: addresses end up in server logs.
        Route::post('/customers', [CustomerController::class, 'store'])->middleware('public_api:customers:write');
        Route::post('/customers/batch', [CustomerController::class, 'batchStore'])->middleware('public_api:customers:write');
        Route::post('/customers/lookup', [CustomerController::class, 'lookup'])->middleware('public_api:customers:read');
        Route::get('/customers/{id}', [CustomerController::class, 'show'])->whereUuid('id')->middleware('public_api:customers:read');
    });
});
